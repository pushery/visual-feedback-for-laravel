<?php

declare(strict_types=1);

namespace Pushery\VisualFeedback\Support;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Throwable;

/**
 * What `php artisan about` says about the two retention commands.
 *
 * The package schedules neither `visual-feedback:prune` nor `visual-feedback:sweep-orphans`, and the
 * installation guide asks the application to. An application that leaves them out keeps every stored
 * report past `retention.reports_days`, and every file no report references, screenshots included.
 *
 * A command counts as scheduled when an entry of the scheduler names it, so one the application wraps
 * in a runner of its own counts too. A command run from a cron line outside the scheduler is fine, and
 * this class does not see it.
 *
 * Rows past the retention are not counted. `retention.prune_delivered_only` keeps a report whose
 * delivery has not landed, so such a row is no sign of a prune that did not run.
 *
 * @internal Internal: the `about` section of the service provider reads it, and an application has
 *           no reason to.
 */
final readonly class RetentionSchedule
{
    public function __construct(private Config $config, private Container $container) {}

    /** The line for `visual-feedback:prune`. */
    public function prune(): string
    {
        $table = $this->config->get('visual-feedback.database.table');

        if (! TableLookup::exists(is_string($table) && $table !== '' ? $table : 'visual_feedback_reports')) {
            return 'no reports table, nothing to prune';
        }

        $days = $this->config->get('visual-feedback.retention.reports_days');

        if (! is_numeric($days)) {
            return 'reports are kept, retention.reports_days is not set';
        }

        $days = (int) $days;

        if ($days < 1) {
            return 'REFUSED — retention.reports_days is under one day, so visual-feedback:prune deletes nothing and fails';
        }

        $window = $days === 1 ? '1 day' : $days.' days';

        return $this->line(
            'visual-feedback:prune',
            'after '.$window.', by the scheduled visual-feedback:prune',
            'NOT SCHEDULED — reports are kept past '.$window.': schedule visual-feedback:prune daily',
        );
    }

    /** The line for `visual-feedback:sweep-orphans`. */
    public function sweep(): string
    {
        return $this->line(
            'visual-feedback:sweep-orphans',
            'by the scheduled visual-feedback:sweep-orphans',
            'NOT SCHEDULED — attachment files no report references stay on the disk: schedule visual-feedback:sweep-orphans daily',
        );
    }

    private function line(string $command, string $scheduled, string $missing): string
    {
        try {
            $events = $this->container->make(Schedule::class)->events();
        } catch (Throwable $exception) {
            return 'unknown — the scheduler could not be read: '.RedactedFailure::classOf($exception).': '.RedactedFailure::message($exception);
        }

        foreach ($events as $event) {
            if (str_contains((string) $event->command, $command)) {
                return $scheduled;
            }
        }

        return $missing;
    }
}
