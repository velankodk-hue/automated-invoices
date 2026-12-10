{{-- Sign-in pages: a centred card on the ground colour. --}}
@props(['title' => null, 'subtitle' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-screen bg-ground">
    <div class="flex min-h-screen flex-col items-center justify-center gap-6 px-4 py-12">
        <div class="flex items-center gap-2.5">
            @include('partials.app-mark')
            <span class="font-display text-lg font-semibold text-text">{{ config('app.name') }}</span>
        </div>

        <main class="w-full max-w-[400px] rounded-card border border-border bg-surface p-8">
            @if ($title)
                <h1 class="font-display text-2xl font-semibold tracking-title text-text">{{ $title }}</h1>
            @endif
            @if ($subtitle)
                <p class="mt-1.5 text-base text-text-muted">{{ $subtitle }}</p>
            @endif

            <div class="mt-6 flex flex-col gap-4">
                @if (session('status'))
                    <x-ui.alert variant="success">{{ session('status') }}</x-ui.alert>
                @endif

                {{ $slot }}
            </div>
        </main>

        @include('partials.locale-toggle')
    </div>

    <x-ui.toasts />
</body>
</html>
