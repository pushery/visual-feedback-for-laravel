<?php

declare(strict_types=1);

namespace Pushery\VisualFeedback\Abuse;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use Pushery\VisualFeedback\Contracts\AbuseGate;
use Pushery\VisualFeedback\Events\InstanceRateLimitReached;
use Pushery\VisualFeedback\Events\RejectionReason;
use Pushery\VisualFeedback\Support\RedactedFailure;
use Pushery\VisualFeedback\Support\Settings;
use Throwable;

/**
 * The always-on abuse floor: a filled honeypot, a too-fast fill,
 * and a per-hour rate limit — none of which cost a real human anything. This runs under every
 * driver (beneath botgate, not instead of it), so a challenge-provider outage or a
 * misconfiguration can never remove all protection.
 *
 * The rate limiter is hit on every attempt, before any other verdict — so a failing attempt
 * (honeypot, too-fast, later a validation error) still burns a token. Hitting the
 * limiter only after a successful store — the obvious ordering — lets an attacker make unlimited
 * failing attempts at full server cost.
 *
 * A third limit sits beside the per-subject two and counts the instance: `abuse.global_rate_limit`,
 * one bucket with no subject in it. The per-subject limits are what a distributed sender walks
 * around — a thousand addresses each under the guest limit are a thousand reports an hour, and on
 * the mail channel a thousand messages with attachments — so the instance cap is the one that
 * bounds what an attack costs rather than what one attacker gets.
 *
 * `on_error` applies only here (the builtin path) and only to the limiters, which are the only
 * part of this gate that does I/O. `closed` refuses the submission when the limiter backend
 * errors; `open` — the shipped default — lets it past the limits, and the honeypot and the time
 * trap still run.
 *
 * That last clause is the whole point, and it is why the catch is scoped to the limiter call
 * alone. A catch around the entire evaluation would discard the honeypot and time-trap verdicts
 * along with the rate limit: under `open` a bot filling the honeypot gets through, and under
 * `closed` every human is refused. Neither is a floor. Both checks are pure — no cache, no disk,
 * no network — so nothing about a broken limiter should reach them.
 *
 * With that scope, `open` is defensible and is what ships: a cache outage does not remove
 * protection, it removes one hour's counting.
 */
final readonly class BuiltinAbuseGate implements AbuseGate
{
    private const int DECAY_SECONDS = 3600;

    /**
     * The instance-wide bucket. One key, no subject in it — that is the whole point, and it is why
     * it is a constant rather than something `rateLimitKey()` builds.
     */
    private const string GLOBAL_KEY = 'visual-feedback:abuse:instance';

    public function __construct(
        private RateLimiter $limiter,
        private Settings $settings,
        private LoggerInterface $logger,
        private Dispatcher $events,
    ) {}

    public function check(ReportAttempt $attempt): AbuseDecision
    {
        // The rate limit is the only part of this gate that can fail, so it is the only part
        // wrapped. Everything after it is pure and runs whatever the cache is doing.
        $limit = $this->rateLimitVerdict($attempt);

        if ($limit instanceof AbuseDecision) {
            return $limit;
        }

        // The silent bot floor: a filled honeypot or a fill faster than a human could manage.
        // No cache, no disk, no network — there is nothing here for an outage to break, and
        // nothing above may discard either verdict on a broken limiter's behalf.
        // Three causes share one reason, and one of them is not a bot. `RejectionReason::
        // Honeypot` is what a host's listener sees for a filled honeypot, for a fill faster than
        // a human manages, and for a submission that carries no open time at all -- and the third
        // is a broken integration, not traffic: an adapter that never stamps the open time turns
        // every submission into a decoy success, silently, and the only signal the host gets
        // reads like bot volume.
        //
        // The enum stays as it is -- it is small on purpose and a new case is an API change --
        // and `detail` carries the distinction instead. It costs a listener nothing to ignore.
        return $this->silentFloor($attempt);
    }

    /**
     * The half of this gate that costs nothing to ask: a filled honeypot, a fill faster than a
     * human manages, a submission that cannot say when its form was opened.
     *
     * Separate so it can be asked early, and the reason is a cost a bot decides. The widget
     * stores attachments and the screenshot before `check()` runs — deliberately, because calling
     * this gate twice would burn a second rate-limit token against the reporter's own quota, and
     * splitting the submission entrance in two would put a seam into the one transport-agnostic
     * path a second adapter could call in the wrong order. So a rejected submission wrote up to
     * five files and a screenshot first and discarded them after, which on a remote disk is real
     * PUT requests paid for before any protection had run.
     *
     * This method resolves that without either cost: it touches no cache, no disk and no network,
     * takes no token, and is exactly the set of arms a bot reliably trips. The widget calls it
     * before storing; `check()` calls it after the rate limit, so the ordinary path is unchanged
     * and no verdict is reached twice.
     *
     * It is deliberately not on the `AbuseGate` contract. A third-party gate may have nothing
     * that is free to evaluate, and requiring one would either force a meaningless implementation
     * or make the early call a promise the interface cannot keep. The widget asks for this class,
     * and any other gate keeps today's ordering.
     */
    public function silentFloor(ReportAttempt $attempt): AbuseDecision
    {
        if ($attempt->honeypot !== '') {
            return AbuseDecision::reject(RejectionReason::Honeypot, detail: 'honeypot');
        }

        $minimum = $this->settings->minFillSeconds();
        $elapsed = $attempt->elapsedSeconds();

        // Fail-closed on a missing open time, and this is the half that has to move together
        // with the widget: a submission that cannot say when its form was opened is not a
        // submission the trap can judge, so while the trap is armed it is refused rather than
        // waved through. Read the other way round — null meaning "the trap does not apply" —
        // an attacker skips the trap entirely by omitting one field.
        //
        // `$minimum > 0` is the whole condition, because `min_fill_seconds = 0` is the
        // documented way to switch the trap off. A host that turned it off must not start
        // getting rejections from it.
        if ($minimum > 0 && $elapsed === null) {
            return AbuseDecision::reject(RejectionReason::Honeypot, detail: 'open_time_missing');
        }

        if ($elapsed !== null && $elapsed < $minimum) {
            return AbuseDecision::reject(RejectionReason::Honeypot, detail: 'too_fast');
        }

        return AbuseDecision::allow();
    }

    /**
     * Whether the rate limit this attempt would be counted against is already spent, asked without
     * counting it.
     *
     * The widget asks this before it stores an upload, for the same reason it asks silentFloor():
     * check() refuses a sender who has had their share, and writing every upload of that attempt
     * only to delete it again is a cost the refusal does not need. Both limits are read, the
     * sender's and the application's, as check() would apply them, and no token is taken, so the
     * verdict check() reaches afterwards is the same one it reached before. A backend that cannot
     * be read answers "not spent", which leaves the decision to check() and its on_error switch.
     */
    public function limitAlreadySpent(ReportAttempt $attempt): bool
    {
        $max = $attempt->reporter->isGuest ? $this->settings->guestRateLimit() : $this->settings->rateLimit();
        $cap = $this->settings->globalRateLimit();

        $pot = $this->widgetPot($attempt);

        try {
            return $this->limiter->tooManyAttempts($this->rateLimitKey($attempt), $max)
                || ($pot !== null && $this->limiter->tooManyAttempts($this->widgetPotKey($attempt), $pot))
                || ($cap > 0 && $this->limiter->tooManyAttempts(self::GLOBAL_KEY, $cap));
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The rate limit's verdict, or null when the attempt is under the limit and the rest of the
     * floor should decide.
     *
     * Counts this attempt first — even one about to be rejected — so failing attempts still burn
     * a token. A backend error is resolved here rather than by an outer catch, because an outer
     * catch cannot tell "the limiter is down" from "the honeypot check threw" and therefore has
     * to throw both verdicts away.
     */
    private function rateLimitVerdict(ReportAttempt $attempt): ?AbuseDecision
    {
        $max = $attempt->reporter->isGuest ? $this->settings->guestRateLimit() : $this->settings->rateLimit();

        try {
            $hits = $this->limiter->increment($this->rateLimitKey($attempt), self::DECAY_SECONDS);
        } catch (Throwable $exception) {
            $this->logger->warning('visual-feedback: builtin rate limiter errored', [
                'exception' => $exception::class,
                'message' => RedactedFailure::message($exception),
                // Named so an operator reading the log knows which half of the floor was lost.
                'floor' => 'rate_limit_only',
            ]);

            return $this->settings->abuseOpensOnError()
                ? null                                              // past the LIMIT, not past the floor
                : AbuseDecision::reject(RejectionReason::RateLimited, visible: true);
        }

        if ($hits > $max) {
            return AbuseDecision::reject(RejectionReason::RateLimited, visible: true, retryAfter: $this->retryAfter($this->rateLimitKey($attempt)));
        }

        // The pot of the widget's own `rateLimit` comes next, for the reason the instance bucket
        // below comes last: a sender locked out of their own share cannot spend a form's.
        $widget = $this->widgetPotVerdict($attempt);

        if ($widget instanceof AbuseDecision) {
            return $widget;
        }

        // Only now, and the order is load-bearing. The instance bucket is hit for attempts that
        // got past their own limit, never for ones that did not — otherwise a single address could
        // burn the whole application's ceiling by hammering a form it is already locked out of,
        // and a cap built against a distributed bot would hand a lone one a way to silence every
        // reporter. Counted this way, one sender can contribute at most its own hourly share.
        return $this->instanceCapVerdict();
    }

    /**
     * The instance-wide verdict, or null when the application is still under its ceiling.
     *
     * The two limits above ask "has this sender had their share"; this one asks "has the
     * application had its share", and only the second question bounds what a distributed sender
     * costs. See Settings::globalRateLimit() for why it ships switched on.
     */
    private function instanceCapVerdict(): ?AbuseDecision
    {
        $cap = $this->settings->globalRateLimit();

        if ($cap === 0) {
            return null;   // declined by the operator, and their call to make
        }

        try {
            $hits = $this->limiter->increment(self::GLOBAL_KEY, self::DECAY_SECONDS);
        } catch (Throwable $exception) {
            $this->logger->warning('visual-feedback: builtin rate limiter errored', [
                'exception' => $exception::class,
                'message' => RedactedFailure::message($exception),
                'floor' => 'global_rate_limit_only',
            ]);

            // Same switch as the per-subject limit, deliberately: two failure policies for one
            // backend would mean an operator who set `on_error` had answered half the question.
            return $this->settings->abuseOpensOnError()
                ? null
                : AbuseDecision::reject(RejectionReason::GlobalRateLimited, visible: true);
        }

        // Exactly the attempt that reaches the cap, so this fires once per window and does it one
        // report before anything is refused. An operator who reacts fast enough loses nothing, and
        // a signal that can wake somebody up is only worth having if it does not repeat a thousand
        // times an hour. Every refusal after this is still observable as ReportRejected.
        if ($hits === $cap) {
            $this->logger->error('visual-feedback: the instance-wide report cap has been reached', [
                'limit' => $cap,
                'window_seconds' => self::DECAY_SECONDS,
            ]);

            $this->events->dispatch(new InstanceRateLimitReached($cap, self::DECAY_SECONDS));
        }

        return $hits > $cap
            ? AbuseDecision::reject(RejectionReason::GlobalRateLimited, visible: true, retryAfter: $this->retryAfter(self::GLOBAL_KEY))
            : null;
    }

    /**
     * The verdict of the pot a widget's `rateLimit` asks for, or null where it sets none or the
     * attempt is under it.
     *
     * On top of the sender's limit and the instance cap, never instead of either, so a widget can
     * only be stricter than the floor: a reporter who switched to a widget without a pot still
     * meets every limit above. The pot is keyed by the widget's instance name, which the widget
     * seals, and by the subject of the sender's own limit, so two widgets of one name share a pot
     * and a client cannot reach a fresh one by renaming its widget. A backend error is answered by
     * the same `on_error` switch as the other two.
     */
    private function widgetPotVerdict(ReportAttempt $attempt): ?AbuseDecision
    {
        $limit = $this->widgetPot($attempt);

        if ($limit === null) {
            return null;
        }

        $key = $this->widgetPotKey($attempt);

        try {
            $hits = $this->limiter->increment($key, self::DECAY_SECONDS);
        } catch (Throwable $exception) {
            $this->logger->warning('visual-feedback: builtin rate limiter errored', [
                'exception' => $exception::class,
                'message' => RedactedFailure::message($exception),
                'floor' => 'widget_rate_limit_only',
            ]);

            return $this->settings->abuseOpensOnError()
                ? null
                : AbuseDecision::reject(RejectionReason::RateLimited, visible: true, detail: 'widget_rate_limit');
        }

        return $hits > $limit
            ? AbuseDecision::reject(RejectionReason::RateLimited, visible: true, detail: 'widget_rate_limit', retryAfter: $this->retryAfter($key))
            : null;
    }

    /** The widget's pot, or null where the attempt names none a limiter can count against. */
    private function widgetPot(ReportAttempt $attempt): ?int
    {
        return $attempt->widgetRateLimit !== null && $attempt->widgetRateLimit >= 1 ? $attempt->widgetRateLimit : null;
    }

    /** Hashed whole, so a name with the separator in it cannot reach another widget's pot. */
    private function widgetPotKey(ReportAttempt $attempt): string
    {
        return 'visual-feedback:abuse:widget:'.hash('sha256', ($attempt->widget ?? '')."\0".$this->rateLimitKey($attempt));
    }

    /**
     * Seconds until the pot under this key frees again, at least one, or null where the backend
     * cannot say. Asked only after a hit on the same backend has just answered, and never allowed
     * to turn a refusal into an error.
     */
    private function retryAfter(string $key): ?int
    {
        try {
            return max(1, $this->limiter->availableIn($key));
        } catch (Throwable) {
            return null;
        }
    }

    private function rateLimitKey(ReportAttempt $attempt): string
    {
        if ($attempt->reporter->isGuest) {
            // Per guest IP, keyed with the application key so an IPv6's colons stay cache-key-safe and no
            // address can be read back: a plain hash of an IPv4 address is undone by hashing all of them, and
            // a rate-limit key is a cache key, which an error tracker records.
            return 'visual-feedback:abuse:guest:'.hash_hmac('sha256', $this->rateLimitSubject($attempt->ipAddress), $this->settings->appKey());
        }

        return 'visual-feedback:abuse:user:'.($attempt->reporter->id ?? 'unknown');
    }

    /**
     * The address the guest bucket is keyed on: IPv4 whole, IPv6 truncated to its /64.
     *
     * The full IPv6 address would make the guest limit meaningless, at no cost to an attacker.
     * A residential IPv6 assignment is at least a /64 -- 2^64 addresses the same person may use --
     * and changing the interface identifier per request needs no proxy, no botnet and no
     * cooperation from anyone: one `ip addr add` and every request lands in its own 5/hour bucket.
     * Keyed whole, `2001:db8:1:2::1`, `::2` and `::ffff:ffff:ffff:ffff` hash to three unrelated keys
     * while sharing one /64.
     *
     * /64 is the boundary because it is the boundary the internet hands out. Truncating further
     * would fold unrelated customers of one ISP into a shared bucket; truncating less reopens the
     * hole above. IPv4 is left whole -- a /24 there is a neighborhood, not a household.
     *
     * That includes an IPv4 address written as IPv6. A dual-stack listener reports an IPv4 client
     * as `::ffff:a.b.c.d`, and the /64 of every such address is `::/64`, so truncated like any other
     * they would all share one bucket. A mapped address is keyed on its IPv4 form, the same key the
     * plain form gets. The
     * deprecated IPv4-compatible form (`::a.b.c.d`) is not mapped: no current stack reports it,
     * and its prefix also holds the loopback `::1`.
     *
     * A malformed or absent address keeps its old behavior and shares the `unknown` bucket, which
     * is deliberate: an adapter that cannot say who is calling gets the strictest treatment
     * available, not an exemption.
     */
    private function rateLimitSubject(?string $ipAddress): string
    {
        if ($ipAddress === null || ! str_contains($ipAddress, ':')) {
            return $ipAddress ?? 'unknown';
        }

        $packed = @inet_pton($ipAddress);

        if ($packed === false || strlen($packed) !== 16) {
            return $ipAddress;
        }

        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $ipv4 = inet_ntop(substr($packed, 12));

            return $ipv4 === false ? $ipAddress : $ipv4;
        }

        $network = inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8));

        return $network === false ? $ipAddress : $network.'/64';
    }
}
