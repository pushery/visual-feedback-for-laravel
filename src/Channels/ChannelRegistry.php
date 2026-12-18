<?php

declare(strict_types=1);

namespace Pushery\VisualFeedback\Channels;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Psr\Log\LoggerInterface;
use Pushery\VisualFeedback\Contracts\AppliesToTheRequest;
use Pushery\VisualFeedback\Contracts\ReportChannel;
use Pushery\VisualFeedback\Data\Report;
use Pushery\VisualFeedback\Support\EnvFlag;
use Pushery\VisualFeedback\Support\RedactedFailure;
use Throwable;

/**
 * The registry of delivery channels. Channels are registered as factories (built-in ones by the
 * provider, custom ones via VisualFeedback::extend()), and a factory is invoked only when its
 * config key is enabled — a disabled channel is never instantiated, so it costs nothing at boot.
 * An enabled-but-unavailable channel (missing dependency/config) is skipped, never dispatched.
 *
 * The registry is a singleton a host fills once, at boot, through extend(), so it holds the
 * factories and nothing else. The configuration, the delivery tracker and the logger are asked of
 * the container serving the current request, each time they are needed. Held from the first
 * resolution they would be that moment's instances: under Octane a configuration a request
 * changes would go unseen, and a host's Event::fake() or Log::spy() would miss the failure this
 * registry reports.
 */
final class ChannelRegistry
{
    /** The channels the shipped config switches on, so a missing switch reads the same. */
    private const array ENABLED_BY_DEFAULT = ['mail' => true];

    /** @var array<string, Closure(): ReportChannel> */
    private array $factories = [];

    /**
     * Register a channel factory under `$key`. Lazy: the factory runs only if `channels.$key`
     * is enabled. Re-registering a key overrides it (so extend() can replace a built-in).
     *
     * @param  Closure(): ReportChannel  $factory
     */
    public function register(string $key, Closure $factory): void
    {
        $this->factories[$key] = $factory;
    }

    /**
     * The enabled and available channels, instantiated. A disabled channel is never instantiated;
     * an unavailable one is dropped after construction — and said so, which it was not.
     *
     * A channel that is switched on and then silently dropped is the difference between "you
     * turned it off" and "you turned it on and it does not work", and those want opposite
     * reactions. The default installation is exactly the second: `channels.mail.enabled` ships
     * true and `mail.to` ships empty, so the very first report a new consumer sends reaches
     * nobody, with nothing in the log to say why.
     *
     * A third answer is neither: a channel that implements {@see AppliesToTheRequest} and does not
     * apply to this request is skipped with a debug line, because nothing about it is missing.
     *
     * @return list<ReportChannel>
     */
    public function channels(): array
    {
        $logger = app(LoggerInterface::class);
        $channels = [];

        foreach ($this->factories as $registered => $factory) {
            // A channel registered under a name made of digits is an int key, the way PHP stores it.
            $key = (string) $registered;

            if (! $this->isEnabled($key)) {
                continue; // no instantiation for a disabled channel
            }

            // Construction and the availability probe are inside the isolation too. Both run
            // consumer code — a factory registered through extend(), and that channel's own
            // isAvailable() — so outside it a single broken custom channel would throw out of
            // here and take the whole report with it, past the per-channel try/catch in
            // dispatch() that exists to stop precisely that.
            try {
                $channel = $factory();

                // A channel that holds for some requests only is not misconfigured where it does
                // not apply, so it is skipped without the warning below.
                if ($channel instanceof AppliesToTheRequest && ! $channel->appliesToThisRequest()) {
                    $logger->debug('visual-feedback: a channel does not apply to this request and was skipped', ['channel' => $key]);

                    continue;
                }

                if ($channel->isAvailable()) {
                    $channels[] = $channel;

                    continue;
                }

                $logger->warning('visual-feedback: an enabled channel reported itself unavailable and was skipped', [
                    'channel' => $key,
                    'hint' => 'the channel is switched on but its configuration is incomplete — a missing recipient, URL or dependency, or an address no mail can carry',
                ]);
            } catch (Throwable $exception) {
                $logger->error('visual-feedback: a channel could not be constructed and was skipped', [
                    'channel' => $key,
                    'exception' => RedactedFailure::classOf($exception),
                    'message' => RedactedFailure::message($exception),
                ]);
            }
        }

        return $channels;
    }

    /**
     * How every channel stands toward a report, asked outside a request and without writing to the
     * log.
     *
     * {@see self::channels()} answers for the request being handled and logs each channel it drops,
     * which is right while a report is delivered and wrong for a check that only reads: a channel
     * that takes the reports of some requests only would fall out of a console run, and the check
     * would write warnings and errors into the log stack it inspects. This asks each channel only as
     * far as its answer holds outside a request, and puts a failure into the description instead of
     * the log.
     *
     * Every registered key is described, and every key the configuration names: a channel switched
     * on in the configuration that nobody registered delivers nothing, which is what a check before
     * a deploy is there to find.
     *
     * @return array<string, ChannelDescription> by key, in key order
     */
    public function describe(): array
    {
        $keys = [];

        foreach (array_keys($this->factories) as $registered) {
            // A channel registered under a name made of digits is an int key, the way PHP stores it.
            $keys[] = (string) $registered;
        }

        $configured = app(Repository::class)->get('visual-feedback.channels');

        foreach (is_array($configured) ? array_keys($configured) : [] as $named) {
            $keys[] = (string) $named;
        }

        $keys = array_values(array_unique($keys));
        sort($keys, SORT_STRING);

        $described = [];

        foreach ($keys as $key) {
            $described[$key] = $this->describeOne($key);
        }

        return $described;
    }

    /**
     * One channel, built only when it is registered and switched on, and asked whether it is
     * available only when it does not depend on the request.
     */
    private function describeOne(string $key): ChannelDescription
    {
        $factory = $this->factories[$key] ?? null;
        $enabled = $this->isEnabled($key);

        if (! $factory instanceof Closure || ! $enabled) {
            return new ChannelDescription($key, $factory instanceof Closure, $enabled);
        }

        try {
            $channel = $factory();

            // Whether it applies is a question about the request it would serve, so it is not asked
            // here, and nor is availability, which such a channel may decide per request as well.
            if ($channel instanceof AppliesToTheRequest) {
                return new ChannelDescription($key, true, true, perRequest: true);
            }

            return new ChannelDescription($key, true, true, perRequest: false, available: $channel->isAvailable());
        } catch (Throwable $exception) {
            return new ChannelDescription(
                $key,
                true,
                true,
                failure: RedactedFailure::classOf($exception).': '.RedactedFailure::message($exception),
            );
        }
    }

    /**
     * Dispatch the report to every enabled + available channel. Each channel is isolated: a
     * dispatch-time failure of one is logged and settled as a terminal failure for that channel
     * (via the tracker), and never blocks the others. The lifecycle is armed once, up front, so
     * the attachment refcount / retain policy / zero-channels cleanup are decided from the full
     * channel set.
     *
     * Returns how many channels took the report, and that number is the point rather than a
     * convenience: without it the caller cannot tell "handed to somebody" from "accepted and
     * dropped", and both would end at the same success state in the widget while only one of
     * them is true. A dispatch-time throw still counts — the report reached that channel and its receipt
     * settles failed, which is a trail rather than a silence.
     */
    public function dispatch(Report $report): int
    {
        $channels = $this->channels();
        $logger = app(LoggerInterface::class);
        $tracker = app(ReportDeliveryTracker::class);

        if ($channels === []) {
            // The report is accepted, stored, and delivered nowhere. Every individual reason for
            // that is logged above, but the sum is worth its own line: an operator reading
            // "mail skipped" learns one channel is misconfigured, while this says the report is
            // gone. The tracker still runs its zero-channel cleanup — the attachments are
            // released rather than orphaned — so this is the only trace there will be.
            $logger->warning('visual-feedback: a report was accepted but no channel was enabled and available to deliver it', [
                'report' => $report->id,
                'registered' => array_keys($this->factories),
            ]);
        }

        // The delivery bookkeeping lives in the cache, and a cache that is down must not cost the
        // report. Without an armed counter no refcount cleanup applies, and the orphan sweep
        // collects the files, as it does for a counter the cache evicted.
        try {
            $tracker->begin($report, $channels);
        } catch (Throwable $exception) {
            $logger->warning('visual-feedback: the delivery bookkeeping could not be started, so the report is dispatched without it', [
                'report' => $report->id,
                'exception' => RedactedFailure::classOf($exception),
                'message' => RedactedFailure::message($exception),
            ]);
        }

        foreach ($channels as $channel) {
            try {
                $channel->dispatch($report);
            } catch (Throwable $exception) {
                $logger->error('visual-feedback: channel dispatch failed', [
                    'channel' => $channel->key(),
                    'report' => $report->id,
                    'exception' => RedactedFailure::classOf($exception),
                    'message' => RedactedFailure::message($exception),
                ]);

                // The failed receipt goes to the same cache, and a store that cannot take it must
                // not keep the channels after this one from being dispatched.
                try {
                    $tracker->settleFailed($report, $channel->key(), $exception);
                } catch (Throwable $settle) {
                    report(RedactedFailure::standIn($settle));
                }
            }
        }

        return count($channels);
    }

    /**
     * Whether a channel is switched on. A channel the configuration does not mention at all, as a
     * config cached before an upgrade can leave one, takes the default the shipped file gives it:
     * on for mail, off for every other channel, a host's own included.
     */
    private function isEnabled(string $key): bool
    {
        // A blank flag means "not set" and takes the channel's default: mail stays on, every other
        // channel stays off.
        return EnvFlag::protection(
            app(Repository::class)->get("visual-feedback.channels.{$key}.enabled"),
            self::ENABLED_BY_DEFAULT[$key] ?? false,
        );
    }
}
