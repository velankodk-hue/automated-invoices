{{--
    Small uppercase heading used inside cards and sheets.
    Props:
      as  heading tag (default h2)
--}}
@props(['as' => 'h2'])

<{{ $as }} {{ $attributes->class('text-sm font-semibold tracking-label text-text-muted uppercase') }}>{{ $slot }}</{{ $as }}>
