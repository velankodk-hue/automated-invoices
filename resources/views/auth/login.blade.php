<x-layouts.guest :title="__('Log in')">
  <form method="POST" action="{{ route('login') }}" class="space-y-4">
    @csrf
    <label class="block text-sm">
      {{ __('Email') }}
      <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="mt-1 block w-full rounded border border-gray-300 px-2 py-1">
    </label>
    <label class="block text-sm">
      {{ __('Password') }}
      <input type="password" name="password" required autocomplete="current-password" class="mt-1 block w-full rounded border border-gray-300 px-2 py-1">
    </label>
    <label class="flex items-center gap-2 text-sm">
      <input type="checkbox" name="remember">
      {{ __('Remember me') }}
    </label>
    <div class="flex items-center justify-between">
      <a href="{{ route('password.request') }}" class="text-sm underline">{{ __('Forgot your password?') }}</a>
      <button type="submit" class="rounded bg-gray-900 px-3 py-1 text-white">{{ __('Log in') }}</button>
    </div>
  </form>
</x-layouts.guest>
