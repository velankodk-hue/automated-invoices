<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ filled($title ?? null) ? $title.' · '.config('app.name') : config('app.name') }}</title>
{{-- Read by resources/js/app.js: a changed build id after wire:navigate means a new deploy, so it reloads. --}}
<meta name="build-id" content="{{ \Illuminate\Support\Facades\Vite::manifestHash() ?? 'hot' }}">
<meta name="unsaved-changes-message" content="{{ __('You have unsaved changes. Leave this page anyway?') }}">
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
@fonts
@vite(['resources/css/app.css', 'resources/js/app.js'])
