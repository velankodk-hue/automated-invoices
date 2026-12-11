{{--
    Body row with hover. Add wire:key in loops. A row with wire:click (e.g. opening the sheet)
    gets a pointer cursor.
    Props:
      selectable  bool, add the row checkbox cell
      value       value for the row checkbox
      model       Livewire array property for selected rows (wire:model.live)
      label       accessible label for the row checkbox, e.g. "Select H1723"
--}}
@props(['selectable' => false, 'value' => null, 'model' => null, 'label' => null])

<tr {{ $attributes->class([
    'group [&>*]:border-b [&>*]:border-border hover:[&>*]:bg-row-hover',
    'cursor-pointer' => $attributes->whereStartsWith('wire:click')->isNotEmpty(),
]) }}>
    @if ($selectable)
        <td class="w-10 px-3.5 py-3">
            <x-ui.checkbox :value="$value" :aria-label="$label ?? __('Select row')" :wire:model.live="$model" />
        </td>
    @endif
    {{ $slot }}
</tr>
