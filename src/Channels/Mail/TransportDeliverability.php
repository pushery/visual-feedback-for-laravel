<?php

declare(strict_types=1);

namespace Pushery\VisualFeedback\Channels\Mail;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Can the mailer reports go through actually put a message on the wire? That is the one
 * `visual-feedback.mail.mailer` names, or the application's default mailer when it names none.
 *
 * `Mailer::send()` succeeds on the `log` and `array` transports — that is their correct
 * behavior, not a fault. So a report rendered into `laravel.log` walks the whole happy path: no
 * exception, no retry, no `failed_job`, a delivered receipt, a `ReportDelivered` event, the
 * attachment refcount released, and a success state in the widget. From the outside a swallowed
 * delivery is indistinguishable from a real one at every single seam.
 *
 * And a host reaches that state by doing nothing: Laravel's own `config/mail.php` reads
 * `env('MAIL_MAILER', 'log')`, and this package ships `channels.mail` enabled with
 * `channels.database` disabled — so on a default install the mail channel is the only one there
 * is, and its transport is the one that drops the message.
 *
 * A fan-out transport is resolved into its members rather than trusted by its own name. A
 * `failover` that ends on `log` works for as long as the real transport has a good day and
 * reports success from the moment it does not, which is the same defect with a delay on it.
 *
 * A mailer is read as Laravel's mail manager builds it, and that reads two settings before the
 * `transport` of the mailer's entry: the scheme of its `url` where it has one, and a legacy
 * `mail.driver`, which stands for every mailer at once. An `smtp` mailer with
 * `MAIL_URL=log://localhost` writes every report into the log.
 *
 * What this deliberately does not do is refuse an unknown or unconfigured mailer. Laravel throws
 * `Mailer [x] is not defined.` at send time, the job retries, `failed()` runs and the receipt
 * settles failed — that is an honest failure with a trail, and turning it into a silent skip
 * would remove the trail.
 *
 * `null` is that case and not the other one. Laravel registers no transport under that name, so a
 * mailer naming it throws `Unsupported mail transport [null].` at send time, and `MAIL_MAILER=null`
 * reaches the mail manager as no name at all and throws as well. A host that registers its own
 * `null` transport with `Mail::extend()` chose it, and this check does not second-guess it.
 */
final readonly class TransportDeliverability
{
    /**
     * The transports that accept a message and deliver it nowhere.
     *
     * `smtp` against an unreachable host is not one of them: it throws, and a throw is the
     * honest outcome this class exists to preserve.
     */
    private const array NON_DELIVERING = ['log', 'array'];

    /** Transports that are a list of other mailers rather than a destination. */
    private const array FAN_OUT = ['failover', 'roundrobin'];

    public function __construct(private Config $config) {}

    /**
     * The mailer the channel sends through: `visual-feedback.mail.mailer` when it names one, and the
     * application's default otherwise, which is a legacy `mail.driver` before `mail.default`. Null
     * when none of them names one.
     */
    public function mailer(): ?string
    {
        foreach (['visual-feedback.mail.mailer', 'mail.driver', 'mail.default'] as $key) {
            $name = $this->config->get($key);

            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return null;
    }

    /**
     * Whether a legacy `mail.driver` decides the transport. Laravel then builds every mailer from the
     * same settings, so a report takes the same way whichever mailer is named for it.
     */
    public function dependsOnALegacyDriver(): bool
    {
        return $this->legacyDriver() !== null;
    }

    /**
     * Whether the scheme of a `url` decides the transport, over a `mail.driver` and over the
     * `transport` of the mailer's entry. Beside a `mail.driver`, a `url` without a scheme leaves the
     * decision with the driver. On the entry of a mailer it leaves the mailer without a transport, and
     * Laravel throws at send time, as it does for a `url` it cannot parse.
     */
    public function dependsOnAUrl(): bool
    {
        $mailer = $this->mailer();
        $url = $mailer === null ? null : ($this->entryOf($mailer)['url'] ?? null);

        if (! is_string($url)) {
            return false;
        }

        try {
            return isset(new ConfigurationUrlParser()->parseConfiguration($url)['driver']);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * The configuration Laravel builds that mailer from. Null when no mailer is named, when the one
     * named is not configured, and when its `url` cannot be read: Laravel throws at send time there.
     *
     * @return array<array-key, mixed>|null
     */
    public function configuration(): ?array
    {
        $mailer = $this->mailer();

        return $mailer === null ? null : $this->configOf($mailer);
    }

    /**
     * The non-delivering transports the configured mailer can end up on, in configuration order.
     *
     * An empty list means "nothing here silently drops a message" — which includes the cases
     * where the answer could not be determined at all, on purpose (see the class docblock).
     *
     * @return list<string>
     */
    public function nonDeliveringTransports(): array
    {
        $mailer = $this->mailer();

        if ($mailer === null) {
            return [];
        }

        return $this->resolve($mailer, [], false);
    }

    /**
     * @param  list<string>  $seen  the fan-outs already visited, so a `failover` naming itself
     *                              cannot recurse forever. A cycle is a host's configuration
     *                              mistake, and a stack overflow is a worse answer than none.
     * @param  bool  $member  whether the mailer is read as a member of a fan-out. Under a legacy
     *                        `mail.driver` Laravel builds a member on the transport of its own name.
     * @return list<string>
     */
    private function resolve(string $mailer, array $seen, bool $member): array
    {
        $config = $this->configOf($mailer);

        if ($config === null) {
            return []; // Not configured, or not readable — Laravel will say so loudly at send time.
        }

        $legacy = $this->legacyDriver();
        $transport = $this->transportNamed($member && $legacy !== null ? $mailer : ($config['transport'] ?? $legacy));

        if (in_array($transport, self::FAN_OUT, true)) {
            // Under a legacy `mail.driver` the transport decides, not the name: the mailer the reports
            // go through is built on the driver, so a member of the same name is another mailer.
            $built = $legacy === null ? $mailer : $transport;

            if (in_array($built, $seen, true)) {
                return [];
            }

            $seen[] = $built;
            $members = $config['mailers'] ?? null;

            $found = [];

            foreach (is_array($members) ? $members : [] as $name) {
                if (is_string($name) && $name !== '') {
                    $found = [...$found, ...$this->resolve($name, $seen, true)];
                }
            }

            return array_values(array_unique($found));
        }

        return in_array($transport, self::NON_DELIVERING, true) ? [$transport] : [];
    }

    /**
     * The configuration a mailer is built from: the whole `mail` block under a legacy `mail.driver`,
     * its entry under `mail.mailers` otherwise, and what its `url` holds laid over either, the scheme
     * as the transport. Null for a mailer without an entry, and for a `url` that Laravel cannot parse.
     *
     * @return array<array-key, mixed>|null
     */
    private function configOf(string $mailer): ?array
    {
        $config = $this->entryOf($mailer);

        if (! isset($config['url'])) {
            return $config;
        }

        // Laravel's parser passes over a url that counts as false, and reads `true` or a number as a text without a
        // scheme. Either way the `driver` beside it is the transport, and there is none without one.
        if (! is_scalar($config['url']) && (bool) $config['url']) {
            return null;
        }

        $keyed = [];

        foreach ($config as $key => $value) {
            if (is_string($key)) {
                $keyed[$key] = $value;
            }
        }

        try {
            $parsed = new ConfigurationUrlParser()->parseConfiguration($keyed);
        } catch (InvalidArgumentException) {
            return null;
        }

        return [...$config, ...$parsed, 'transport' => $parsed['driver'] ?? null];
    }

    /**
     * The settings of a mailer before its `url` is read: the whole `mail` block under a legacy
     * `mail.driver`, its entry under `mail.mailers` otherwise. Null for a mailer without an entry.
     *
     * @return array<array-key, mixed>|null
     */
    private function entryOf(string $mailer): ?array
    {
        $entry = $this->legacyDriver() !== null
            ? $this->config->get('mail')
            : $this->config->get("mail.mailers.{$mailer}");

        return is_array($entry) ? $entry : null;
    }

    /**
     * A transport by the name of the method Laravel builds it with, which it finds in upper and in
     * lower case, with or without hyphens and underscores: `LOG` is `log`, and `round-robin` is
     * `roundrobin`. Empty for none.
     *
     * @param  mixed  $transport  the setting as the configuration holds it, which need not be a name
     */
    private function transportNamed(mixed $transport): string
    {
        return is_string($transport) ? Str::lower(Str::camel($transport)) : '';
    }

    /**
     * A `mail.driver` from an older `config/mail.php`. Where it is set, Laravel builds every mailer from
     * the whole `mail` block instead of its entry under `mail.mailers`.
     */
    private function legacyDriver(): ?string
    {
        $driver = $this->config->get('mail.driver');

        return is_string($driver) && $driver !== '' ? $driver : null;
    }
}
