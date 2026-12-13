{{--
    Label + control + hint + error. Put one form control in the default slot and give it
    the same id as "for": the control then points aria-describedby at the hint, error and
    explanation rendered here ({for}-hint, {for}-error, {for}-explanation).
    Props:
      label     text above the control
      for       id of the control (default: the id of the first control in the slot)
      name      error bag key; the first error is shown (defaults to "for")
      error     explicit error text (overrides the error bag)
      hint      muted help text
      blocking  bool: this field is what blocks the item (red label, red outline).
                Pass :invalid="true" to the control as well, so screen readers hear it.
      required  bool: visual marker; also put `required` on the control itself
    Slots:
      default      the control
      explanation  short text saying why the field blocks (shown when blocking)
--}}
@props([
    'label' => null,
    'for' => null,
    'name' => null,
    'error' => null,
    'hint' => null,
    'blocking' => false,
    'required' => false,
])

@php
    // Without "for", point the label at the control in the slot (x-ui controls always have an id).
    // The error key then defaults to the control's name (its wire:model), not the prefixed id.
    if ($for === null && preg_match('/<(?:input|select|textarea)\b[^>]*?\sid="([^"]+)"/', (string) $slot, $match) === 1) {
        $for = html_entity_decode($match[1]);
        if ($name === null && preg_match('/<(?:input|select|textarea)\b[^>]*?\sname="([^"]+)"/', (string) $slot, $nameMatch) === 1) {
            $name = html_entity_decode($nameMatch[1]);
        }
    }
    $errorKey = $name ?? $for;
    $errorBag = $errors ?? new \Illuminate\Support\ViewErrorBag;
    $message = $error ?? ($errorKey !== null ? $errorBag->first($errorKey) : null);
    $hasError = is_string($message) && $message !== '';
@endphp

<div {{ $attributes->class(['flex flex-col gap-1.5']) }} @if ($blocking) data-blocking @endif>
    @if ($label)
        <label
            @if ($for) for="{{ $for }}" @endif
            @class([
                'text-sm font-medium',
                'text-text-secondary' => ! $blocking && ! $hasError,
                'text-danger font-semibold' => $blocking || $hasError,
            ])
        >
            {{ $label }}
            @if ($required)
                <span aria-hidden="true">*</span><span class="sr-only">({{ __('required') }})</span>
            @endif
        </label>
    @endif

    <div @class([
        'rounded-control',
        'outline-1 outline-danger-border [&_input]:border-danger-border [&_select]:border-danger-border [&_textarea]:border-danger-border' => $blocking,
    ])>
        {{ $slot }}
    </div>

    @if ($blocking && isset($explanation) && $explanation->hasActualContent())
        <p class="flex items-start gap-1.5 text-sm text-danger" @if ($for) id="{{ $for }}-explanation" @endif>
            @svg('heroicon-o-exclamation-triangle', 'mt-0.5 size-4 shrink-0', ['aria-hidden' => 'true'])
            <span>{{ $explanation }}</span>
        </p>
    @endif

    @if ($hasError)
        <p class="text-sm text-danger" role="alert" @if ($for) id="{{ $for }}-error" @endif>{{ $message }}</p>
    @elseif ($hint)
        <p class="text-sm text-text-muted" @if ($for) id="{{ $for }}-hint" @endif>{{ $hint }}</p>
    @endif
</div>
