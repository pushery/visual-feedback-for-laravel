{{--
    Single-action floating trigger — `<x-visual-feedback::fab />`. One click dispatches
    `visual-feedback:open` on the window, which the widget catches to open its modal. It
    is a plain button (aria-haspopup="dialog", ≥ 44px via the stylesheet), not a speed-dial
    menu, so a single tap opens feedback directly. Place it once per page.

    Props:
      position — bottom-end (default) | bottom-start | top-end | top-start. Read logically:
                 `end` is the side a line of text ends on, so a right-to-left page mirrors
                 it, exactly as the WireKit tree does. The physical spellings (bottom-right,
                 bottom-left, top-right, top-left) still work as their left-to-right reading.
      label    — button text; falls back to the widget heading. A slot overrides both.
--}}
@props([
    // The widget this opens on a page with more than one, by its instance name; null opens the
    // widget without a name.
    'instance' => null,
    'position' => 'bottom-end',
    'label' => null,
])
{{-- Master switch. A host places this trigger in its own layout, so the widget cannot take it
     away by rendering nothing itself — the trigger has to ask too, or an operator who switched
     the package off is left with a button that opens an empty dialog. `visual-feedback.enabled`
     is documented in the shipped config as "the widget renders nothing"; this is part of what
     makes that sentence true. --}}
@if (app(\Pushery\VisualFeedback\Support\WidgetAvailability::class)->forThisRequest())
@php($corner = \Pushery\VisualFeedback\Support\FabCorner::of($position))
{{-- Fixed at an edge, the trigger is one of the bars WireKit's scroll inset measures, so a field
     that takes the focus comes to rest clear of it. In a bottom corner it stands on the lift, and
     the band a page lifts by leaves it out, as WireKit's own corner buttons do. Without WireKit's
     script the two attributes do nothing. --}}
<button
    type="button"
    x-data
    {{ $attributes->class(['visual-feedback-fab', 'visual-feedback-fab--'.$corner]) }}
    @if (str_starts_with($corner, 'bottom')) data-wk-scroll-inset="bottom" data-wk-fab-lifted @else data-wk-scroll-inset="top" @endif
    aria-haspopup="dialog"
    x-on:click="{{ \Pushery\VisualFeedback\Support\WidgetInstance::openExpression($instance) }}"
>{{ $slot->isEmpty() ? ($label ?? __('visual-feedback::messages.widget.heading')) : $slot }}</button>
@endif
