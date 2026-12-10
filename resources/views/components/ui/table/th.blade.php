{{--
    Header cell: 12px uppercase muted.
    Props:
      align      left | right   (default left)
      sortable   bool, render as a button with a sort indicator (add wire:click)
      direction  asc | desc | null (current sort on this column)
--}}
@props(['align' => 'left', 'sortable' => false, 'direction' => null])

<th
    scope="col"
    @if ($sortable) aria-sort="{{ match ($direction) { 'asc' => 'ascending', 'desc' => 'descending', default => 'none' } }}" @endif
    @class([
        'border-b border-border bg-surface-muted px-3.5 py-3 text-xs font-semibold tracking-label whitespace-nowrap text-text-muted uppercase',
        'text-right' => $align === 'right',
    ])
>
    @if ($sortable)
        <button type="button" {{ $attributes->class(['inline-flex items-center gap-1 uppercase hover:text-text', 'flex-row-reverse' => $align === 'right']) }}>
            {{ $slot }}
            @if ($direction === 'asc')
                @svg('heroicon-m-chevron-up', 'size-3.5 text-text', ['aria-hidden' => 'true'])
            @elseif ($direction === 'desc')
                @svg('heroicon-m-chevron-down', 'size-3.5 text-text', ['aria-hidden' => 'true'])
            @else
                @svg('heroicon-m-chevron-up-down', 'size-3.5', ['aria-hidden' => 'true'])
            @endif
        </button>
    @else
        <span {{ $attributes }}>{{ $slot }}</span>
    @endif
</th>
