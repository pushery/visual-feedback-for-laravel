<?php

declare(strict_types=1);

namespace Pushery\VisualFeedback\Channels;

/**
 * How one delivery channel stands toward a report, as {@see ChannelRegistry::describe()} answers it
 * outside a request.
 *
 * The four facts are layered, and each is asked only where the one before allows it: a channel that
 * is not registered or not switched on is not built, a channel that takes the reports of some
 * requests only is not asked whether it is available, because that depends on the request it would
 * serve. A fact that was not asked is null rather than false, so "not asked" never reads as "no".
 */
final readonly class ChannelDescription
{
    public function __construct(
        /** The channel's key, as `visual-feedback.channels.<key>` names it. */
        public string $key,
        /** Whether a factory is registered for the key, by the package or through `VisualFeedback::extend()`. */
        public bool $registered,
        /** Whether `visual-feedback.channels.<key>.enabled` switches it on, with the shipped default when it is not set. */
        public bool $enabled,
        /** Whether the channel takes the reports of some requests only; null when it was not built. */
        public ?bool $perRequest = null,
        /** Whether the channel's own settings are complete; null when it was not asked. */
        public ?bool $available = null,
        /** The class and message of what was thrown while building or probing the channel, redacted; null when nothing was. */
        public ?string $failure = null,
    ) {}
}
