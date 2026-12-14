<?php

declare(strict_types=1);

use Pushery\VisualFeedback\Metadata\MetadataSanitizer;
use Pushery\VisualFeedback\Support\EnvFlag;
use Pushery\VisualFeedback\Support\EnvSwitch;

return [

    /*
    |--------------------------------------------------------------------------
    | Visual Feedback for Laravel
    |--------------------------------------------------------------------------
    |
    | The single, complete configuration surface for the package. Publish it with
    | `php artisan vendor:publish --tag=visual-feedback-config`. Every option is
    | documented inline. Security-sensitive reads (abuse limits, attachment caps)
    | degrade closed when a key is missing — the package's Settings accessor never
    | reads a laxer value than the documented default.
    |
    */

    // Every switch in this file reads its env value through `EnvSwitch::read()`, and that is not
    // decoration. `env()` converts `true`, `false`, `empty` and `null`, each also in parentheses,
    // and hands back everything else as a string. A non-empty string is truthy, so without it
    // `VISUAL_FEEDBACK_ENABLED=off` would read as on. Nothing throws and nothing logs; from the
    // outside it looks like the package ignores the setting, and the direction is the unpleasant
    // one for every `*_ENABLED` and `*_CHANNEL_*` key here.
    //
    // A `(bool)` cast is not the cure, it is the more expensive version. `(bool) 'off'` is
    // `true` -- the cast confirms the non-empty string `env()` already returned. A key with such
    // a cast is no safer than one without it, while reading like a safeguard and stopping
    // nobody.
    //
    // `EnvSwitch::read()` reads `off`, `no`, `false` and `0` as off and `on`, `yes`, `true` and
    // `1` as on. A missing line, an empty value (`KEY=`), `empty`, `(empty)`, `null` and `(null)`
    // read as the default this file declares. Any other spelling, a typo included, stops the boot
    // with an error that names the variable. The rule lives in the package rather than here, so a
    // fix to it reaches a published copy of this file with the next update.
    //
    // Two switches read their value another way, on purpose: `webhook.include_reporter` keeps
    // `filter_var`, so an empty value and `KEY=null` drop the reporter's data as `false` does,
    // and `matomo.enabled` goes through `EnvFlag::boolean()`, where an empty value switches the
    // tracking off. A number keeps `filter_var` with `?? <default>`, and the `??` is
    // load-bearing: without it an unreadable value becomes `null`, and the right answer to
    // "cannot read that" is the default.

    // Master switch — a kill switch that needs no code change.
    //
    // False means, precisely: the widget renders one empty hidden element (a Livewire
    // component must have a root, so that is as close to nothing as markup gets), the
    // <x-visual-feedback::fab>, <x-visual-feedback::trigger> and <x-visual-feedback::scripts>
    // components render nothing at all — so neither JS bundle is requested either — and
    // the submit path refuses every request before it touches a rate limiter, a cache
    // or a disk. The refusal is visible — a page that was already open when you flipped the
    // switch tells its reporter the form is off, rather than showing a success screen for a
    // report nobody received. A `ReportRejected` event carries `RejectionReason::Disabled`, so
    // an operator can tell "switched off" from "under attack" in the same listener.
    //
    // An empty `VISUAL_FEEDBACK_ENABLED=` keeps the widget on: only `false`, `off`, `no` or `0`
    // switches it off. On a host where the widget is the way to report a barrier, an empty line
    // in a server's environment would otherwise take that way away without anybody noticing.
    'enabled' => EnvSwitch::read(env('VISUAL_FEEDBACK_ENABLED', true), true, 'VISUAL_FEEDBACK_ENABLED'),

    // Sign-in only. True means: no floating button, no trigger, no form for a guest, and a submit
    // from a guest session refused with `RejectionReason::AuthenticationRequired` — an enum case
    // rather than a validation error, so a host can tell it apart in a log.
    //
    // This is the strongest cost brake the package can offer, because it removes the anonymous
    // surface instead of bounding it. Everything under `abuse` limits traffic that is still
    // allowed to arrive; this decides whether it arrives.
    //
    // Off by default, and deliberately not for symmetry with the ceiling under `abuse` — that one
    // ships on. A ceiling that is too low costs an install some reports on its worst day. Turning
    // this on for a host who never asked would delete their entire guest audience, silently. A
    // default may be restrictive about volume; it must not be restrictive about who.
    //
    // "Signed in" is answered by the package's ResolvesReporter contract — the same one that
    // decides whose name is on a report — so a host on a non-default guard binds their own
    // resolver and this switch follows it. There is no second guard-name setting, because a
    // second answer could only disagree with the first.
    'require_authentication' => EnvSwitch::read(env('VISUAL_FEEDBACK_REQUIRE_AUTHENTICATION', false), false, 'VISUAL_FEEDBACK_REQUIRE_AUTHENTICATION'),

    // Not found for guests. On, everything `require_authentication` does applies, and every request
    // of the widget without an account answers 404 as well: the page that mounts it, every update of
    // it and both endpoints of the standalone widget, which knows no session. It is for a host that
    // draws the widget only behind its own sign-in and asks every Livewire request for its right.
    //
    // Off by default. Drawn on a page a guest sees, the widget would turn that page into a 404. With
    // it off, a submit after a session ended gets the line that asks the reporter to sign in.
    'not_found_for_guests' => EnvSwitch::read(env('VISUAL_FEEDBACK_NOT_FOUND_FOR_GUESTS', false), false, 'VISUAL_FEEDBACK_NOT_FOUND_FOR_GUESTS'),

    /*
    |--------------------------------------------------------------------------
    | Categories
    |--------------------------------------------------------------------------
    |
    | The feedback categories offered in the widget. Project-neutral and freely
    | extensible: add, rename, or remove a key here and add its matching label to
    | every locale's lang file. `visual` is this package's core category — the
    | screenshot exists for exactly that. Labels live only in lang
    | (`visual-feedback::messages.categories.<key>`), never here, so a missing
    | label falls back gracefully instead of leaking a raw translation key.
    |
    */
    'categories' => ['bug', 'visual', 'content', 'feature', 'question', 'other'],

    /*
    |--------------------------------------------------------------------------
    | Form fields
    |--------------------------------------------------------------------------
    |
    | Toggles and max lengths for the reporter's input fields. The limits are code
    | points, not bytes: they become Laravel `max:` rules on string attributes, and
    | that rule measures with `mb_strlen`. So `message` at 50 000 admits up to ~200 KB
    | of UTF-8, which is exactly why the shipped migration gives it `mediumText`
    | rather than MySQL's 64 KB `text` — size your own column the same way if you
    | write reports somewhere else. The shipped limits do stay inside the shipped
    | columns, and every release is checked for that. Two of those columns,
    | the reporter's name and email, take your application's default string length,
    | 255 unless `Schema::defaultStringLength()` lowers it: an application that sets
    | 191 there gets 191-wide columns, so keep `email` at or under that width.
    |
    | Every field has one key that says how you want it: `mode`, which is `off`,
    | `optional` or `required`. `off` keeps it out of the form entirely, `required`
    | refuses a submission without it, `optional` offers it and takes it if given.
    | Any other value shows the field as `optional`, so a typo never removes an
    | input; `true` and `false` read as `optional` and `off`.
    |
    | `message` has no `mode` on purpose. A feedback form without a message is not a
    | feedback form, and a switch nobody may turn is a lie in this file.
    |
    | Name, email and phone are asked of guests only. An authenticated reporter's
    | identity comes from the auth guard, so those three are not shown to them and
    | `mode` does not apply.
    |
    | Replaced two older shapes that answered the same question in two vocabularies:
    | `fields.*.enabled` (a boolean, and only for subject and phone) and
    | `guests.require_*` (name and email only). Both still work — the environment
    | variables fold into `mode` right here, and a config file published before this
    | release is honored by Settings::fieldMode(). Prefer `mode` in new code.
    |
    */
    'fields' => [
        'subject' => [
            'mode' => env('VISUAL_FEEDBACK_FIELD_SUBJECT_MODE')
                ?? (EnvSwitch::read(env('VISUAL_FEEDBACK_FIELD_SUBJECT', true), true, 'VISUAL_FEEDBACK_FIELD_SUBJECT') ? 'optional' : 'off'),
            'max_length' => filter_var(
                env('VISUAL_FEEDBACK_FIELD_SUBJECT_MAX_LENGTH', 150),
                FILTER_VALIDATE_INT,
                ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
            ) ?? 150,
        ],
        'message' => [
            'max_length' => filter_var(
                env('VISUAL_FEEDBACK_FIELD_MESSAGE_MAX_LENGTH', 50000),
                FILTER_VALIDATE_INT,
                ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
            ) ?? 50000,
        ],
        'name' => [
            'mode' => env('VISUAL_FEEDBACK_FIELD_NAME_MODE')
                ?? (EnvSwitch::read(env('VISUAL_FEEDBACK_GUEST_REQUIRE_NAME', false), false, 'VISUAL_FEEDBACK_GUEST_REQUIRE_NAME') ? 'required' : 'optional'),
            'max_length' => filter_var(
                env('VISUAL_FEEDBACK_FIELD_NAME_MAX_LENGTH', 150),
                FILTER_VALIDATE_INT,
                ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
            ) ?? 150,
        ],
        'email' => [
            'mode' => env('VISUAL_FEEDBACK_FIELD_EMAIL_MODE')
                ?? (EnvSwitch::read(env('VISUAL_FEEDBACK_GUEST_REQUIRE_EMAIL', false), false, 'VISUAL_FEEDBACK_GUEST_REQUIRE_EMAIL') ? 'required' : 'optional'),
            'max_length' => filter_var(
                env('VISUAL_FEEDBACK_FIELD_EMAIL_MAX_LENGTH', 254),
                FILTER_VALIDATE_INT,
                ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
            ) ?? 254,
        ],
        'phone' => [
            'mode' => env('VISUAL_FEEDBACK_FIELD_PHONE_MODE')
                ?? (EnvSwitch::read(env('VISUAL_FEEDBACK_FIELD_PHONE', false), false, 'VISUAL_FEEDBACK_FIELD_PHONE') ? 'optional' : 'off'),
            'max_length' => filter_var(
                env('VISUAL_FEEDBACK_FIELD_PHONE_MAX_LENGTH', 32),
                FILTER_VALIDATE_INT,
                ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
            ) ?? 32,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Guest reporters
    |--------------------------------------------------------------------------
    |
    | The unauthenticated path. Name, email and phone are asked of guests only —
    | an authenticated reporter's identity comes from the auth guard, and those
    | fields are neither shown to them nor revalidated.
    |
    | How much of it a guest has to give is set per field under `fields` above.
    | The `require_name` / `require_email` switches that used to live here moved
    | there as `mode`, so one question is answered in one vocabulary. Their
    | environment variables still work.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Attachments
    |--------------------------------------------------------------------------
    |
    | Uploaded files (and the screenshot). The disk defaults to a private local
    | disk — never a public one. Reports may contain sensitive screenshots, so a
    | public disk would expose them by URL. If you point this at S3, keep the
    | bucket private and serve via temporary URLs.
    |
    */
    'attachments' => [
        'disk' => env('VISUAL_FEEDBACK_ATTACHMENTS_DISK', 'local'),
        'directory' => env('VISUAL_FEEDBACK_ATTACHMENTS_DIR', 'visual-feedback'),
        // 0 takes no file: the forms then show no file field, and the server refuses one.
        'max_files' => filter_var(
            env('VISUAL_FEEDBACK_ATTACHMENTS_MAX_FILES', 5),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 0]],
        ) ?? 5,
        // 5 MB per file, in bytes. Written out rather than as `5 * 1024 * 1024`: the documented
        // default has to be the number a host types into a `.env`, and an arithmetic expression
        // is not one -- the same reason `global_rate_limit` below spells 1000 without separators.
        'max_file_size' => filter_var(
            env('VISUAL_FEEDBACK_ATTACHMENTS_MAX_FILE_SIZE', 5242880),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 5242880,
        // Bytes, and it bounds the uploads only — the screenshot is validated on its own
        // path against `screenshot.max_bytes` and never enters this sum. With both at their
        // shipped defaults one report can therefore carry 15 MB + 8 MB = 23 MB, which is the
        // number to size a disk quota or an MTA limit against, not this one.
        'max_total_size' => filter_var(
            env('VISUAL_FEEDBACK_ATTACHMENTS_MAX_TOTAL_SIZE', 15728640),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 15728640,   // 15 MB per report, in bytes
        'mimes' => ['jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'mp4', 'quicktime'],
        // px, either edge — decompression-bomb guard
        'max_image_dimension' => filter_var(
            env('VISUAL_FEEDBACK_ATTACHMENTS_MAX_IMAGE_DIMENSION', 15000),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 15000,
        // 100 MP — decompression-bomb guard
        'max_image_pixels' => filter_var(
            env('VISUAL_FEEDBACK_ATTACHMENTS_MAX_IMAGE_PIXELS', 100000000),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 100000000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Screenshot
    |--------------------------------------------------------------------------
    |
    | The client-side capture. `strategy` is the capture cascade: `auto` tries the
    | native Screen Capture API first and falls back to the DOM renderer; `native`
    | and `dom` force one; `off` disables the screenshot entirely. `debug` turns on
    | the library's own logging — leave it off in production, but know that silent
    | cross-origin discards are invisible without it.
    |
    */
    'screenshot' => [
        'strategy' => env('VISUAL_FEEDBACK_SCREENSHOT_STRATEGY', 'auto'), // auto|native|dom|off
        // An empty value keeps the shipped 2 rather than handing the capture an empty string.
        'scale' => is_string($scale = env('VISUAL_FEEDBACK_SCREENSHOT_SCALE', 2)) && trim($scale) === '' ? 2 : $scale,
        // The cap a capture must fit, on both ends: the browser scales a capture over it down
        // before the upload, and the server refuses one that still exceeds it. Every pass
        // costs detail, so lower `scale` rather than this when captures are routinely too large.
        'max_bytes' => filter_var(
            env('VISUAL_FEEDBACK_SCREENSHOT_MAX_BYTES', 8388608),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 8388608,   // 8 MB, in bytes
        'viewport_only' => true,                 // capture the visible viewport, not the full page
        // The forced background for a page whose html and body backgrounds are both
        // transparent while color-scheme is dark (the UA canvas is invisible to the renderer).
        // Any set background wins via the native cascade; this is only the last resort.
        'dark_fallback_color' => env('VISUAL_FEEDBACK_SCREENSHOT_DARK_FALLBACK', '#111827'),
        // Open <dialog> elements are always hidden — not togglable, because the key that
        // once offered it was read by nothing, and a switch that does nothing is worse than
        // no switch: somebody sets it and stops looking. If it needs to become configurable,
        // it needs a reader first.
        //
        // An `<img src="*.svg">` is not fetched and inlined. It goes through the
        // renderer's ordinary image path under `useCORS`, so a cross-origin SVG served
        // without CORS headers is missing from the capture like any other cross-origin
        // image — and one served from your own origin is captured like any other image.
        // Nothing here needs configuring; it is written down because an inlining pass is
        // the thing people assume, and assuming it hides a CORS problem behind a format.
        'flatten_custom_elements' => true,
        'iframe_placeholder' => true,
        'redact_attribute' => 'data-visual-feedback-redact',
        'debug' => EnvSwitch::read(env('VISUAL_FEEDBACK_SCREENSHOT_DEBUG', false), false, 'VISUAL_FEEDBACK_SCREENSHOT_DEBUG'),
        // The editor a reporter opens on a captured screenshot to crop it before attaching it. Off,
        // the preview offers no Edit button and the page never fetches the editor's file.
        'editor' => EnvSwitch::read(env('VISUAL_FEEDBACK_SCREENSHOT_EDITOR', true), true, 'VISUAL_FEEDBACK_SCREENSHOT_EDITOR'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Metadata
    |--------------------------------------------------------------------------
    |
    | Browser/environment metadata collected with the report. Freshly measured
    | client-side and re-validated server-side. Trim `collect` to only what you need:
    | the widget reads and sends only the fields it names.
    |
    | No raw IP address is ever stored, and none reaches the report, this metadata,
    | the database or any channel — the optional migration ships no `ip_address`
    | column at all. The address is read at submit, for one purpose: the guest rate
    | limit keys on an HMAC-SHA-256 of it under your application key, which lives in
    | your cache for the length of the window and nowhere else. Written out because
    | you may need it for your own processing record: a keyed hash of an IP is
    | pseudonymous, not anonymous.
    |
    */
    'metadata' => [
        // `referrer` is not in this list, and its absence is the point. It shipped enabled
        // until 0.6.0 and it is the one key here that can carry somebody else's secret.
        //
        // Under `Referrer-Policy: strict-origin-when-cross-origin` — the browsers' default, and what
        // a careful application sets — a browser sends the full URL including the path on a
        // same-origin navigation. The "strict-origin" half governs cross-origin requests only.
        //
        // A Laravel application routinely has routes whose path is the credential:
        //
        //     reset-password/{token}            Laravel
        //     email/verify/{id}/{hash}          Laravel
        //     magic-link/verify/{token}         pushery/email-magic-link-for-laravel
        //     magic-link/invitation/{token}     pushery/email-magic-link-for-laravel
        //     team-invitations/{token}          applications
        //
        // The page somebody lands on after one of those carries the widget — for a password
        // reset that is the ordinary path — so a report filed there wrote a working reset link
        // into its metadata, out by mail, through a queue, possibly into a shared inbox.
        //
        // Checking whether those routes render the widget is the wrong check, and it passes: the
        // leak is not the page reported from, it is the one before it.
        //
        // Add it back if you need it and know your policy. The sanitizer will keep only its
        // scheme and host either way — see MetadataSanitizer — so the path cannot come with it.
        // `url` already says where the reporter was, which is the question a bug report asks.
        //
        // `connection_type` is not in the list either: the effective type of the connection, `4g`
        // down to `slow-2g`, which only Chromium browsers report. A report from a signed-in member
        // carries the account, so it would be personal data on every report, and a bug report
        // rarely needs it. Add it where a slow connection is part of what you investigate, and
        // name it in your privacy notice.
        'collect' => [
            'url', 'title', 'user_agent',
            'viewport_width', 'viewport_height',
            'screen_width', 'screen_height',
            'device_pixel_ratio', 'scroll_y',
            'language', 'languages', 'timezone', 'platform',
            'touch', 'online', 'cookies_enabled', 'dark_mode',
        ],
        'max_value_length' => filter_var(
            env('VISUAL_FEEDBACK_CONTEXT_MAX_VALUE_LENGTH', 2000),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 2000,
        'user_agent_max' => 512,

        // The page a report is filed from keeps its path, which is the diagnosis, and loses what
        // can be a credential. Its query is dropped unless this is true, because a signed URL, an
        // `?email=` and a search term live there. The fragment and any user info are never kept.
        'url_query' => false,

        // Routes whose path is a credential. Each `*` is one path segment, stored as `{token}`,
        // wherever the route sits in the path (behind a locale or a mount prefix too). The
        // default covers Laravel's, Laravel UI's and Jetstream's token routes and the magic links
        // of pushery/email-magic-link-for-laravel. Add your own application's:
        // [...MetadataSanitizer::TOKEN_PATHS, 'invite/*'].
        'url_token_paths' => MetadataSanitizer::TOKEN_PATHS,
    ],

    /*
    |--------------------------------------------------------------------------
    | Abuse protection
    |--------------------------------------------------------------------------
    |
    | The built-in floor (honeypot + time trap + rate limits) is always active,
    | even under another driver — no `driver` value removes it. One value does turn
    | a third of it off, deliberately and by name: `min_fill_seconds = 0` disarms
    | the time trap, because the whole check is gated on the minimum being above
    | zero. It exists for test suites, which submit instantly; that is also how it
    | reaches a published config and then production. Nothing logs it and `php
    | artisan about` does not mention it, so if you are auditing an install, this
    | is the value to read.
    |
    | `driver` selects an additional layer that runs on
    | top of the floor and can only ever reject more, never less: `builtin` (floor
    | only), `turnstile` (Cloudflare Turnstile, which ships, and what `builtin`
    | becomes once both `turnstile` keys are set), `none` (floor still on), or any
    | key you register yourself with
    | `VisualFeedback::extendAbuse($key, fn () => new YourGate)`. The set is
    | deliberately open — naming a key with no gate registered logs a warning and
    | leaves the floor carrying the request, it never protects nothing silently.
    | Limits are per hour. `on_error` is the failure mode of the builtin floor's own
    | limiter: `open` lets a submission through if that check errors. An additional
    | driver has its own, under `drivers.<name>.on_error` — same two words and the same
    | shipped default, `open`. They differ in subject, and in what a key that is missing
    | altogether reads as: the floor's as closed, an added driver's as open.
    |
    */
    'abuse' => [
        'driver' => env('VISUAL_FEEDBACK_ABUSE_DRIVER', 'builtin'), // builtin|turnstile|none|any key you register
        // per authenticated user per hour. The floor is 1: a per-sender limit cannot be switched
        // off, so anything below 1 keeps the shipped value, here as in Settings. Only
        // `global_rate_limit` below reads `0` as off.
        'rate_limit' => filter_var(
            env('VISUAL_FEEDBACK_ABUSE_RATE_LIMIT', 30),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 30,
        // per guest IP per hour (IPv6: per /64, see the abuse page), with the same floor of 1
        'guest_rate_limit' => filter_var(
            env('VISUAL_FEEDBACK_ABUSE_GUEST_RATE_LIMIT', 5),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 5,

        /*
         * The ceiling for the whole application, per hour, counted across every reporter and
         * every address. `0` switches it off.
         *
         * The two limits above count per subject, and a distributed sender never meets either:
         * a thousand addresses that each stay under the guest limit are a thousand reports an
         * hour between them, and on the mail channel that is a thousand messages with their
         * attachments at a provider billing per message and per byte. This is the key that
         * bounds what an attack costs rather than what one attacker gets.
         *
         * It ships switched on, and the number is chosen to be invisible to any plausible
         * feedback volume while still turning "unbounded" into "bounded" — a form that really
         * takes more than a thousand reports an hour should say so here rather than inherit a
         * ceiling. Reaching it dispatches `InstanceRateLimitReached` once per window and writes
         * an `error` line; refusals after that carry `RejectionReason::GlobalRateLimited`, so a
         * host can tell "this sender had their share" from "the application did".
         *
         * Important. The filter is not decoration, and the fallback is the half that matters. `env()`
         * hands back a string, and the accessor that reads this key takes an `int` — so a bare
         * `env()` here would have made the key look settable and do nothing, which is the exact
         * failure this package has already paid for once on its boolean switches. `"0"` has to
         * survive as the integer `0`, because that is how an operator declines a ceiling they
         * know is wrong for them; `FILTER_NULL_ON_FAILURE` is what keeps it from colliding with
         * the failure value. And anything unreadable falls back to the shipped cap rather than to
         * `0`: a typo must not silently remove the ceiling.
         *
         * Written `1000` rather than `1_000`, and the guard that compares this literal with the
         * documented one is why: the documentation states a default a reader types into a `.env`,
         * and `1_000` is not that. The digit separator is a PHP nicety; this number now has a
         * second home where it is not one.
         */
        'global_rate_limit' => filter_var(
            env('VISUAL_FEEDBACK_ABUSE_GLOBAL_RATE_LIMIT', 1000),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 0]],
        ) ?? 1000,

        // server-anchored time trap; `0` switches it off
        'min_fill_seconds' => filter_var(
            env('VISUAL_FEEDBACK_ABUSE_MIN_FILL_SECONDS', 3),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 0]],
        ) ?? 3,

        /*
         * The failure mode of the builtin floor's own limiter. `open` lets a submission through
         * when that check errors; anything else is closed.
         *
         * Lower-cased and trimmed before it is stored, which a bare `env()` would not do. The
         * accessor compares against the exact word `open`, so `OPEN` in a `.env` would degrade
         * closed — the safe direction, and still not what the person who typed it meant. A host
         * whose cache is also the thing being rate-limited is exactly who reaches for this key,
         * and they should not have to discover the casing rule from a silent refusal.
         */
        'on_error' => mb_strtolower(trim((string) env('VISUAL_FEEDBACK_ABUSE_ON_ERROR', 'open'))), // open|closed — builtin only

        /*
         * The failure mode for the selected additional driver, when the map below says nothing
         * about it. `open` is the shipped default and what every driver gets without a word.
         *
         * It exists because the map cannot be reached from the environment and the scalar can.
         * `drivers` is keyed by a name a host chooses, and no environment variable can express a
         * map — so a consumer who does not publish the configuration had no way at all to harden
         * the one driver they actually run. That is the asymmetry a consuming application
         * reported: the builtin switch became settable and this one would have stayed behind.
         *
         * The map still wins where it speaks. A host who publishes the configuration and writes
         * `'turnstile' => ['on_error' => 'closed']` keeps saying it per driver, which is the
         * finer instrument and the reason the map exists.
         */
        'driver_on_error' => mb_strtolower(trim((string) env('VISUAL_FEEDBACK_ABUSE_DRIVER_ON_ERROR', 'open'))), // open|closed

        /*
         * The failure mode of an additional driver, keyed by the same name `driver` selects
         * above. `open` is the default for every driver, listed here or not, and is what ships:
         * when that gate's own check throws, the submission goes through on the floor alone —
         * a Cloudflare outage must not take every feedback form on the internet offline.
         *
         * `closed` buys the other trade, and it exists because "the floor still ran" is not the
         * reassurance it sounds like for everyone. The floor is a honeypot, a time trap and five
         * reports per hour per guest IP; on an install that mails every report with its
         * attachments, an afternoon of that is a bill. Under `closed` a submission is refused
         * while the driver is not answering, with reason `gate_unavailable` so a host can tell
         * a provider outage from real bot defense.
         *
         * Per driver rather than one global switch: two layered gates can differ in how much
         * their absence costs, and the answer for a paid challenge provider is rarely the answer
         * for a gate that only reads a header.
         *
         *   'botgate' => ['on_error' => 'closed'],
         */
        'drivers' => [],

        /*
         * Cloudflare Turnstile, the additional driver this package ships. Both keys belong to a
         * widget created in the Cloudflare dashboard: the site key is public and goes into the
         * page, the secret key stays on the server and verifies each token with Cloudflare.
         *
         * Off while either key is missing. With both set, `driver` at `builtin` becomes
         * `turnstile`: the form shows the widget, and the gate verifies its token after the floor,
         * which still runs first. Any other `driver`, `none` included, keeps its meaning. What an
         * outage at Cloudflare does is `drivers.turnstile.on_error`, or `driver_on_error`.
         */
        'turnstile' => [
            'site_key' => env('VISUAL_FEEDBACK_ABUSE_TURNSTILE_SITE_KEY'),
            'secret_key' => env('VISUAL_FEEDBACK_ABUSE_TURNSTILE_SECRET_KEY'),
        ],

        /*
         * A Blade view rendered inside the form, for a challenge widget your gate verifies.
         * Null renders nothing at all, or the Turnstile widget while the shipped `turnstile`
         * driver is on. The view is included as-is inside `wire:ignore`, so Livewire's DOM
         * morphing cannot destroy a third-party widget between updates — the failure that costs
         * everyone who wires one of these by hand. Bind whatever the widget produces into
         * `challenge` (e.g. `wire:model="challenge.token"`); it reaches your gate on
         * `ReportAttempt::$challenge`, untouched and untrusted.
         */
        'challenge_view' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Privacy acknowledgment
    |--------------------------------------------------------------------------
    |
    | The privacy notice shown to guests before they submit. `source` chooses where
    | the notice text/URL comes from: null (none), `url` (the `url` below),
    | `legal-consent` (the pushery/legal-consent bridge), or a fully-qualified class
    | name implementing the privacy-notice contract. Distinct from consent.
    |
    */
    'privacy' => [
        'source' => env('VISUAL_FEEDBACK_PRIVACY_SOURCE'), // null|url|legal-consent|FQCN
        'url' => env('VISUAL_FEEDBACK_PRIVACY_URL'),

        // Which pushery/legal-consent document the `legal-consent` source reads its
        // acknowledgment sentence from. Only used by that source.
        //
        // `url` above stays required with this source: legal-consent registers no public route
        // that displays a document (deliberately — the page belongs to your app), and a required
        // checkbox whose full text cannot be opened is an uninformed clickwrap. So point `url` at
        // your own privacy page; this source only replaces the checkbox label with the sentence
        // that document actually publishes, in the reporter's locale.
        'document_key' => env('VISUAL_FEEDBACK_PRIVACY_DOCUMENT_KEY', 'privacy'),

        /*
         * Who acknowledges the notice before a report goes out: `guests`, or `everyone`, signed-in
         * reporters included, for a form where everybody who writes confirms it, such as a contact
         * form. Per widget under `instances`, keyed by the `instance` name it is mounted with:
         *
         *     'instances' => [
         *         'contact' => ['ask' => 'everyone'],
         *     ],
         *
         * A source implementing PrivacyNoticeContentSource hands the form the text of the notice for
         * each widget, which it shows beside the checkbox, so the notice needs no page of its own.
         */
        'ask' => 'guests',
        'instances' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Delivery channels
    |--------------------------------------------------------------------------
    |
    | Where a report is delivered. Each channel is its own array (not a bare
    | boolean) so every channel — not just mail — gets independent queue tuning:
    | its own `connection`, `queue`, `tries` and `backoff`.
    |
    | `connection` is the name of a queue connection from config/queue.php — the worker
    | that carries the job — not a database connection. Left unset, the job runs on the
    | application's default queue connection, which is what almost every host wants; set
    | it when report delivery should not share a worker with the rest of the app.
    | `database` uses the optional migration; it is off by default.
    |
    */
    'channels' => [
        'mail' => [
            // An empty `VISUAL_FEEDBACK_CHANNEL_MAIL=` keeps mail on. With the other channels at
            // their defaults a report leaves by mail alone, and an empty line would drop every
            // report without anybody noticing.
            'enabled' => EnvSwitch::read(env('VISUAL_FEEDBACK_CHANNEL_MAIL', true), true, 'VISUAL_FEEDBACK_CHANNEL_MAIL'),
            'connection' => env('VISUAL_FEEDBACK_MAIL_CONNECTION'),
            'queue' => env('VISUAL_FEEDBACK_MAIL_QUEUE'),
            'tries' => filter_var(
                env('VISUAL_FEEDBACK_MAIL_TRIES', 3),
                FILTER_VALIDATE_INT,
                ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
            ) ?? 3,
            'backoff' => 30,
        ],
        'database' => [
            'enabled' => EnvSwitch::read(env('VISUAL_FEEDBACK_CHANNEL_DATABASE', false), false, 'VISUAL_FEEDBACK_CHANNEL_DATABASE'),
            'connection' => env('VISUAL_FEEDBACK_DATABASE_CONNECTION'),
            'queue' => env('VISUAL_FEEDBACK_DATABASE_QUEUE'),
            'tries' => filter_var(
                env('VISUAL_FEEDBACK_DATABASE_TRIES', 3),
                FILTER_VALIDATE_INT,
                ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
            ) ?? 3,
            'backoff' => 30,
        ],
        'webhook' => [
            'enabled' => EnvSwitch::read(env('VISUAL_FEEDBACK_CHANNEL_WEBHOOK', false), false, 'VISUAL_FEEDBACK_CHANNEL_WEBHOOK'),
            'connection' => env('VISUAL_FEEDBACK_WEBHOOK_CONNECTION'),
            'queue' => env('VISUAL_FEEDBACK_WEBHOOK_QUEUE'),
            'tries' => filter_var(
                env('VISUAL_FEEDBACK_WEBHOOK_TRIES', 3),
                FILTER_VALIDATE_INT,
                ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
            ) ?? 3,
            'backoff' => 30,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Mail channel
    |--------------------------------------------------------------------------
    |
    | The mailed report. `locale` renders the mail in a fixed locale (null = the
    | app's current/fallback locale); set it to `reporter` to render in the
    | reporter's locale. `reply_to_reporter` sets Reply-To to the reporter's email
    | when they gave one, so a maintainer can reply directly.
    |
    */
    'mail' => [
        'to' => env('VISUAL_FEEDBACK_MAIL_TO'),

        /*
         * The mailer reports go through, by its name in `mail.mailers`. Empty sends them through
         * `mail.default`. Name one when the application's own mail is silent on purpose, on
         * `array` in a demo tenant for instance, and feedback has to arrive all the same: the
         * channel then sends through this mailer and checks that this one delivers.
         */
        'mailer' => env('VISUAL_FEEDBACK_MAIL_MAILER'),

        /*
         * The addresses a per-instance `recipient` mount prop may name, besides `to` itself.
         *
         * The widget can be mounted with its own recipient, so feedback from one page reaches the
         * team that owns it. A `#[Locked]` property is the wrong instrument for trusting that
         * value: a lock throws during hydration, which on a widget living in the host's layout
         * answers ordinary navigation with a 419 nobody can catch.
         *
         * So the trust sits where it can be checked. An address is permitted when it is `to`
         * or appears on this list, and nothing else reaches `Mail::to()` — whatever a browser
         * sends. Empty is the shipped state and means "only `to`", which is what an application
         * that never used the prop already had.
         *
         * A host that does use it lists its addresses here. Passing one that is not listed fails
         * at the call site with a message naming this key, because that is a developer's mistake
         * and a developer can fix it; the alternative was a value a visitor could rewrite.
         */
        'allowed_recipients' => [],

        /*
         * The sender's name and the subject of the mail a widget instance sends, keyed by the
         * `instance` name the widget is mounted with. An instance not listed, and a widget without
         * a name, keep `mail.from.name` and the subject as it is.
         *
         *     'instances' => [
         *         'contact' => [
         *             'from_name' => 'Example Contact',
         *             'subject' => '[Contact] {subject}: a message from {name}',
         *         ],
         *     ],
         *
         * `{category}` is the category's label, `{subject}` the reporter's subject or the first
         * words of the message, and `{name}` the reporter's name. The address stays `mail.from`.
         */
        'instances' => [],
        'from' => [
            'address' => env('VISUAL_FEEDBACK_MAIL_FROM_ADDRESS'),
            // Falls back to the application name, as a new Laravel application's `.env.example`
            // does with `MAIL_FROM_NAME="${APP_NAME}"`.
            // Without a default this key was worse than the framework value it overrides: the
            // From header arrived as a bare address, and a report from a product nobody can name
            // reads like an unattended relay rather than like feedback somebody just gave.
            'name' => env('VISUAL_FEEDBACK_MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
        ],
        'reply_to_reporter' => true,
        'locale' => env('VISUAL_FEEDBACK_MAIL_LOCALE'), // null|<locale>|reporter

        // How much of the message goes into the subject line when the reporter left the subject
        // field empty — which is the normal case, because that field is optional by design.
        //
        // Without this the fallback would be the bare category, so an inbox of twenty reports
        // would read as "Bug / Bug / Feature / Bug": every line identical, none of them telling
        // you which one to open first. The composed line is `Category - the first words of the
        // message ...`.
        //
        // 60 is measured rather than picked. The longest category label this package ships is
        // 16 characters ("Weergaveprobleem", nl), the separator costs 3, so the whole line stays
        // at or under 79 - inside the ~60-80 characters a mail client shows in its list view.
        //
        // Set it to 0 for the category alone, no excerpt.
        // Tested before it is trusted, not cast. `(int) 'abc'` is `0`, and `0` is a documented
        // setting here -- the line above says so -- so a bare cast made a typo indistinguishable
        // from a host that meant it, and silently dropped the excerpt.
        'subject_excerpt_length' => filter_var(
            env('VISUAL_FEEDBACK_MAIL_SUBJECT_EXCERPT', 60),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 0]],
        ) ?? 60,
        'attach_files' => true,

        // Refuse to "deliver" through a transport that accepts a message and drops it — `log`,
        // `array`, or a `failover`/`roundrobin` chain that can fall through to one.
        //
        // On such a transport `Mailer::send()` succeeds, so the report gets a delivered receipt,
        // fires ReportDelivered, releases its attachments and shows the reporter a success state
        // while nothing left the building. With this on, the channel is skipped and says so in
        // the log instead. Laravel's own default is `env('MAIL_MAILER', 'log')`, so a host lands
        // there by configuring nothing at all.
        //
        // Turn it off to send through the log transport on purpose — reading a rendered report in
        // `laravel.log` during development is a legitimate thing to want. It is never consulted
        // while the application runs its tests, where `array` is the correct answer.
        // An empty value keeps the check on: only an explicit false switches it off.
        'require_deliverable_transport' => EnvSwitch::read(env('VISUAL_FEEDBACK_MAIL_REQUIRE_DELIVERABLE_TRANSPORT', true), true, 'VISUAL_FEEDBACK_MAIL_REQUIRE_DELIVERABLE_TRANSPORT'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook channel
    |--------------------------------------------------------------------------
    |
    | The signed webhook fallback used when pushery/webhooks-for-laravel is not
    | installed. The request carries three headers: `X-Visual-Feedback-Signature`,
    | `X-Visual-Feedback-Timestamp` and `X-Visual-Feedback-Id` (the report UUID, your
    | idempotency key).
    |
    | The signature is a hex HMAC-SHA256 over "{timestamp}.{rawBody}" — the timestamp,
    | a literal dot, then the exact bytes of the request body — keyed with `secret`.
    | not over the body alone: the timestamp is inside the MAC so a captured request
    | cannot be replayed later with its own header rewritten. A verifier that hashes
    | the body alone rejects every genuine delivery. The verification recipe is on the
    | Delivery channels page.
    |
    */
    'webhook' => [
        'url' => env('VISUAL_FEEDBACK_WEBHOOK_URL'),
        // Required for the fallback sender, not optional: an empty HMAC key yields a
        // signature anybody who knows the URL can reproduce, so a secretless channel
        // reports itself unavailable and is skipped rather than signing with nothing. A
        // receiver that ignores the signature header is satisfied by any string.
        'secret' => env('VISUAL_FEEDBACK_WEBHOOK_SECRET'),
        // seconds. Floor 1, not 0: for most HTTP clients `0` means wait forever, so a typo
        // that fell back to zero would turn a hardening value into a hang.
        'timeout' => filter_var(
            env('VISUAL_FEEDBACK_WEBHOOK_TIMEOUT', 5),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 5,
        // The receiver may be a third party, so the payload never carries attachment
        // paths/binaries. Set this false to also drop reporter PII (name/email/id),
        // leaving only `is_guest` in the reporter block. An empty value drops it as well:
        // an empty line never adds personal data to a payload that leaves the application.
        'include_reporter' => filter_var(env('VISUAL_FEEDBACK_WEBHOOK_INCLUDE_REPORTER', true), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Database channel
    |--------------------------------------------------------------------------
    |
    | The optional reports table. Its migration is published rather than
    | auto-loaded: run `--tag=visual-feedback-migrations` only if you enable the
    | database channel.
    |
    */
    'database' => [
        'table' => 'visual_feedback_reports',
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Housekeeping, and it takes two commands rather than one. `visual-feedback:prune`
    | reads `reports_days` and `prune_delivered_only`; `orphan_attachments_min_age` is
    | read by `visual-feedback:sweep-orphans` and by nothing else — so tuning it while
    | scheduling only `prune` sweeps no orphan at all. `reports_days` deletes reports
    | older than N days (null = keep forever); a value under one day would delete every
    | report, so `prune` refuses it. `orphan_attachments_min_age` (minutes) must stay
    | above the queue retry horizon so a still-delivering report's files are never swept. `prune_delivered_only` keeps undelivered reports until they land —
    | judged from the delivery snapshot stored on the row, and only for the other
    | channels: the database channel writes that snapshot before settling its own
    | receipt, so its own entry always reads `pending` and would hold back every row.
    |
    */
    'retention' => [
        'reports_days' => env('VISUAL_FEEDBACK_RETENTION_DAYS'),
        // minutes (24 h) — must stay above the queue retry horizon, so the floor is 1 rather
        // than 0: a zero here would delete an attachment a retry is still on its way to use.
        'orphan_attachments_min_age' => filter_var(
            env('VISUAL_FEEDBACK_RETENTION_ORPHAN_ATTACHMENTS_MIN_AGE', 1440),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 1440,
        // `true` holds a report back from pruning while one of its channels has not delivered it;
        // `false` makes `reports_days` a hard ceiling. An empty value keeps `true`: an empty line
        // must not delete a report no channel has delivered.
        'prune_delivered_only' => EnvSwitch::read(env('VISUAL_FEEDBACK_RETENTION_PRUNE_DELIVERED_ONLY', true), true, 'VISUAL_FEEDBACK_RETENTION_PRUNE_DELIVERED_ONLY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | `state_store` names the cache store the bookkeeping of a delivery and the
    | erasure records live on: the receipt of each channel, the claim that makes
    | it settle once, the attachment counter, and what `visual-feedback:forget`
    | erased. Null keeps them on the default store. Name a store of its own that
    | keeps its entries and that a `cache:clear` of the default store does not
    | reach: not the table, the Redis database or the directory the default
    | store uses.
    |
    */
    'cache' => [
        'state_store' => env('VISUAL_FEEDBACK_STATE_STORE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | UI
    |--------------------------------------------------------------------------
    |
    | The default trigger surface. `trigger` is `fab` (the package places a
    | floating action button), `inline` (no modal — the form renders in the page,
    | as a contact form does), or `none` (no button; you place your own trigger or
    | dispatch `visual-feedback:open` yourself).
    |
    | A `mode` mount prop on the widget overrides this per instance, so a page can
    | carry both an inline form and a modal.
    |
    | `assets` is the base URL the published JS bundles are served from. A host that serves
    | them from its own origin or a CDN uploads all four IIFE files of `dist/`, each requested
    | in its own situation:
    |
    | - `visual-feedback-widget.iife.js` registers the Alpine components every template binds
    |   to, and is always requested.
    | - `visual-feedback.iife.js`, the capture bundle, is requested while `screenshot.strategy`
    |   is not `off`.
    | - `visual-feedback-renderer.iife.js`, the DOM renderer, is appended by the capture
    |   bundle when a screenshot is taken.
    | - `visual-feedback-editor.iife.js` is appended when a reporter opens a screenshot to edit
    |   it, while `screenshot.editor` is on.
    |
    | The ESM builds and `visual-feedback.chunk.js` are for a bundler that imports them from
    | `vendor/`, and nothing requests them from this URL.
    |
    */
    'ui' => [
        // Which view tree renders. `auto` serves the WireKit tree when a new enough WireKit is
        // installed and the framework-free tree otherwise; `plain` and `wirekit` force one.
        //
        // Before this key the WireKit tree was reachable only by publishing it into the host's
        // resources/views/vendor — so using it meant maintaining a copy of these templates, and
        // every package update silently left that copy behind. Choosing at runtime keeps the
        // templates in the package where updates reach them; publishing still works and still
        // wins, for a host that genuinely wants to edit them.
        'variant' => env('VISUAL_FEEDBACK_UI_VARIANT', 'auto'), // auto|plain|wirekit
        'trigger' => env('VISUAL_FEEDBACK_UI_TRIGGER', 'fab'), // fab|inline|none

        // The corner the floating trigger sits in: bottom-end|bottom-start|top-end|top-start. It
        // is read logically in both view trees, so `end` follows the writing direction and a
        // right-to-left application mirrors the trigger. bottom-right, bottom-left, top-right and
        // top-left still work and mean their left-to-right corner, so a published config that
        // carries one of them needs no edit.
        'position' => env('VISUAL_FEEDBACK_UI_POSITION', 'bottom-end'),

        // The glyph on the WireKit tree's floating trigger, as a WireKit icon alias. A plus reads as "create
        // something", so the default is `message`; set `plus` for the glyph earlier releases showed. A name
        // WireKit does not declare, or a WireKit older than v2.27.0, keeps the plus. The plain tree's trigger is
        // a text button and ignores this.
        'fab_icon' => env('VISUAL_FEEDBACK_UI_FAB_ICON', 'message'),

        // What turns the plain tree dark. `media` follows the operating system. `class` follows
        // your application instead: the widget is dark while `dark_selector` matches <html> or an
        // element around the widget, and light on a dark system while your application is light.
        // `.dark` is the class Tailwind's `dark` variant and WireKit's theme script set; a selector
        // such as `[data-theme="dark"]` works too. One that could break out of its rule, with a
        // brace, a semicolon, a slash or a bracket left open, is `.dark`. The WireKit tree takes its
        // colors from the kit and ignores both keys.
        'dark_mode' => env('VISUAL_FEEDBACK_UI_DARK_MODE', 'media'), // media|class
        'dark_selector' => env('VISUAL_FEEDBACK_UI_DARK_SELECTOR', '.dark'),

        // How `@include('visual-feedback::style')` brings the widget's stylesheet into a page. `link` writes a
        // <link> to the file the package serves at `visual-feedback/stylesheet/<digest>.css`, which a browser
        // keeps until the sheet changes. `inline` writes the whole sheet into every page, for a setup that
        // cannot load it as a file. An include given `['inline' => true]` or `false` decides for itself.
        'stylesheet' => env('VISUAL_FEEDBACK_UI_STYLESHEET', 'link'), // link|inline
        'assets' => env('VISUAL_FEEDBACK_UI_ASSETS'),

        // Where a page loads the widget's scripts from while `assets` is empty. `published` loads the copy
        // `vendor:publish --tag=visual-feedback-assets` put under public/vendor/visual-feedback. `route` loads them
        // from the package itself at `visual-feedback/script/<digest>/<file>`, which needs no publish: the digest
        // covers all four files, and a server that holds other bytes answers that address with `no-cache`. That
        // matters where several servers switch to a release one after the other, because a web server serving
        // `public/` answers a newer page's address with its own older file. `assets` wins over both.
        'scripts' => env('VISUAL_FEEDBACK_UI_SCRIPTS', 'published'), // published|route

        // Subresource Integrity on all four bundles: the two script tags, `visual-feedback-widget.iife.js`
        // and `visual-feedback.iife.js`, and the two files the capture bundle appends from the same
        // origin, `visual-feedback-renderer.iife.js` and, while `screenshot.editor` is on,
        // `visual-feedback-editor.iife.js`. Off by default, and the default is the careful answer
        // rather than the lazy one: turning it on says the origin in `assets` mirrors this release's
        // bundles byte for byte. A CDN that re-minifies, or that still carries the previous version,
        // then fails the check — the browser drops the script, and a widget whose bundle never loaded
        // renders perfectly and does nothing.
        //
        // It only does anything when `assets` points somewhere else. Served from your own
        // `public/` the bytes are already same-origin, and the digest would be checking the file
        // against itself.
        'assets_integrity' => EnvSwitch::read(env('VISUAL_FEEDBACK_UI_ASSETS_INTEGRITY', false), false, 'VISUAL_FEEDBACK_UI_ASSETS_INTEGRITY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Standalone widget
    |--------------------------------------------------------------------------
    |
    | The widget for a page without a session and without Livewire, such as a
    | page served from a shared cache. Its two routes exist only where the host
    | registers them with StandaloneRoutes::register(). `token_ttl` is how many
    | seconds the form token the widget fetches on opening stays valid.
    |
    */
    'standalone' => [
        'token_ttl' => filter_var(
            env('VISUAL_FEEDBACK_STANDALONE_TOKEN_TTL', 7200),
            FILTER_VALIDATE_INT,
            ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]],
        ) ?? 7200,
    ],

    /*
    |--------------------------------------------------------------------------
    | Context providers
    |--------------------------------------------------------------------------
    |
    | Globally registered ReportContextProvider class names. They add structured
    | context (app version, tenant, feature flags, …) to every report. Per-instance
    | context is passed as widget mount props instead.
    |
    */
    'context_providers' => [],

    /*
    |--------------------------------------------------------------------------
    | Matomo
    |--------------------------------------------------------------------------
    |
    | With pushery/matomo-analytics-for-laravel installed, every accepted
    | report is tracked as a Matomo event: the category and the action below,
    | and the report's own category as its name. `{mode}` in either is the
    | widget's mode, `modal` or `inline`. `instances` overrides both for a
    | widget mounted with that `instance` name, and only for a name listed
    | there. `skip` names an invokable class, resolved from the container,
    | whose `__invoke(ReportSubmitted $event): bool` answers true for a report
    | that is not tracked, an administrator's for example. Without the
    | package nothing is tracked, whatever these say.
    |
    */
    'matomo' => [
        'enabled' => EnvFlag::boolean(env('VISUAL_FEEDBACK_MATOMO_ENABLED', true), true),
        'event' => [
            'category' => env('VISUAL_FEEDBACK_MATOMO_EVENT_CATEGORY', 'visual-feedback'),
            'action' => env('VISUAL_FEEDBACK_MATOMO_EVENT_ACTION', 'submit'),
        ],
        //     'instances' => ['contact' => ['category' => 'contact']],
        'instances' => [],
        'skip' => null,
    ],

];
