{{-- The framework-free browser. No Tailwind, no build step, every interaction a Livewire round
     trip.

     That does not put it outside the CSP question, although its one `x-` directive is the
     focus after a delete: Livewire contextualizes a `wire:` action expression into `$wire.<expression>` and
     hands it to Alpine, so these attributes are evaluated by exactly the parser the widget's
     own directives are written for.

     The styles live in `visual-feedback::style`, the same stylesheet the widget uses, so a host
     that already includes it gets this for free. --}}
<div class="visual-feedback-browser">
    {{-- The page's one h1. The browser renders into the host's own layout, and a host layout
         carries no h1 because every page brings its own, so without this line the page would
         have no first heading at all and a screen reader navigating by heading would find no
         topic. --}}
    {{-- At the level the host names with `heading-level`, or none with 0, for a host page with a
         title of its own: two h1 on one page are two topics. --}}
    @if ($headingLevel > 0)
        <h{{ $headingLevel }} class="visual-feedback-browser-title">{{ __('visual-feedback::browser.title') }}</h{{ $headingLevel }}>
    @endif
    @if ($deleteFailed)
        <p class="visual-feedback-browser-error" role="alert">{{ __('visual-feedback::browser.delete_failed') }}</p>
    @endif
    @if ($justDeleted)
        {{-- The row that held the focus is gone, and the browser hands the focus to the document body,
             which puts a keyboard reader back at the top of the page. This line takes it instead and
             says what happened. `$el.focus()` is a call the CSP build of Alpine evaluates, as it
             evaluates the `$wire` calls below. --}}
        <p class="visual-feedback-browser-status" tabindex="-1" x-init="$el.focus()">{{ __('visual-feedback::browser.deleted') }}</p>
    @endif
    @if (! $tableExists)
        {{-- Titled one level below the browser's title, as the WireKit tree titles its empty state, so a
             reader moving by heading finds it in both trees. --}}
        <h{{ $sectionLevel }} class="visual-feedback-browser-empty-title">{{ __('visual-feedback::browser.no_table_title') }}</h{{ $sectionLevel }}>
        <p class="visual-feedback-browser-empty">
            {{ __('visual-feedback::browser.no_table') }}
        </p>
    @else
        <form class="visual-feedback-browser-filters" wire:submit.prevent>
            <label class="visual-feedback-browser-field">
                <span>{{ __('visual-feedback::browser.filter_mode') }}</span>
                <select wire:model.live="filterMode">
                    <option value="">{{ __('visual-feedback::browser.any') }}</option>
                    @foreach ($modes as $mode)
                        <option value="{{ $mode }}">{{ $modeLabels[$mode] ?? $mode }}</option>
                    @endforeach
                </select>
            </label>

            <label class="visual-feedback-browser-field">
                <span>{{ __('visual-feedback::browser.filter_category') }}</span>
                <select wire:model.live="filterCategory">
                    <option value="">{{ __('visual-feedback::browser.any') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}">{{ $categoryLabels[$category] ?? $category }}</option>
                    @endforeach
                </select>
            </label>

            <label class="visual-feedback-browser-field">
                <span>{{ __('visual-feedback::browser.filter_from') }}</span>
                <input type="date" wire:model.live="filterFrom">
            </label>

            <label class="visual-feedback-browser-field">
                <span>{{ __('visual-feedback::browser.filter_to') }}</span>
                <input type="date" wire:model.live="filterTo">
            </label>

            @if ($filtered)
                <button type="button" class="visual-feedback-browser-clear" wire:click="clearFilters" wire:loading.attr="disabled" wire:target="clearFilters">
                    {{ __('visual-feedback::browser.clear') }}
                </button>
            @endif
        </form>

        @if ($reports !== null && $reports->total() === 0)
            <h{{ $sectionLevel }} class="visual-feedback-browser-empty-title">{{ __('visual-feedback::browser.none_title') }}</h{{ $sectionLevel }}>
            <p class="visual-feedback-browser-empty">{{ $filtered ? __('visual-feedback::browser.none') : __('visual-feedback::browser.none_yet') }}</p>
        @else
            {{-- The table scrolls inside its own frame, so a narrow screen does not push the whole
                 page sideways. The WireKit tree's table does the same through its `responsive`
                 prop. --}}
            <div class="visual-feedback-browser-scroll">
                <table class="visual-feedback-browser-table">
                    <caption class="visual-feedback-sr-only">{{ __('visual-feedback::browser.caption') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('visual-feedback::browser.col_date') }}</th>
                            <th scope="col">{{ __('visual-feedback::browser.col_mode') }}</th>
                            <th scope="col">{{ __('visual-feedback::browser.col_category') }}</th>
                            <th scope="col">{{ __('visual-feedback::browser.col_subject') }}</th>
                            <th scope="col">{{ __('visual-feedback::browser.col_reporter') }}</th>
                            <th scope="col"><span class="visual-feedback-sr-only">{{ __('visual-feedback::browser.col_actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reports as $report)
                            <tr wire:key="vf-report-{{ $report->uuid }}">
                                <td class="visual-feedback-browser-when">{{ $receivedLabel($report->created_at) }}</td>
                                <td>{{ $modeLabels[$report->mode] ?? $report->mode }}</td>
                                <td>{{ $categoryLabels[$report->category] ?? $report->category }}</td>
                                <td {{ $redact }}>{{ $report->subject ?: '—' }}</td>
                                {{-- A guest with no name is the shipped default, so the fallback is
                                     the normal case rather than a defect. --}}
                                <td {{ $redact }}>{{ $report->reporter_name ?: __('visual-feedback::browser.guest') }}</td>
                                <td class="visual-feedback-browser-actions">
                                    <button type="button" wire:click="open({{ json_encode($report->uuid) }})" wire:loading.attr="disabled" wire:target="open({{ json_encode($report->uuid) }})">
                                        {{ __('visual-feedback::browser.open') }}
                                    </button>
                                    {{-- wire:confirm rather than a JS confirm(): it is Livewire's own
                                         mechanism and needs no inline handler, so this template stays
                                         free of script under any policy. --}}
                                    {{-- `$wire['delete']` rather than `delete(…)`.
                                         Livewire rewrites a bare `delete('x')` to `$wire.delete('x')`, and under
                                         Alpine's CSP build `delete` is a keyword where the grammar wants an
                                         identifier — so the expression is never evaluated and the button is dead,
                                         with only the browser console to show for it. Index access parses under
                                         both builds. The whole
                                         affected set, measured against Alpine's own parser:
                                         delete false in instanceof new null true typeof undefined void. --}}
                                    <button
                                        type="button"
                                        class="visual-feedback-browser-delete"
                                        wire:click="$wire['delete']({{ json_encode($report->uuid) }})"
                                        wire:confirm="{{ __('visual-feedback::browser.confirm_delete') }}"
                                        wire:loading.attr="disabled"
                                        wire:target="delete"
                                    >
                                        {{ __('visual-feedback::browser.delete') }}
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="visual-feedback-browser-pagination">
                {{ $reports->links('visual-feedback::livewire._browser-pager') }}
            </div>
        @endif

        @if ($detail !== null)
            <section class="visual-feedback-browser-detail" aria-label="{{ __('visual-feedback::browser.detail') }}">
                <header>
                    <h{{ $sectionLevel }} {{ $redact }}>{{ $detail->subject ?: __('visual-feedback::browser.untitled') }}</h{{ $sectionLevel }}>
                    <button type="button" wire:click="close" wire:loading.attr="disabled" wire:target="close">{{ __('visual-feedback::browser.close') }}</button>
                </header>

                <dl>
                    <dt>{{ __('visual-feedback::browser.col_date') }}</dt><dd class="visual-feedback-browser-when">{{ $receivedLabel($detail->created_at) }}</dd>
                    <dt>{{ __('visual-feedback::browser.col_mode') }}</dt><dd>{{ $modeLabels[$detail->mode] ?? $detail->mode }}</dd>
                    <dt>{{ __('visual-feedback::browser.col_category') }}</dt><dd>{{ $categoryLabels[$detail->category] ?? $detail->category }}</dd>
                    <dt>{{ __('visual-feedback::browser.col_reporter') }}</dt>
                    <dd {{ $redact }}>
                        {{ $detail->reporter_name ?: __('visual-feedback::browser.guest') }}
                        @if ($detail->reporter_email)
                            &lt;{{ $detail->reporter_email }}&gt;
                        @endif
                    </dd>
                </dl>

                <p class="visual-feedback-browser-message" {{ $redact }}>{{ $detail->message }}</p>

                @foreach ($attachments as $attachment)
                    <figure class="visual-feedback-browser-attachment">
                        @if ($attachment['url'] !== null && $attachment['previewable'])
                            <img src="{{ $attachment['url'] }}" alt="{{ __('visual-feedback::browser.attachment_alt') }}" loading="lazy" decoding="async">
                        @endif
                        {{-- Without the picture, the path: on a private disk there is no URL to
                             give, and the path is what a host needs to fetch the file with their
                             own tooling — see the component docblock for why no download route
                             is invented here. Under the picture its file name is enough. --}}
                        <figcaption>{{ $attachment['url'] !== null && $attachment['previewable'] ? basename($attachment['path']) : $attachment['path'] }}</figcaption>
                    </figure>
                @endforeach
            </section>
        @endif
    @endif
</div>
