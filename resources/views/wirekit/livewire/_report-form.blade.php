{{--
    WireKit report form body — shared by the modal and inline surfaces of the WireKit
    report-widget view. Same fields, wire:model bindings, honeypot, aria-live regions,
    metadata capture and code-point counter as the plain tree, rendered with WireKit
    token-styled components (<x-wirekit::input/select/textarea/checkbox/button>) instead
    of raw controls. Lives under wirekit/ only — the plain tree keeps its own markup inline.
--}}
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
{{-- Note. The marking below is written as bound attributes (`:aria-invalid="… ? … : null"`),
     not as the `@if` the plain tree uses. A Blade directive inside a component tag's
     attribute list breaks the component parser, and it breaks it without an error: the tag still
     renders, and the props after the directive are dropped: the message field, for one,
     loses its label while the attribute itself appears correctly, so counting the markings
     does not show it. A bound attribute whose expression is null is omitted, which is the
     behavior this needs anyway. --}}
{{-- Status region: success + "report another", with focus moved to the button on success. --}}
<div role="status" aria-live="polite"
    x-effect="vfFocusReportAnother()">
    @if ($submitted)
        {{-- The kit draws this, not the package: `intent="success"` brings the tint, border,
             radius, icon and dark mode from the same tokens every other alert in a WireKit
             application uses. The glyph is the component's own icon, so there is one success
             mark in the tree rather than two that drift.
             Important. `role="presentation"` is deliberate and it is the whole reason this is not a
             one-word change. The kit sets its own role -- `alert` for danger, `status`
             otherwise -- through `merge()`, which keeps a caller-supplied role and drops its
             own. Without that word this line would be a `status` region nested inside the
             `status` region around it, and a screen reader can announce a nested live region
             twice. The announcement stays on the outer element for the reason the region
             exists at all: a live region must be in the DOM before its content changes, and
             this alert only exists once `$submitted` is true. Same at all six sites, and the
             suite holds it: one live role per region. --}}
        <x-wirekit::alert intent="success" role="presentation" class="visual-feedback-success">{{ $widgetTexts['success'] }}</x-wirekit::alert>
        {{-- Two ways out of the success screen, and the order is the decision.

             "Send another" comes first because focus is moved to it: a reporter who just sent
             something and wants to send another thing is the one who needs a target, and the
             one who is finished reaches for the mouse or presses Escape. Tab finds "Done"
             immediately after, so neither is buried.

             The x in the modal header is a window gesture; this is a step of the flow, and
             inline there is no header at all -- that surface had no way to end the flow before
             this button existed.

             One filled button per state of the form, the main action: here "Report another",
             in the form the submit button. Every other action is `soft`, a further step in
             `primary` and a way back or out in `neutral`, so a state never shows two filled
             buttons side by side. --}}
        <x-wirekit::button class="visual-feedback-report-another" x-ref="reportAnother"
            x-on:click="vfResetAndFocus()">
            {{ __('visual-feedback::messages.widget.report_another') }}
        </x-wirekit::button>
        <x-wirekit::button class="visual-feedback-done" intent="neutral" x-on:click="vfDoneWireKit()">
            {{ __('visual-feedback::messages.widget.done') }}
        </x-wirekit::button>
    @endif
</div>

@unless ($submitted)
    {{-- `novalidate` is the plain tree's twin, and it is what makes every rejection in this
         form the package's own. Two things would otherwise be answered by the browser, in the
         browser's language rather than in the reporter's:

           - the guest email field is a native type="email" (WireKit emits `type` in both of
             input.blade.php's render branches), so a mistyped address is caught natively;
           - the message field and the privacy checkbox carry `required`, so an empty one is
             too.

         Either way there is no submit event, so no `wire:submit` and no
         `x-on:submit.capture` — the reporter never reaches the package's own seven-locale
         line, and `failedField` never points focus at the control.

         Both trees carry `required` on these two controls, so an empty field is part of this
         too, not only a mistyped address. --}}
    {{-- A region of the kit's unsaved tracker that asks before the page is left with a typed report. Only a send that
         comes back without a validation error counts as saved: the screenshot and the attachments send requests of
         their own while the report is written, and those must not count the typed fields as saved. --}}
    <form wire:submit="submit" novalidate x-on:submit.capture="$wire.$set('metadata', vfMeta(), false)" x-wk-unsaved.until-saved.confirm>
        {{-- In modal mode the heading lives in <x-wirekit::modal.header>, which owns the id the
             dialog's aria-labelledby points at; rendering it twice would announce it twice. The
             inline (card) surface has no header component, so it keeps its own heading. --}}
        @unless ($headingInHeader ?? false)
            {{-- The kit's heading, because a bare <h2> here took whatever the host left it: in a
                 Tailwind host, card text in size and weight. The modal header styles its own. --}}
            <x-wirekit::heading level="2" id="visual-feedback-heading" tabindex="-1">{{ $widgetTexts['heading'] }}</x-wirekit::heading>
        @endunless

        {{-- The host's own sentence, as text, which the modal names as its description. --}}
        @if ($notice !== null)
            <x-wirekit::text id="visual-feedback-notice" class="visual-feedback-notice">{{ $notice }}</x-wirekit::text>
        @endif

        {{-- Honeypot: off-screen, hidden from at, never tab-reachable. --}}
        <div class="visual-feedback-honeypot" aria-hidden="true"
            {{-- Correction. This said the class carries no rule in this tree because it publishes no
                 stylesheet of its own. Both halves are wrong: `visual-feedback::style` has a
                 WireKit block and `.visual-feedback-honeypot` is the first rule in it.

                 The attribute is still not redundant, and here that is load-bearing rather than
                 belt-and-braces: a visible honeypot is filled in by real reporters, and a
                 honeypot hit is answered with the success screen on purpose — so their report is
                 thanked for and discarded. Two independent concealments, because either one can
                 be dropped by a policy the other survives. See the CSP section of the
                 integration contract. --}}
            style="position:absolute;width:1px;height:1px;overflow:hidden;left:-9999px;">
            <label>
                {{ __('visual-feedback::messages.widget.honeypot_label') }}
                {{-- raw field: a trap for bots in a box no person sees, so it takes none of the kit's label, hint or error --}}
                <input type="text" wire:model="feedbackReference" tabindex="-1" autocomplete="off">
            </label>
        </div>

        {{-- Challenge region — see the plain tree for why wire:ignore, overflow-x and x-init are
             load-bearing. Same contract, same class name, same inline style, so a host's challenge
             view behaves identically in either tree. --}}
        @if ($challengeView)
            <div class="visual-feedback-challenge" style="overflow-x:auto" wire:ignore x-init="vfWatchChallenge($el)">
                @includeIf($challengeView)
            </div>
        @endif

        {{-- Every control the error handler below can jump to carries the id that handler
             names. WireKit derives an id from `id ?? name` and, with neither given, hands out
             a counted `input-1`/`input-2` instead — so leaving these off did not produce a
             different id, it produced a target that does not exist, and `?.focus()` swallowed
             the miss without a sound. Passing `id` also settles the rendered `name`
             (`$name = $attributes->get('name', $id)`), which is why these controls announce
             themselves as `visual-feedback-*` rather than as a counter. --}}
        @if ($showGuestFields)
            @if ($showName)
                <x-wirekit::input
                    id="visual-feedback-name" :error="$vfInvalidField === 'name' ? ($failedMessage ?? __('visual-feedback::messages.widget.error')) : null"
                    :label="$fieldLabels['name']" :help="$fieldHelp['name']"
                    :required="in_array('name', $requiredFields, true)"
                    wire:model="guestName" autocomplete="name" />
            @endif
            @if ($showEmail)
                <x-wirekit::input
                    id="visual-feedback-email" :error="$vfInvalidField === 'email' ? ($failedMessage ?? __('visual-feedback::messages.widget.error')) : null"
                    type="email"
                    :label="$fieldLabels['email']" :help="$fieldHelp['email']"
                    :required="in_array('email', $requiredFields, true)"
                    wire:model="guestEmail" autocomplete="email" />
            @endif
            @if ($showPhone)
                <x-wirekit::input
                    id="visual-feedback-phone" :error="$vfInvalidField === 'phone' ? ($failedMessage ?? __('visual-feedback::messages.widget.error')) : null"
                    type="tel"
                    :label="$fieldLabels['phone']" :help="$fieldHelp['phone']"
                    :required="in_array('phone', $requiredFields, true)"
                    wire:model="guestPhone" autocomplete="tel" />
            @endif
        @endif

        {{-- Same id as the plain tree's select, so a host (or a test) addresses one control
             by one name regardless of which view tree is published. --}}
        <x-wirekit::select
            id="visual-feedback-category" :error="$vfInvalidField === 'category' ? ($failedMessage ?? __('visual-feedback::messages.widget.error')) : null"
            :label="$widgetTexts['category']" :help="$fieldHelp['category']"
            {{-- Required because the server says so, not because the form looks better with a
                 star: `SubmitReport` validates `category` as `required` unconditionally, so a
                 reporter who leaves it alone is rejected either way. It is not in
                 `$requiredFields` -- that list is the four fields an operator can switch
                 between optional and required, and this one is never optional. --}}
            required
            wire:model="category" :options="$categoryOptions" />

        @if ($showSubject)
            <x-wirekit::input
                id="visual-feedback-subject" :error="$vfInvalidField === 'subject' ? ($failedMessage ?? __('visual-feedback::messages.widget.error')) : null"
                :label="$fieldLabels['subject']" :help="$fieldHelp['subject']"
                :required="in_array('subject', $requiredFields, true)"
                wire:model="subject" />
        @endif

        {{-- Code-point counter, app-locale formatted (matches the plain tree + server).

             The two values are kept apart on purpose. `count` moves with the keystroke because
             the visible tally has to; `announced` lags it by 700 ms because the live region must
             not. One element carrying both is the established character-counter anti-pattern —
             it announces on every key — and it is what this tree used to render while the plain
             tree had already been fixed. The throttle is on the content, never on the
             `aria-live` attribute: a region that appears in the same tick as its first text can
             have that first announcement swallowed. --}}
        {{-- A scalar object literal rather than one Blade-encoded array: `@js()` on a scalar
             renders a plain literal, but on an array it renders `JSON.parse('…')`, and `JSON` is
             an identifier Alpine's CSP evaluator cannot resolve. --}}
        <div x-data="visualFeedbackCounter({ max: {{ (int) $messageMax }}, locale: {{ \Pushery\WireKit\Support\AlpinePayload::from($appLocale) }} })">
            <x-wirekit::textarea
                id="visual-feedback-message" :error="$vfInvalidField === 'message' ? ($failedMessage ?? __('visual-feedback::messages.widget.error')) : null"
                :label="__('visual-feedback::messages.widget.message_label')" :help="$fieldHelp['message']"
                wire:model="message"
                required
                x-on:input="measure($event.target.value)"
                :placeholder="__('visual-feedback::messages.widget.message_placeholder')" />
            <span class="visual-feedback-counter" aria-hidden="true" x-text="tally()">0 / {{ \Pushery\VisualFeedback\Support\WidgetTexts::count((int) $messageMax) }}</span>
            {{-- Off-screen live region, concealed twice and deliberately.

                 Correction. This said "this tree publishes no stylesheet of its own", and that has not
                 been true for some time: `visual-feedback::style` carries a WireKit block, and
                 `.visual-feedback-sr-only` has a rule in it. The sentence mattered, because it
                 is the reason nobody added the missing rules to that block for so long — a
                 reader who believes there is no stylesheet does not look for one.

                 The inline style stays regardless, and the real reason is the inverse of the old
                 one: the rule is the primary concealment, and the attribute is what survives a
                 host that has not included the stylesheet at all. Without both, this region
                 renders as a second visible counter. --}}
            <span class="visual-feedback-sr-only" aria-live="polite" x-text="announced"
                style="position:absolute;width:1px;height:1px;margin:-1px;padding:0;border:0;overflow:hidden;white-space:nowrap;clip-path:inset(50%);"></span>
        </div>

        @if ($screenshotEnabled)
            {{-- Screenshot capture — the same tree-agnostic JS module (capture.js), capture
                 cascade and swappable uploader seam as the plain tree, rendered with WireKit
                 token-styled buttons. All status text comes from lang, never the JS bundle.
                 Each terminal state names its successor control via x-ref, so the keyboard
                 user is carried along instead of being dropped on <body> when the button they
                 just pressed is swapped out (see the plain tree for the detail). --}}
            <div class="visual-feedback-screenshot"
                                x-data="visualFeedbackCapture()"
                                data-visual-feedback-capture="{{ json_encode($screenshotCaptureConfig, JSON_THROW_ON_ERROR) }}">
                <x-wirekit::button type="button" class="visual-feedback-capture" intent="neutral"
                    x-ref="idle"
                    x-show="status === 'idle'"
                    x-on:click="capture()">
                    {{ __('visual-feedback::messages.widget.capture_screenshot') }}
                </x-wirekit::button>

                {{-- Native capture asks the browser to share the screen — say so before the
                     dialog, and only when native can actually run (never on iOS/dom-only). --}}
                <p class="visual-feedback-native-hint" x-cloak
                    x-show="status === 'idle' && nativeAvailable()">
                    {{ __('visual-feedback::messages.widget.screenshot_native_hint') }}
                </p>

                {{-- Progress + terminal status → aria-live (the Alpine state is the only source).

                     A `div`, not a `p`, and that is correctness rather than taste: the
                     attached-screenshot line below is a kit alert, the kit renders it as a
                     `div`, and a `div` inside a `p` is invalid HTML that the parser repairs by
                     closing the paragraph early. The alert would land outside the live region
                     that announces it, and the elements after it would move into the retake
                     button. --}}
                <div class="visual-feedback-capture-status" aria-live="polite">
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
                        <x-wirekit::alert intent="success" role="presentation" class="visual-feedback-success"
                            x-show="status === 'attached'">{{ __('visual-feedback::messages.widget.screenshot_attached') }}</x-wirekit::alert>
                    @endunless
                </div>

                {{-- Preview before submit: discard (never uploaded), retake, or attach.

                     The class marks this as the open point while the capture is neither attached
                     nor discarded. The sentence that says so is at the end of the form, and a
                     sentence naming a state without showing which part of the screen it means
                     leaves the reader to search for it. The border is not the only carrier -- the
                     sentence stays exactly as it was, and the border is added to it. --}}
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
                        <x-wirekit::button type="button" id="visual-feedback-screenshot" intent="success" x-ref="captured" x-on:click="attach()">{{ __('visual-feedback::messages.widget.screenshot_attach') }}</x-wirekit::button>
                        @if ($screenshotCaptureConfig['editor'])
                            <x-wirekit::button type="button" class="visual-feedback-edit" intent="neutral" x-ref="edit" x-on:click="openEditor()">{{ __('visual-feedback::messages.widget.editor_open') }}</x-wirekit::button>
                        @endif
                        <x-wirekit::button type="button" intent="neutral" x-on:click="discard()">{{ __('visual-feedback::messages.widget.screenshot_discard') }}</x-wirekit::button>
                        <x-wirekit::button type="button" intent="neutral" x-on:click="retake()">{{ __('visual-feedback::messages.widget.screenshot_retake') }}</x-wirekit::button>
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
                        {{-- A changed field makes the WireKit modal ask before it closes, and the editor's fields are
                             not the form's. WireKit leaves out every field under an element marked
                             data-wk-discard-ignore, so the mark sits here, in the one tree that has the modal. --}}
                        <div class="visual-feedback-editor-body" data-visual-feedback-editor-body data-wk-discard-ignore></div>
                    </dialog>
                @endif

                <x-wirekit::button type="button" class="visual-feedback-retake" intent="neutral" x-ref="attached"
                    x-show="status === 'attached'" x-on:click="retake()">
                    {{ __('visual-feedback::messages.widget.screenshot_retake') }}
                </x-wirekit::button>

                {{-- A capture failure is visible with retry, not a silent console.warn.

                     The region is unconditional and the alert inside it carries the `x-show`,
                     unlike the server-rendered region below: this one's text is always in the
                     markup and Alpine decides whether it is seen. `x-show` writes
                     `display:none` as an inline style, which outranks any stylesheet, so the
                     box cannot leak out while the capture is idle. --}}
                <div class="visual-feedback-alert" role="alert" aria-live="assertive">
                    <x-wirekit::alert intent="danger" role="presentation" class="visual-feedback-alert--shown"
                        x-show="status === 'failed'">
                        {{ __('visual-feedback::messages.widget.screenshot_failed') }}
                        <x-wirekit::button type="button" intent="neutral" x-ref="failed" x-on:click="retake()">{{ __('visual-feedback::messages.widget.screenshot_retake') }}</x-wirekit::button>
                    </x-wirekit::alert>
                </div>

                {{-- Perimeter error surfaced from the screenshot upload validation. --}}
                <div class="visual-feedback-alert" role="alert" aria-live="assertive">
                    @error('screenshot')
                        <x-wirekit::alert intent="danger" role="presentation" class="visual-feedback-alert--shown">{{ $message }}</x-wirekit::alert>
                    @enderror
                </div>
            </div>
        @endif

        @if ($takesAttachments)
        {{-- Attachments via WireKit's own token-styled dropzone (drag-drop + preview +
             remove). `accept` is derived from the same server allowlist as validation. --}}
        {{-- `hint` is WireKit's own describedby-wired slot, so the caps are announced with the
             field rather than floating next to it. Same sentence as the plain tree — built once in
             the component, because two trees pluralizing it themselves is two things to keep in
             step. --}}
        {{-- `id` is a declared prop here, not a bag attribute, and it lands on the native
             `<input type="file" class="sr-only">` the label points at — sr-only is focusable,
             so it is a real focus target. Without it the id is `wk-upload-<random>`: new on
             every render, so it could never have been named by anything. `name` is left off
             deliberately — the component only emits `name="…[]"` when it is given one, and the
             plain tree's file input carries none either. --}}
        {{-- With uploads staged on S3, Livewire refuses `multiple`, so the dropzone takes one file per
             pick into a slot of its own, and the files already queued are listed below it from the
             component, which holds them; the dropzone's own list only knows the latest pick. --}}
        @if ($uploadsOneAtATime)
        {{-- The group the remove dialogs below hand focus back to. Confirming removes the file's row and
             with it the button that opened the dialog, and removing the last file removes the list as
             well, so neither can take focus. The group stands as long as the field does, and
             tabindex="-1" lets it take focus without adding a tab stop. --}}
        <div id="visual-feedback-attachments" class="visual-feedback-attachments" role="group" tabindex="-1"
             aria-label="{{ __('visual-feedback::messages.widget.attachments_label') }}">
        <x-wirekit::file-upload
            id="visual-feedback-files" :error="$vfInvalidField === 'files' ? ($failedMessage ?? __('visual-feedback::messages.widget.error')) : null"
            wire:model="attachmentUpload"
            :accept="$acceptAttribute"
            :hint="$attachmentLimit"
            :removeLabel="__('visual-feedback::messages.widget.remove_file', ['name' => ':name'])"
            :label="__('visual-feedback::messages.widget.attachments_label')" :help="$fieldHelp['attachments']" />

        @if (count($attachments) > 0)
            <ul role="list" class="visual-feedback-file-list" aria-live="polite">
                @foreach ($attachments as $index => $file)
                    @continue (! $file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
                    <li class="visual-feedback-file" wire:key="vf-file-{{ $file->getFilename() }}">
                        <span class="visual-feedback-file-name">{{ $file->getClientOriginalName() }}</span>
                        {{-- The trash icon, never a typed character: a cross means close. The name stays in the
                             button as visually hidden text and shows in the tooltip, which does not describe the
                             control with its own name a second time.

                             A removal is red and asks first, as WireKit's conventions hold it: the trash
                             button opens the kit's question, and the question's own button removes the file.
                             The trash button keeps the loading target of that call, so it stays held while
                             the removal runs. The dialog closes on the confirmation and hands focus to the
                             group around the field, which survives the row and the list. --}}
                        <x-wirekit::alert-dialog :name="'vf-remove-file-'.hash('xxh128', $file->getFilename())" focus-return-to="#visual-feedback-attachments" close-on-confirm>
                            <x-slot:trigger>
                                <x-wirekit::tooltip :text="__('visual-feedback::messages.widget.remove_file', ['name' => $file->getClientOriginalName()])" :describes="false">
                                    <x-wirekit::button type="button" intent="danger" size="sm" icon-only
                                        loading-target="removeAttachment({{ $index }})">
                                        <x-slot:iconLeft><x-wirekit::icon name="trash" size="sm" aria-hidden="true" /></x-slot:iconLeft>
                                        {{ __('visual-feedback::messages.widget.remove_file', ['name' => $file->getClientOriginalName()]) }}
                                    </x-wirekit::button>
                                </x-wirekit::tooltip>
                            </x-slot:trigger>

                            <x-wirekit::alert-dialog.title>{{ __('visual-feedback::messages.widget.remove_file_dialog.title', ['name' => $file->getClientOriginalName()]) }}</x-wirekit::alert-dialog.title>
                            <x-wirekit::alert-dialog.description>{{ __('visual-feedback::messages.widget.remove_file_dialog.description') }}</x-wirekit::alert-dialog.description>
                            <x-wirekit::alert-dialog.actions>
                                <x-wirekit::alert-dialog.cancel />
                                <x-wirekit::button type="button" intent="danger" size="sm" class="visual-feedback-remove-confirm" data-wk-dialog-primary
                                    wire:click="removeAttachment({{ $index }})">{{ __('visual-feedback::messages.widget.remove_file_dialog.confirm') }}</x-wirekit::button>
                            </x-wirekit::alert-dialog.actions>
                        </x-wirekit::alert-dialog>
                    </li>
                @endforeach
            </ul>
        @endif
        </div>
        @else
        <x-wirekit::file-upload
            id="visual-feedback-files" :error="$vfInvalidField === 'files' ? ($failedMessage ?? __('visual-feedback::messages.widget.error')) : null"
            wire:model="attachments"
            multiple
            :accept="$acceptAttribute"
            :hint="$attachmentLimit"
            {{-- WireKit's remove label is `__('Remove :name')` from its namespace, so without this
                 the button announced itself in WireKit's language, not the widget's — and the
                 widget ships seven locales. The prop arrived in WireKit 2.20. --}}
            :removeLabel="__('visual-feedback::messages.widget.remove_file', ['name' => ':name'])"
            :label="__('visual-feedback::messages.widget.attachments_label')" :help="$fieldHelp['attachments']" />
        @endif

        {{-- Real-time perimeter errors surfaced from the upload validation.

             Both keys are tested, because both are rendered: a per-file failure lands under
             `attachments.0`, never under `attachments`, and a box keyed on the bare name alone
             would stay unpainted for exactly the rejection a reporter is most likely to hit. --}}
        <div class="visual-feedback-alert" role="alert" aria-live="assertive">
            @if ($errors->has('attachments') || $errors->has('attachments.*'))
                <x-wirekit::alert intent="danger" role="presentation" class="visual-feedback-alert--shown">
                    @error('attachments') {{ $message }} @enderror
                    @error('attachments.*') {{ $message }} @enderror
                </x-wirekit::alert>
            @endif
        </div>
        @endif

        {{-- Error region. Two things are keyed on the failure counter rather than on `failed`:
             that flag flips false→true inside one round-trip, so a repeat failure looks unchanged
             to Alpine and would move nothing.

             Focus goes to the control the failure belongs to, and the text is the reason the
             pipeline gave, so a typo in the email does not send the reporter to the text they
             wrote correctly. --}}
        {{-- The id stays on the region, never on the alert inside it: it is the focus target
             `vfFocusFailedField()` falls back to, and a target that only exists while the
             failure is on screen is missing exactly when focus is moved to it. --}}
        {{-- Important. The box summons, the field explains -- and it is one or the other, never both.
             Printing `$failedMessage` here unconditionally would put the identical sentence on
             screen twice in this tree: every control above takes the same string through
             `:error`, and the kit paints it under the field. The two copies stand roughly 310 px
             apart on a desktop and 350 on a phone -- far enough not to read as one message, near
             enough to be in view at once, so it reads as two problems and the reader goes looking
             for the second one.

             The plain tree has no per-field message slot, so its controls point
             at this region with `aria-describedby` and the sentence exists once. The kit does have
             one, and the nearer copy is the more useful of the two -- it sits at the control the
             reporter has to change -- so that is the one that keeps the reason.

             `$vfInvalidField` is the right condition rather than `$failed`, and the difference is
             load-bearing: a listener veto, a rate limit and the master switch being off all fail
             with no field marked, and there the box is the only place the reason can be. It keeps
             it. --}}
        <div class="visual-feedback-error visual-feedback-alert"
            id="visual-feedback-error" role="alert" aria-live="assertive"
            x-effect="$wire.failureCount && vfFocusFailedField()">
            @if ($failed)
                <x-wirekit::alert intent="danger" role="presentation" class="visual-feedback-alert--shown">{{ $vfInvalidField !== null ? __('visual-feedback::messages.widget.error_check_field') : ($failedMessage ?? __('visual-feedback::messages.widget.error')) }}</x-wirekit::alert>
            @endif
        </div>

        @if ($privacyAsked)
            @if ($privacyNoticeContent !== null)
                {{-- The notice itself, where the source hands it over, readable before the box is
                     ticked and without leaving the form. A collapsible rather than a second dialog
                     inside the dialog, so no focus trap stacks on the widget's own. The host's own
                     markup, never what a reporter typed. --}}
                <x-wirekit::collapsible :trigger="__('visual-feedback::messages.widget.privacy_read')" :open="true" class="visual-feedback-privacy-notice">
                    <div class="visual-feedback-privacy-notice-text">{!! $privacyNoticeContent !!}</div>
                </x-wirekit::collapsible>
            @endif
            {{-- The sentence is the link, as in the plain tree: the notice opens in a new tab from
                 the words that acknowledge it, and there is no second line for it. A click on the
                 link does not tick the box, because a link inside a label runs no label
                 activation. The kit's checkbox takes the label as its slot for exactly this,
                 rich content such as a consent link, and puts the required star after it.

                 `$privacyNoticeWording` is the published sentence when a source supplies one, else
                 null and this package's own lang line is used. It is plain text that legal-consent
                 never sanitizes, so it is escaped here like any other untrusted string. --}}
            <x-wirekit::checkbox
                id="visual-feedback-privacy" :error="$vfInvalidField === 'privacy' ? ($failedMessage ?? __('visual-feedback::messages.widget.error')) : null"
                wire:model="privacyAcknowledged"
                required>
                @if ($privacyNoticeUrl !== null)
                    <a href="{{ $privacyNoticeUrl }}" target="_blank" rel="noopener noreferrer">{{ $privacyNoticeWording ?? __('visual-feedback::messages.widget.privacy_acknowledge') }}</a>
                @else
                    {{ $privacyNoticeWording ?? __('visual-feedback::messages.widget.privacy_acknowledge') }}
                @endif
            </x-wirekit::checkbox>
        @endif

        {{-- The star the required controls carry, spelled out. A red mark with no key is a
             convention, and a convention only works for the people who already know it.

             It is not aria-hidden. A screen reader announces a required control from the
             attribute itself, so this sentence is not what carries the information for that
             reader -- but it is ordinary page text, it costs nothing to hear, and hiding it
             would be the package deciding that one audience gets an explanation the other
             does not. What it must not be is a live region or an error: it says nothing has
             gone wrong.

             Rendered unconditionally, because both controls it explains are always on screen:
             `message` and `category` are required in every configuration. The guest fields and
             the privacy tick can add more, never fewer. --}}
        <p class="visual-feedback-required-legend">
            <span class="visual-feedback-required-mark" aria-hidden="true">*</span>
            {{ __('visual-feedback::messages.widget.required_legend') }}
        </p>

        <x-wirekit::button type="submit" loading-target="submit" class="visual-feedback-submit" intent="primary">
            {{ $widgetTexts['submit'] }}
        </x-wirekit::button>
    </form>
@endunless
