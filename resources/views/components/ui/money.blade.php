{{--
    Amount in Danish format with tabular numbers, right-aligned.
    Props:
      minor          int|null minor units (cents); null shows a red dash (amount missing)
      currency       ISO code, e.g. EUR
      withCurrency   bool, append the code (default false)
--}}
@props(['minor' => null, 'currency' => 'EUR', 'withCurrency' => false])

@php
    // Money is always integer minor units; a float or string here is a bug upstream.
    if ($minor !== null && ! is_int($minor)) {
        throw new \InvalidArgumentException('x-ui.money expects integer minor units, got '.get_debug_type($minor).'.');
    }
@endphp

@if ($minor === null)
    <span {{ $attributes->class('block text-right font-medium text-danger') }}>
        <span aria-hidden="true">{{ \App\Support\Format::EMPTY }}</span><span class="sr-only">{{ __('Amount missing') }}</span>
    </span>
@else
    <span {{ $attributes->class('block text-right whitespace-nowrap tabular-nums') }}>{{ $withCurrency
        ? \App\Support\Format::money($minor, $currency)
        : \App\Support\Format::amount($minor, $currency) }}</span>
@endif
