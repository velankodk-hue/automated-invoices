{{--
    Button.
    Props:
      variant  primary | secondary | ghost | danger   (default primary)
      size     sm | md                                (default md)
      icon     Heroicon name (outline), shown before the label
      type     button type                            (default button)
      href     render as a link instead of a button
      navigate  bool|null: open the link with wire:navigate; null (default) = only for app pages (NavigateLink)
      newTab   bool: open the link in a new tab (external sites such as e-conomic)
      target   Livewire action(s) that put this button in its loading state (spinner, disabled).
               Defaults to the wire:click action. For a submit button, pass the form's
               wire:submit action, e.g. target="save"; without a target the button never
               disables itself, so unrelated requests cannot swallow a click.
    Slots:
      default  label
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'icon' => null,
    'type' => 'button',
    'href' => null,
    'target' => null,
    'navigate' => null,
    'newTab' => false,
])

@php
    $navigates = app(\App\Support\Navigation\NavigateLink::class)->shouldNavigate($href, $navigate);
    $loadingTarget = $target ?? ($attributes->wire('click')->value() ?: null);

    $classes = [
        'relative inline-flex shrink-0 items-center justify-center gap-2 rounded-control font-medium whitespace-nowrap transition',
        'disabled:cursor-not-allowed disabled:opacity-60 data-loading:cursor-wait',
        'h-control px-4 text-base' => $size === 'md',
        'h-control-sm px-3 text-sm' => $size === 'sm',
        'bg-accent text-white hover:bg-accent-hover hover:text-white' => $variant === 'primary',
        'border border-border-strong bg-surface text-text hover:bg-surface-muted hover:text-text' => $variant === 'secondary',
        'text-text-secondary hover:bg-neutral-bg hover:text-text' => $variant === 'ghost',
        // Darken on hover: a lighter red would drop white text below AA.
        'bg-danger text-white hover:brightness-90 hover:text-white' => $variant === 'danger',
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" @if ($navigates) wire:navigate @endif @if ($newTab) target="_blank" rel="noopener noreferrer" @endif {{ $attributes->class($classes) }}>
        @if ($icon)
            @svg('heroicon-o-'.$icon, 'size-4', ['aria-hidden' => 'true'])
        @endif
        {{ $slot }}
    </a>
@else
    <button
        type="{{ $type }}"
        @if ($loadingTarget)
            wire:loading.attr="disabled"
            wire:target="{{ $loadingTarget }}"
        @endif
        {{ $attributes->class($classes) }}
    >
        @if ($loadingTarget)
            <svg wire:loading wire:target="{{ $loadingTarget }}" class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3" />
                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
            </svg>
        @endif

        @if ($icon)
            <span @if ($loadingTarget) wire:loading.remove wire:target="{{ $loadingTarget }}" @endif class="inline-flex">
                @svg('heroicon-o-'.$icon, 'size-4', ['aria-hidden' => 'true'])
            </span>
        @endif

        {{ $slot }}
    </button>
@endif
