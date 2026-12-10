{{-- Unstyled placeholder layout; phase 1 replaces it with the x-ui design system. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
  </head>
  <body class="min-h-screen bg-gray-50 text-gray-900 antialiased">
    <main class="mx-auto mt-24 w-full max-w-sm rounded border border-gray-200 bg-white p-6">
      <h1 class="mb-4 text-lg font-semibold">{{ $title ?? config('app.name') }}</h1>

      @if (session('status'))
        <p class="mb-4 text-sm text-green-700">{{ session('status') }}</p>
      @endif

      @if ($errors->any())
        <ul class="mb-4 list-inside list-disc text-sm text-red-700">
          @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
      @endif

      {{ $slot }}
    </main>
  </body>
</html>
