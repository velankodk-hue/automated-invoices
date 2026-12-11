{{--
    Error pages (403, 404, 419, 500, 503). Kept free of database and session lookups,
    so it still renders when those are the problem.
--}}
@props(['code', 'title', 'message', 'action' => null, 'actionLabel' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-screen bg-ground">
    <main class="flex min-h-screen flex-col items-center justify-center gap-6 px-4 py-12 text-center">
        <div class="flex items-center gap-2.5">
            @include('partials.app-mark')
            <span class="font-display text-lg font-semibold text-text">{{ config('app.name') }}</span>
        </div>

        <div class="flex w-full max-w-md flex-col items-center gap-3 rounded-card border border-border bg-surface p-8">
            <p class="font-display text-sm font-semibold tracking-label text-text-muted uppercase">{{ __('Error :code', ['code' => $code]) }}</p>
            <h1 class="font-display text-2xl font-semibold tracking-title text-text">{{ $title }}</h1>
            <p class="text-base text-text-secondary">{{ $message }}</p>
            @if ($action)
                <x-ui.button :href="$action" class="mt-3">{{ $actionLabel }}</x-ui.button>
            @endif
        </div>
    </main>
</body>
</html>
