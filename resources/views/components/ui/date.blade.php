{{--
    A UTC date shown as dd.mm.yy in the display time zone.
    Props:
      value  CarbonInterface|null (UTC)
--}}
@props(['value' => null])

<x-ui.datetime :value="$value" :time="false" {{ $attributes }} />
