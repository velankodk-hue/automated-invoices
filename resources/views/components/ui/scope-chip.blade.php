{{--
    Trip scope chip.
    Props:
      scope  dk | intl | unknown   → DK / Intl / ?
--}}
@props(['scope' => 'unknown'])

@php
    $text = match ($scope) {
        'dk' => 'DK',
        'intl' => 'Intl',
        default => '?',
    };
    $title = match ($scope) {
        'dk' => __('Local Denmark'),
        'intl' => __('International'),
        default => __('Country unresolved'),
    };
@endphp

<span title="{{ $title }}" {{ $attributes->class([
    'inline-flex items-center rounded-chip px-2 py-0.5 text-xs font-semibold',
    'bg-done-bg text-done-text' => $scope === 'dk',
    'bg-neutral-bg text-neutral-text' => $scope === 'intl',
    'bg-attention-bg text-attention-text' => ! in_array($scope, ['dk', 'intl'], true),
]) }}>
    {{ $text }}<span class="sr-only"> ({{ $title }})</span>
</span>
