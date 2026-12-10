{{--
    Native date picker (value as Y-m-d). Named date-input because x-ui.date displays a date.
    Props:
      invalid  bool
      time     bool, use datetime-local instead of date
--}}
@props(['invalid' => false, 'time' => false])

<x-ui.input :type="$time ? 'datetime-local' : 'date'" :invalid="$invalid" {{ $attributes }} />
