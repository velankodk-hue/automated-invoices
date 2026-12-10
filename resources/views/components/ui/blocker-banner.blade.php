{{--
    Amber panel that explains a blocker and offers its fixes.
    Props:
      title  what is wrong
    Slots:
      default  explanation (what it means, what else it unblocks)
      actions  buttons
--}}
@props(['title'])

<div role="status" {{ $attributes->class('flex flex-wrap items-center justify-between gap-4 rounded-card border border-attention-border bg-attention-panel px-4.5 py-4') }}>
    <div class="flex min-w-0 flex-[1_1_420px] items-start gap-3">
        @svg('heroicon-o-exclamation-triangle', 'mt-0.5 size-5 shrink-0 text-attention-icon', ['aria-hidden' => 'true'])
        <div>
            <p class="font-semibold text-attention-title">{{ $title }}</p>
            @if ($slot->hasActualContent())
                <div class="mt-0.5 text-sm text-attention-text">{{ $slot }}</div>
            @endif
        </div>
    </div>
    @isset($actions)
        <div class="flex flex-wrap gap-2.5">{{ $actions }}</div>
    @endisset
</div>
