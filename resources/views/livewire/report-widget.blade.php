@php
    // Which control carries the invalid state -- decided once, so the eight call sites below
    // cannot drift apart, and null whenever the failure was not the reporter's doing.
    //
    // `$failedField` alone would be wrong here. It is a focus target: a listener veto, a rate
    // limit and the master switch being off all point it at the message box while the message
    // the reporter wrote is fine. Marking that control invalid would tell a screen reader the
    // text is wrong because the widget is switched off. `$failedFieldInvalid` is the server's
    // answer to the other question, decided where the rejection reason is still known.
@endphp
@php($vfInvalidField = $failedFieldInvalid ? $failedField : null)
<div
    {{-- Browser metadata collector. Untrusted by design — the server MetadataSanitizer
         enforces the allowlist, caps, http(s)-only URLs and never-IP. It is measured
         fresh at open and again at submit (never frozen at page load — a viewport or
         scroll change between the two would otherwise ship stale data). darkMode reads
         the app appearance (`.dark`/`.light` on <html>) before the OS preference, so a
         light app on a dark OS is not mislabeled. `user_agent` is deliberately omitted
         here — the server overrides it with the request's own, unspoofable value. --}}
    {{-- The logic of this attribute lives in the bundle, as a registered Alpine component. Not
         a CSP variant of the template — the same form serves both Alpine builds.

         The attribute cannot hold it: an object literal with method shorthand, `const`, `if`, `return`,
         default parameters, arrow functions and bare `document`/`window` is outside the CSP
         grammar on six independent counts, and a rejected `x-data` leaves the element with an
         empty scope — every directive beneath it then does nothing, with only the browser console
         to show for it. --}}
    x-data="visualFeedbackWidget()"
    {{-- Single open handler for all three trigger paths (built-in FAB, standalone
         <x-visual-feedback::fab> / <x-visual-feedback::trigger>, and a host's own
         $dispatch('visual-feedback:open')). Each dispatches this window event; the handler here
         re-measures metadata and opens the native modal. --}}
    x-on:visual-feedback:open.window="vfOpen($event)"
    {{-- The name this widget answers to, read by the handler above: an open event opens the widget
         it names, and one that names none opens a widget without a name. --}}
    @if ($instance !== null)
        data-visual-feedback-instance="{{ $instance }}"
    @endif
    {{-- Inline only: the first focus into the form anchors the time trap where this session
         holds no anchor, which is the case on a page a full-page cache served. It never moves an
         anchor that is there. --}}
    @if ($mode === 'inline')
        x-on:focusin.once="vfInlineFocus()"
    @endif
>
    @if ($showFab)
        {{-- Built-in FAB (modal mode) — the same component a host can also place itself. --}}
        <x-visual-feedback::fab :position="$fabPosition" :instance="$instance" :label="$widgetTexts['heading']" />
    @endif

    {{-- The panel. In modal mode it is a real modal <dialog> (top layer, focus-trapped by the
         browser); in inline mode it is that same element with `open` on it.

         That is not the same as in-flow, which this comment claimed until the layout was
         measured: the UA stylesheet gives every <dialog> `position: absolute` and only
         `dialog:modal` `position: fixed`. An open inline dialog therefore contributes nothing
         to its container's height and centers itself in the viewport rather than in its own
         column, so the stylesheet puts it back into the flow explicitly — see
         `.visual-feedback-dialog[open]:not(:modal)`. Both modes carry the same semantic class
         so a host styles one surface. --}}
    <dialog
        x-ref="dialog"
        @if ($mode === 'inline')
            open
        @else
            {{-- Preserve the native modal (top-layer) state across Livewire morphs: the
                 form inside re-renders on submit, but the dialog element's own open state
                 is not morphed away, so the success stays visible. Without this the server
                 (which renders the dialog closed) would drop the JS-opened state. --}}
            wire:ignore.self
        @endif
        class="visual-feedback-dialog"
        aria-label="{{ $widgetTexts['heading'] }}"
        @if ($notice !== null) aria-describedby="visual-feedback-notice" @endif
    >
        @if ($mode === 'modal')
            <button
                type="button"
                class="visual-feedback-close"
                aria-label="{{ __('visual-feedback::messages.widget.close') }}"
                x-on:click="$refs.dialog.close()"
            >&times;</button>
        @endif

        {{-- Status region: always present, initially empty, so a screen reader announces
             the success without a focus jump. --}}
        <div role="status" aria-live="polite"
            {{-- Focus management: after a successful submit the form is gone, so move focus
                 to the "report another" button instead of letting it fall to <body>. --}}
            x-effect="vfFocusReportAnother()">
            @if ($submitted)
                <p class="visual-feedback-success"><span class="visual-feedback-success-glyph" aria-hidden="true">✓</span>{{ $widgetTexts['success'] }}</p>
                {{-- Resetting removes this very button, so the round-trip hands focus on to
                     the message field of the fresh form instead of leaving it on <body>. --}}
                <button type="button" class="visual-feedback-report-another" x-ref="reportAnother"
                    x-on:click="vfResetAndFocus()">
                    {{ __('visual-feedback::messages.widget.report_another') }}
                </button>
                {{-- The same second way out as the WireKit tree. This surface is a <dialog>, so
                     `vfDone()` closes it through the package's own path rather than the kit's
                     event; see the widget source for why the mode is read from the server state
                     and not from the DOM. --}}
                <button type="button" class="visual-feedback-done" x-on:click="vfDone()">
                    {{ __('visual-feedback::messages.widget.done') }}
                </button>
            @endif
        </div>

        @unless ($submitted)
            {{-- Re-measure metadata in the capture phase, before Livewire's own submit
                 handler fires, so the report carries the state at submit — not at open. --}}
            <form wire:submit="submit" novalidate x-on:submit.capture="$wire.$set('metadata', vfMeta(), false)" @if ($mode === 'modal' && ! $formRendered) aria-busy="true" @endif>
                {{-- The modal's opening focus is anchored here, not left to the UA. Left alone, the
                     browser picks the first focusable descendant — today the close button, which
                     tells a screen-reader user nothing about what just opened. vfOpen() focuses the
                     heading once the dialog is shown, so the dialog is announced by name first. In
                     inline mode nothing opens, and the widget never takes the focus on load.
                     tabindex="-1" makes the heading focusable without adding a tab stop. --}}
                <h2 id="visual-feedback-heading" class="visual-feedback-heading" tabindex="-1" x-ref="heading">
                    {{ $widgetTexts['heading'] }}
                </h2>

                {{-- The host's own sentence, as text, which the dialog names as its description. --}}
                @if ($notice !== null)
                    <p id="visual-feedback-notice" class="visual-feedback-notice">{{ $notice }}</p>
                @endif

                {{-- A modal's fields arrive with the round trip that opens it. The first response of a page
                     carries the form element, the heading the opening focus lands on and the notice the
                     dialog names as its description, and everything below them only once the widget was
                     opened (see ReportWidget::$formRendered). An inline form is shown at once. --}}
                @if ($mode === 'inline' || $formRendered)

                {{-- Honeypot: off-screen, hidden from assistive tech, never tab-reachable.
                     Bots fill it; a non-empty value is silently rejected by the pipeline. --}}
                <div class="visual-feedback-honeypot" aria-hidden="true"
                    {{-- Both mechanisms, deliberately, and neither is redundant.
                         The inline style is what hides this on an installation that never
                         included the stylesheet. The class is what hides it when a content
                         security policy allows the stylesheet (nonce or hash) but forbids
                         style attributes -- `style-src-attr 'none'` is ordinary hardening,
                         and under it an attribute-only concealment is dropped.
                         What is at stake is not cosmetic: an exposed honeypot is filled in
                         by real reporters, and a honeypot hit shows the success screen on
                         purpose. Both sides then believe a report was delivered that
                         nobody will ever see. --}}
                    style="position:absolute;width:1px;height:1px;overflow:hidden;left:-9999px;">
                    <label>
                        {{ __('visual-feedback::messages.widget.honeypot_label') }}
                        <input type="text" wire:model="feedbackReference" tabindex="-1" autocomplete="off">
                    </label>
                </div>

                {{-- Challenge region: whatever `abuse.challenge_view` names, or nothing at all.
                     wire:ignore is load-bearing, not defensive — a challenge widget is third-party
                     DOM with its own JavaScript, and Livewire's morphing would tear it out from
                     under itself on the next update. That is the failure everyone wiring one of
                     these by hand hits first. The region is the widget's (spacing, position in the form);
                     the markup inside is the host's.

                     `overflow-x:auto` is not cosmetic. Measured in a real browser at a 320px
                     viewport: the form gives this region 238px, and a Turnstile widget is 300px
                     wide by specification. Without it the widget overflows by 64px, the page does
                     not scroll, and the right-hand part of a challenge a reporter has to solve is
                     unreachable. The style is inline rather than in the package stylesheet
                     because the WireKit tree does not load that sheet.

                     `x-init` hands the region to the widget, which marks it while it takes no
                     height, as with an invisible provider, so it costs the form no step. The
                     region starts this itself because the WireKit tree renders it in a teleported
                     modal, outside the widget's root element. --}}
                @if ($challengeView)
                    <div class="visual-feedback-challenge" style="overflow-x:auto" wire:ignore x-init="vfWatchChallenge($el)">
                        @includeIf($challengeView)
                    </div>
                @endif

                {{-- Guest identity fields — only for unauthenticated reporters; an authed
                     user's reporter is resolved from the guard, so these are ignored. --}}
                @if ($showGuestFields)
                    @if ($showName)
                        <label for="visual-feedback-name">
                            {{ $fieldLabels['name'] }}@if (in_array('name', $requiredFields, true))<span class="visual-feedback-required-mark" aria-hidden="true">*</span>@endif
                        </label>
                        <input id="visual-feedback-name" @if ($vfInvalidField === 'name') aria-invalid="true" aria-describedby="visual-feedback-error" @endif type="text" wire:model="guestName" autocomplete="name" @required(in_array('name', $requiredFields, true))>
                    @endif

                    @if ($showEmail)
                        <label for="visual-feedback-email">
                            {{ $fieldLabels['email'] }}@if (in_array('email', $requiredFields, true))<span class="visual-feedback-required-mark" aria-hidden="true">*</span>@endif
                        </label>
                        {{-- A text field, not type="email": Chrome and Edge rewrite a domain such as bücher.de to xn--bcher-kva.de
                             as they send that one, and the address is to arrive as it was typed. --}}
                        <input id="visual-feedback-email" @if ($vfInvalidField === 'email') aria-invalid="true" aria-describedby="visual-feedback-error" @endif type="text" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false" wire:model="guestEmail" autocomplete="email" @required(in_array('email', $requiredFields, true))>
                    @endif

                    @if ($showPhone)
                        <label for="visual-feedback-phone">
                            {{ $fieldLabels['phone'] }}@if (in_array('phone', $requiredFields, true))<span class="visual-feedback-required-mark" aria-hidden="true">*</span>@endif
                        </label>
                        <input id="visual-feedback-phone" @if ($vfInvalidField === 'phone') aria-invalid="true" aria-describedby="visual-feedback-error" @endif type="tel" wire:model="guestPhone" autocomplete="tel" @required(in_array('phone', $requiredFields, true))>
                    @endif
                @endif

                <label for="visual-feedback-category">
                    {{ $widgetTexts['category'] }}<span class="visual-feedback-required-mark" aria-hidden="true">*</span>
                </label>
                <select id="visual-feedback-category" required @if ($vfInvalidField === 'category') aria-invalid="true" aria-describedby="visual-feedback-error" @endif wire:model="category">
                    @foreach ($categoryOptions as $key => $label)
                        <option value="{{ $key }}" wire:key="vf-cat-{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>

                @if ($showSubject)
                    <label for="visual-feedback-subject">
                        {{ $fieldLabels['subject'] }}@if (in_array('subject', $requiredFields, true))<span class="visual-feedback-required-mark" aria-hidden="true">*</span>@endif
                    </label>
                    <input id="visual-feedback-subject" @if ($vfInvalidField === 'subject') aria-invalid="true" aria-describedby="visual-feedback-error" @endif type="text" wire:model="subject" @required(in_array('subject', $requiredFields, true))>
                @endif

                {{-- The counter's locale comes from the app (never a hardcoded literal
                     such as 'de-de'), so the thousands separator matches the
                     reporter's language. --}}
                {{-- A scalar object literal, spelled out rather than handed over as one
                     Blade-encoded array: `@js()` on a scalar renders a plain literal, but on an
                     array it renders `JSON.parse('…')` — and `JSON` is an identifier Alpine's
                     CSP evaluator cannot resolve. --}}
                <div x-data="visualFeedbackCounter({ max: {{ (int) $messageMax }}, locale: {{ json_encode($appLocale, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }} })">
                    <label for="visual-feedback-message">
                        {{ __('visual-feedback::messages.widget.message_label') }}<span class="visual-feedback-required-mark" aria-hidden="true">*</span>
                    </label>
                    {{-- `required` states what the server already enforces (SubmitReport's rules),
                         so the reporter learns it from the control rather than from the
                         rejection. Safe here and nowhere near a native validation bubble in the
                         browser's own language — the form carries `novalidate`, so every rejection
                         still comes back through this package's own seven locales. --}}
                    <textarea id="visual-feedback-message" @if ($vfInvalidField === 'message') aria-invalid="true" aria-describedby="visual-feedback-error" @endif wire:model="message" required
                        x-on:input="measure($event.target.value)"
                        placeholder="{{ __('visual-feedback::messages.widget.message_placeholder') }}"></textarea>
                    {{-- Live character counter: code points (spread, not UTF-16 units) to
                         match the server's mb_strlen validation, so client and server judge
                         the exact same length; Intl.NumberFormat(appLocale) for the display.

                         Not one element that is both the visible counter and an `aria-live`
                         region rewritten on every keystroke — the established anti-pattern for
                         a character counter, and the reason GOV.UK's own component debounces
                         its status region instead. Two elements: the
                         visible tally updates live for the eye and is out of the accessibility
                         tree, and a separate off-screen region takes the value only once typing
                         has paused. The region is never toggled on and off — an `aria-live`
                         element that appears in the same tick as its text can have that first
                         change swallowed, which is why the throttle is on the content. --}}
                    <span class="visual-feedback-counter" aria-hidden="true" x-text="tally()">0 / {{ \Pushery\VisualFeedback\Support\WidgetTexts::count((int) $messageMax) }}</span>
                    {{-- The inline style is the same concealment as the stylesheet rule, for a host
                         that has not included the stylesheet: without it this region renders as a
                         second visible counter. The WireKit tree does the same. --}}
                    <span class="visual-feedback-sr-only" aria-live="polite" x-text="announced"
                        style="position:absolute;width:1px;height:1px;margin:-1px;padding:0;border:0;overflow:hidden;white-space:nowrap;clip-path:inset(50%);"></span>
                </div>

                @if ($screenshotEnabled)
                    {{-- Screenshot capture. The tree-agnostic JS module (capture.js) drives
                         the state machine; this tree renders it. $wire.upload is the swappable
                         uploader seam. The reporter sees the PNG (preview) and can discard or
                         retake before submit — a GDPR-transparency requirement. All status text
                         comes from lang, never the JS bundle. --}}
                    {{-- Every capture step swaps the visible control, and the one being swapped
                         out is the one the keyboard user just pressed. Each terminal state names
                         its successor via x-ref, so focus lands there instead of on <body>; the
                         transient states (capturing, uploading) name nothing and are
                         skipped, and the next terminal state picks focus back up. --}}
                    {{-- No arguments: `@js()` renders an array as `JSON.parse('…')`, and `JSON` is
                         an identifier the CSP evaluator cannot resolve, although the Blade source
                         only shows `@js(…)`. The settings ride on the element instead, as data
                         the evaluator never reads,
                         and the component's init() takes them from its own element: the first
                         element on the page with a config attribute could be one the page's
                         users wrote. The uploader seam and the stage callback live in init() as
                         well, where they can be read and tested. --}}
                    <div class="visual-feedback-screenshot"
                        x-data="visualFeedbackCapture()"
                        data-visual-feedback-capture="{{ json_encode($screenshotCaptureConfig, JSON_THROW_ON_ERROR) }}">
                        <button type="button" class="visual-feedback-capture"
                            x-ref="idle"
                            x-show="status === 'idle'"
                            x-on:click="capture()">
                            {{ __('visual-feedback::messages.widget.capture_screenshot') }}
                        </button>

                        {{-- Native capture asks the browser to share the screen — say so before the
                             dialog, and only when native can actually run (never on iOS/dom-only). --}}
                        <p class="visual-feedback-native-hint" x-cloak
                            x-show="status === 'idle' && nativeAvailable()">
                            {{ __('visual-feedback::messages.widget.screenshot_native_hint') }}
                        </p>

                        {{-- Progress + terminal status → aria-live ($wire.upload fires no
                             livewire-upload-* events, so this Alpine state is the only source). --}}
                        <p class="visual-feedback-capture-status" aria-live="polite">
                            <span x-show="status === 'capturing'">{{ __('visual-feedback::messages.widget.screenshot_capturing') }}</span>
                            <span x-show="status === 'uploading'">{{ __('visual-feedback::messages.widget.screenshot_uploading') }}</span>
                            <span x-show="editorFailed">{{ __('visual-feedback::messages.widget.editor_failed') }}</span>
                            {{-- The `attached` claim is the one piece of this status line that a server-side
                            rejection can falsify: `WithFileUploads::_finishUpload()` dispatches
                            `upload:finished` before it calls the `updated` hook, so the Alpine
                            promise resolves and sets `status = 'attached'` even when the perimeter
                            refused the file. Without this guard the aria-live region says
                            "screenshot attached" while the role="alert" region beside it says the
                            file is too large. The retake button below is deliberately not wrapped:
                            it is the recovery path, and its label is an offer rather than a claim. --}}
                            @unless ($errors->has('screenshot'))
                                <span class="visual-feedback-success" x-show="status === 'attached'"><span class="visual-feedback-success-glyph" aria-hidden="true">✓</span>{{ __('visual-feedback::messages.widget.screenshot_attached') }}</span>
                            @endunless
                        </p>

                        {{-- Preview before submit: discard (never uploaded), retake, or attach. --}}
                        <div class="visual-feedback-captured-pending" x-show="status === 'captured'">
                            {{-- `x-if`, not the `x-show` on the container, and the difference is a request per page
                                 view. `x-show` sets `display:none` and leaves the element in the DOM, so before the
                                 first capture every page carrying the widget would hold an image element whose `src` is
                                 empty. An empty `src` resolves against the page URL: the browser fetches the HTML document
                                 as an image and throws it away, `naturalWidth` stays 0, and every browser checker
                                 reads it as broken, on every page that carries the widget.

                                 The condition is `previewUrl` rather than the status, because that is the thing
                                 being asserted: the image exists exactly when it has a source.

                                 And only the image moves. Wrapping the whole block would take `x-ref="captured"`
                                 with it -- and the capture component focuses `$refs[status]` on every status change,
                                 so the successor control is reachable after the reporter presses the one being
                                 swapped out. `vfFocusIfLost` returns silently on a missing element, so that loss
                                 would be invisible: no error, just focus dropping to <body> for anyone on a keyboard.

                                 No `loading="lazy"` either. It cannot work here -- a lazy image inside a
                                 `display:none` parent is never requested at all -- and an element that only exists
                                 once it is needed has nothing left to defer.

                                 The parent really does go `display:none` while this element is still rendered:
                                 `x-if` switches on `previewUrl`, the container switches on `status`, and `attach()`
                                 sets `status = 'attached'` without ever nulling `previewUrl` -- only `discard()`
                                 reaches `reset()`. So after attaching, the image sits inside a hidden container,
                                 where a lazy one would never be requested and would read as broken to anything that
                                 checks `naturalWidth`. --}}
                            <template x-if="previewUrl">
                                <img class="visual-feedback-preview" :src="previewUrl"
                                    alt="{{ __('visual-feedback::messages.widget.screenshot_preview') }}" decoding="async">
                            </template>
                            <div class="visual-feedback-preview-actions">
                                <button type="button" id="visual-feedback-screenshot" x-ref="captured" x-on:click="attach()">{{ __('visual-feedback::messages.widget.screenshot_attach') }}</button>
                                @if ($screenshotCaptureConfig['editor'])
                                    <button type="button" class="visual-feedback-edit" x-ref="edit" x-on:click="openEditor()">{{ __('visual-feedback::messages.widget.editor_open') }}</button>
                                @endif
                                <button type="button" x-on:click="discard()">{{ __('visual-feedback::messages.widget.screenshot_discard') }}</button>
                                <button type="button" x-on:click="retake()">{{ __('visual-feedback::messages.widget.screenshot_retake') }}</button>
                            </div>
                        </div>

                        @if ($screenshotCaptureConfig['editor'])
                            {{-- The screenshot editor. The capture component opens it with showModal() and the editor's
                             bundle builds its controls into the body. `wire:ignore` keeps a Livewire
                             morph from taking `open` or the controls away while it is open. The texts
                             come from the language files and travel as data, so the bundle carries
                             no word of its own. --}}
                            <dialog class="visual-feedback-editor" id="visual-feedback-editor" x-ref="editor" wire:ignore
                                aria-labelledby="visual-feedback-editor-title"
                                data-visual-feedback-editor="{{ json_encode(\Pushery\VisualFeedback\Support\EditorTexts::current(), JSON_THROW_ON_ERROR) }}">
                                <h2 class="visual-feedback-editor-title" id="visual-feedback-editor-title">{{ __('visual-feedback::messages.widget.editor_title') }}</h2>
                                <div class="visual-feedback-editor-body" data-visual-feedback-editor-body></div>
                            </dialog>
                        @endif

                        <button type="button" class="visual-feedback-retake" x-ref="attached"
                            x-show="status === 'attached'" x-on:click="retake()">
                            {{ __('visual-feedback::messages.widget.screenshot_retake') }}
                        </button>

                        {{-- A capture failure is visible with retry, not a silent console.warn.

                             Both alert classes are unconditional here, unlike the server-rendered
                             regions below: this one's text is always in the markup and `x-show`
                             decides whether it is seen. `x-show` writes `display:none` inline,
                             which outranks the stylesheet, so the box cannot leak out while the
                             capture is idle. --}}
                        <div class="visual-feedback-alert visual-feedback-alert--shown"
                            x-show="status === 'failed'" role="alert" aria-live="assertive">
                            {{ __('visual-feedback::messages.widget.screenshot_failed') }}
                            <button type="button" x-ref="failed" x-on:click="retake()">{{ __('visual-feedback::messages.widget.screenshot_retake') }}</button>
                        </div>

                        {{-- Perimeter error surfaced from the screenshot upload validation. --}}
                        <div @class(['visual-feedback-alert', 'visual-feedback-alert--shown' => $errors->has('screenshot')])
                            role="alert" aria-live="assertive">
                            @error('screenshot') {{ $message }} @enderror
                        </div>
                    </div>
                @endif

                @if ($takesAttachments)
                {{-- Attachments. The file input is visible and focusable — the native
                     keyboard path (Enter/Space opens the picker) — not a hidden-input-over-
                     zone that only works for touch. `accept` is derived from the
                     server allowlist, so it can never drift from what validation permits. --}}
                <div class="visual-feedback-attachments">
                    <label for="visual-feedback-files">
                        {{ __('visual-feedback::messages.widget.attachments_label') }}
                    </label>
                    <input
                        id="visual-feedback-files" @if ($vfInvalidField === 'files') aria-invalid="true" aria-describedby="visual-feedback-error visual-feedback-files-limit" @else aria-describedby="visual-feedback-files-limit" @endif
                        class="visual-feedback-file-input"
                        type="file"
                        accept="{{ $acceptAttribute }}"
                        {{-- With uploads staged on S3, Livewire refuses `multiple`, so each pick is one
                             file that joins the list below; everywhere else one pick takes several. --}}
                        @if ($uploadsOneAtATime) wire:model="attachmentUpload" @else multiple wire:model="attachments" @endif
                    >

                    {{-- The caps in words, before the reporter picks. They were server-side only:
                         pick five files where four are allowed and the rejection was the first you
                         heard of it. `aria-describedby` rather than loose text, so a
                         screen reader reads the limit as part of the field. After a files error
                         the input names the error and this hint in one attribute: a second
                         `aria-describedby` is dropped by the parser, and the hint went with it. --}}
                    <p id="visual-feedback-files-limit" class="visual-feedback-hint">{{ $attachmentLimit }}</p>

                    {{-- Real-time perimeter errors (invalid type / too large / too many).

                         Both keys are tested, because both are rendered: a per-file failure
                         lands under `attachments.0`, never under `attachments`, and a box keyed
                         on the bare name alone would stay unpainted for exactly the rejection a
                         reporter is most likely to hit. --}}
                    <div @class([
                        'visual-feedback-alert',
                        'visual-feedback-alert--shown' => $errors->has('attachments') || $errors->has('attachments.*'),
                    ]) role="alert" aria-live="assertive">
                        @error('attachments') {{ $message }} @enderror
                        @error('attachments.*') {{ $message }} @enderror
                    </div>

                    @if (count($attachments) > 0)
                        <ul role="list" class="visual-feedback-file-list" aria-live="polite">
                            @foreach ($attachments as $index => $file)
                                {{-- The store loop skips an entry that is not an upload; so does
                                     this one. Without the skip a single malformed entry takes the
                                     whole widget render down with a call on null — the reporter
                                     sees an error page instead of the form, for a file they could
                                     have removed. --}}
                                @continue (! $file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
                                {{-- The key is the file's own temporary name, never the loop index.
                                     Removing an entry re-indexes the rest, so an index key made the
                                     morph keep the focused button alive while its meaning silently
                                     moved to the next file — press Enter twice and two different
                                     files are gone, with nothing announced in between. --}}
                                <li class="visual-feedback-file" wire:key="vf-file-{{ $file->getFilename() }}">
                                    <span class="visual-feedback-file-name">{{ $file->getClientOriginalName() }}</span>
                                    <button
                                        type="button"
                                        class="visual-feedback-remove"
                                        {{-- Removing the row removes this button; hand focus to the
                                             one that slid into its place, or to the file input when
                                             the list is now empty.

                                             The container is captured before the round trip, and
                                             that is the whole point: removing this row detaches
                                             this very button, so `$el.closest(…)` afterwards is
                                             null and the handler dies on a TypeError before it ever
                                             reaches vfFocusIfLost — focus then drops to <body> with
                                             nothing said. Held in a local, the container survives
                                             the morph because the list element itself is keyed and
                                             kept. --}}
                                        x-on:click="vfRemoveAttachment({{ $index }})"
                                        wire:loading.attr="disabled"
                                        wire:target="removeAttachment"
                                        aria-label="{{ __('visual-feedback::messages.widget.remove_file', ['name' => $file->getClientOriginalName()]) }}"
                                    >&times;</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                @endif

                {{-- Error region: always present, initially empty (assertive so failures
                     interrupt). On failure focus goes to the field the failure belongs to, and
                     the effect keys on the failure counter rather than on the boolean: `failed`
                     goes false→true within one round-trip, so a second failure in a row would
                     look unchanged to Alpine and move nothing. --}}
                {{-- The failed field names its own control, so focus lands where the problem is.
                     Not a two-way choice — privacy, or the message box for everything else —
                     which would point a reporter with a typo in their email at the message they
                     wrote correctly. An unknown field falls back to the message box rather than
                     dropping focus on <body>. --}}
                <div @class([
                    'visual-feedback-error',
                    'visual-feedback-alert',
                    'visual-feedback-alert--shown' => $failed,
                ]) id="visual-feedback-error" role="alert" aria-live="assertive"
                    x-effect="$wire.failureCount && vfFocusFailedField()">
                    @if ($failed){{ $failedMessage ?? __('visual-feedback::messages.widget.error') }}@endif
                </div>

                {{-- The privacy acknowledgment, where this reporter is asked for it. `required` can be
                     stated unconditionally inside this branch because the branch is the condition
                     the server checks: `$privacyAsked` is PrivacyNotice::askedOf(), and submit()
                     rejects on exactly that. The two cannot drift. Like the message field it is safe
                     next to `novalidate` — no native bubble, no browser-language text. --}}
                @if ($privacyAsked)
                    @if ($privacyNoticeContent !== null)
                        {{-- The notice itself, where the source hands it over: readable here before the box is
                             ticked, without leaving the form. A disclosure rather than a second dialog inside the
                             dialog, so no focus trap stacks on the widget's own; wire:ignore.self keeps it open
                             across a render. The host's own markup, never what a reporter typed. --}}
                        <details class="visual-feedback-privacy-notice" open wire:ignore.self>
                            <summary>{{ __('visual-feedback::messages.widget.privacy_read') }}</summary>
                            <div class="visual-feedback-privacy-notice-text">{!! $privacyNoticeContent !!}</div>
                        </details>
                    @endif
                    <label class="visual-feedback-privacy" for="visual-feedback-privacy">
                        <input id="visual-feedback-privacy" @if ($vfInvalidField === 'privacy') aria-invalid="true" aria-describedby="visual-feedback-error" @endif type="checkbox" wire:model="privacyAcknowledged" required>
                        {{-- The link is what makes the acknowledgment informed, so it stays the
                             anchor whatever the wording says. `$privacyNoticeWording` is the
                             published sentence when a source supplies one; it is plain text that
                             legal-consent never sanitizes, so it is escaped here like any other
                             untrusted string.

                             Because the anchor is interactive content, a pointer landing on it
                             navigates and runs no label activation behavior at all — so the
                             tickable target is the column the stylesheet keeps to its left, not
                             the sentence. That is what `.visual-feedback-privacy` sizes. --}}
                        @if ($privacyNoticeUrl !== null)
                            <a href="{{ $privacyNoticeUrl }}" target="_blank" rel="noopener noreferrer">
                                {{ $privacyNoticeWording ?? __('visual-feedback::messages.widget.privacy_acknowledge') }}
                            </a>
                        @else
                            <span>{{ $privacyNoticeWording ?? __('visual-feedback::messages.widget.privacy_acknowledge') }}</span>
                        @endif
                        <span class="visual-feedback-required-mark" aria-hidden="true">*</span>
                    </label>
                @endif

                {{-- The same legend as the WireKit tree, in the same place: the two trees are
                     one form to a reporter, and an explanation that exists in only one of them
                     is worse than none. See the WireKit tree for why it is not aria-hidden. --}}
                <p class="visual-feedback-required-legend">
                    <span class="visual-feedback-required-mark" aria-hidden="true">*</span>
                    {{ __('visual-feedback::messages.widget.required_legend') }}
                </p>

                <button type="submit" class="visual-feedback-submit">{{ $widgetTexts['submit'] }}</button>
                @else
                    <p class="visual-feedback-loading">{{ __('visual-feedback::messages.widget.loading') }}</p>
                @endif
            </form>
        @endunless
    </dialog>
</div>
