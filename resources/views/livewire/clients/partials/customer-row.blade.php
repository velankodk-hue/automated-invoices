{{-- One e-conomic customer to choose: number, name, email, why it matched; barred ones can't be linked. --}}
<div class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border px-3 py-2 text-sm" wire:key="customer-{{ $customer['number'] }}-{{ $loop->index ?? 0 }}">
    <div class="flex min-w-0 flex-col">
        <span class="font-medium text-text"><span class="font-mono tabular-nums">{{ $customer['number'] }}</span> · {{ $customer['name'] }}</span>
        <span class="flex flex-wrap items-center gap-2 text-text-muted">
            {{ $customer['email'] ?? \App\Support\Format::EMPTY }}
            @if ($exact)
                <x-ui.status-pill status="done">{{ __('Exact match') }}</x-ui.status-pill>
            @elseif ($matchedOn !== [])
                <span>{{ __('Matched on :fields', ['fields' => collect($matchedOn)->map(fn ($field) => $field === 'email' ? __('email') : __('name'))->implode(', ')]) }}</span>
            @endif
            @if ($customer['barred'])
                <x-ui.status-pill status="danger">{{ __('Barred') }}</x-ui.status-pill>
            @endif
        </span>
    </div>
    @if ($customer['barred'])
        <span class="text-sm text-text-muted">{{ __('Barred customers can\'t be linked') }}</span>
    @else
        <x-ui.button size="sm" wire:click="link({{ $customer['number'] }})" target="link({{ $customer['number'] }})">{{ __('Link') }}</x-ui.button>
    @endif
</div>
