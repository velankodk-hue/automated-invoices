{{--
    Data table in a card. The body scrolls inside its box with a sticky header; no pagination.
    Props:
      columns     int, number of columns incl. the checkbox column (for empty/skeleton rows)
      rows        int|null, shown in the footer as "Rows: n"
      selectable  bool, add a select-all checkbox column
      selectAll   Livewire property for the select-all checkbox (wire:model.live)
      loading     bool, show skeleton rows instead of the body
      skeletonRows int (default 6)
      maxHeight   Tailwind max-height class for the scroll area (default max-h-[calc(100vh-320px)])
      minWidth    Tailwind min-width class for the table (default min-w-225)
      label       accessible caption (visually hidden)
    Slots:
      head     x-ui.table.th cells
      default  x-ui.table.tr rows
      empty    shown when the default slot is empty
      footer   extra footnote text next to the row count
--}}
@props([
    'columns' => 1,
    'rows' => null,
    'selectable' => false,
    'selectAll' => null,
    'loading' => false,
    'skeletonRows' => 6,
    'maxHeight' => 'max-h-[calc(100vh-320px)]',
    'minWidth' => 'min-w-225',
    'label' => null,
])

<div {{ $attributes->class('flex flex-col overflow-hidden rounded-card border border-border bg-surface') }}>
    <div class="{{ $maxHeight }} overflow-auto">
        <table class="{{ $minWidth }} w-full border-separate border-spacing-0 text-left text-base">
            @if ($label)
                <caption class="sr-only">{{ $label }}</caption>
            @endif
            <thead class="sticky top-0 z-10">
                <tr>
                    @if ($selectable)
                        <th scope="col" class="w-10 border-b border-border bg-surface-muted px-3.5 py-3">
                            <x-ui.checkbox
                                :aria-label="__('Select all')"
                                :wire:model.live="$selectAll"
                            />
                        </th>
                    @endif
                    {{ $head }}
                </tr>
            </thead>
            <tbody class="[&>tr:last-child>*]:border-b-0">
                @if ($loading)
                    @for ($i = 0; $i < $skeletonRows; $i++)
                        <tr aria-hidden="true">
                            @for ($c = 0; $c < $columns; $c++)
                                <td class="border-b border-border px-3.5 py-3">
                                    <span class="block h-3.5 animate-pulse rounded-chip bg-neutral-bg" style="width: {{ [70, 45, 85, 60, 50][($i + $c) % 5] }}%"></span>
                                </td>
                            @endfor
                        </tr>
                    @endfor
                @elseif (! $slot->hasActualContent())
                    <tr>
                        <td colspan="{{ $columns }}">
                            {{ $empty ?? '' }}
                            @if (! isset($empty))
                                <x-ui.empty-state :title="__('Nothing here yet')" />
                            @endif
                        </td>
                    </tr>
                @else
                    {{ $slot }}
                @endif
            </tbody>
        </table>
    </div>
    @if ($rows !== null || isset($footer))
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border bg-surface-muted px-3.5 py-2.5 text-sm text-text-muted">
            <span>{{ $footer ?? '' }}</span>
            @if ($rows !== null)
                <span class="tabular-nums">{{ __('Rows: :count', ['count' => $rows]) }}</span>
            @endif
        </div>
    @endif
</div>
