{{--
    Ordered stops joined by a dotted line, with a country chip per stop.
    Props:
      stops    list of ['address' => string, 'country' => ?string]  (null country = unresolved)
      blocking bool: highlight unresolved countries in red
--}}
@props(['stops' => [], 'blocking' => false])

<ol {{ $attributes->class('flex flex-col') }}>
    @foreach (array_values($stops) as $stop)
        @php
            $isFirst = $loop->first;
            $isLast = $loop->last;
            $country = $stop['country'] ?? null;
        @endphp
        <li class="relative flex items-center gap-3 pb-2.5 last:pb-0">
            @unless ($isLast)
                <span class="absolute top-4 bottom-0 left-[4px] border-l-2 border-dotted border-border-strong" aria-hidden="true"></span>
            @endunless
            <span
                @class([
                    'relative size-2.5 shrink-0 rounded-full',
                    'border-2 border-accent bg-surface' => $isFirst,
                    'bg-accent' => $isLast,
                    'bg-border-strong' => ! $isFirst && ! $isLast,
                ])
                aria-hidden="true"
            ></span>
            <span class="sr-only">
                {{ $isFirst ? __('Pickup') : ($isLast ? __('Drop-off') : __('Stop :number', ['number' => $loop->index])) }}:
            </span>
            <span class="min-w-0 flex-1 text-text">{{ $stop['address'] }}</span>
            @if ($country)
                <span class="rounded-chip bg-neutral-bg px-2 py-0.5 text-xs font-semibold text-neutral-text">{{ $country }}</span>
            @else
                <span @class([
                    'rounded-chip px-2 py-0.5 text-xs font-semibold',
                    'bg-danger-bg text-danger' => $blocking,
                    'bg-attention-bg text-attention-text' => ! $blocking,
                ])>?<span class="sr-only"> {{ __('Country unresolved') }}</span></span>
            @endif
        </li>
    @endforeach
</ol>
