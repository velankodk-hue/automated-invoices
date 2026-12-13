{{-- Answer to a wire:navigate request that was redirected (ForceFullRedirectOnNavigate): Livewire swaps this in and runs the script, which loads the target as a full page. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    {{-- resources/js/app.js skips its per-page work for this page. --}}
    <meta name="navigate-redirect" content="1">
    <title>{{ config('app.name') }}</title>
</head>
<body>
    <script>window.location.replace(@js($url));</script>
    <p><a href="{{ $url }}">{{ __('Continue') }}</a></p>
</body>
</html>
