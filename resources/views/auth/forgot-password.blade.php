<x-layouts.guest :title="__('Forgot password')">
  <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
    @csrf
    <label class="block text-sm">
      {{ __('Email') }}
      <input type="email" name="email" value="{{ old('email') }}" required autofocus class="mt-1 block w-full rounded border border-gray-300 px-2 py-1">
    </label>
    <div class="flex items-center justify-between">
      <a href="{{ route('login') }}" class="text-sm underline">{{ __('Back to log in') }}</a>
      <button type="submit" class="rounded bg-gray-900 px-3 py-1 text-white">{{ __('Email password reset link') }}</button>
    </div>
  </form>
</x-layouts.guest>
