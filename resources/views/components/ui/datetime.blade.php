{{--
    A UTC moment shown in the display time zone.
    Props:
      value  CarbonInterface|null (UTC)
      time   bool, include HH:mm (default true)
--}}
@props(['value' => null, 'time' => true])

@if ($value instanceof \Carbon\CarbonInterface)
    <time datetime="{{ $value->toIso8601String() }}" {{ $attributes->class('whitespace-nowrap tabular-nums') }}>{{ $time
        ? \App\Support\Format::datetime($value)
        : \App\Support\Format::date($value) }}</time>
@else
    <span {{ $attributes->class('text-text-muted') }}>{{ \App\Support\Format::EMPTY }}</span>
@endif
