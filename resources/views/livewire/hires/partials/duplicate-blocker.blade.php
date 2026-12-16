{{-- Rule 12: the e-conomic invoices that mention the hire, from the duplicate check. --}}
@php($matches = is_array($blocker->context['matches'] ?? null) ? $blocker->context['matches'] : [])
@if ($matches !== [])
    <ul class="mt-2 flex flex-col gap-1 text-text-secondary">
        @foreach ($matches as $match)
            <li wire:key="duplicate-{{ $blocker->id }}-{{ $loop->index }}">
                {{ ($match['kind'] ?? '') === 'draft' ? __('Draft invoice') : __('Booked invoice') }}
                <span class="font-mono tabular-nums">{{ $match['number'] ?? '' }}</span>
                · {{ isset($match['date']) ? \Carbon\CarbonImmutable::parse($match['date'])->format('d-m-Y') : '' }}
                · {{ $match['customer_number'] ?? '' }} {{ $match['customer_name'] ?? '' }}
                · <span class="tabular-nums">{{ $match['amount'] ?? '' }} {{ $match['currency'] ?? '' }}</span>
                <span class="text-text-muted">({{ __('found :ref', ['ref' => $match['matched_ref'] ?? '']) }})</span>
            </li>
        @endforeach
    </ul>
@endif
