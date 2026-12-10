{{--
    Centred message for empty tables and unfinished pages.
    Props:
      icon   Heroicon name (default inbox)
      title  headline
    Slots:
      default  explanation
      action   optional button
--}}
@props(['icon' => 'inbox', 'title'])

<div {{ $attributes->class('flex flex-col items-center justify-center gap-3 px-6 py-14 text-center') }}>
    <span class="flex size-12 items-center justify-center rounded-full bg-neutral-bg text-text-muted">
        @svg('heroicon-o-'.$icon, 'size-6', ['aria-hidden' => 'true'])
    </span>
    <h2 class="font-display text-lg font-semibold text-text">{{ $title }}</h2>
    @if ($slot->hasActualContent())
        <p class="max-w-md text-base text-text-muted">{{ $slot }}</p>
    @endif
    @isset($action)
        <div class="mt-1">{{ $action }}</div>
    @endisset
</div>
