<x-layouts.guest :title="__('Reset password')">
  <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
    @csrf
    <input type="hidden" name="token" value="{{ $request->route('token') }}">
    <label class="block text-sm">
      {{ __('Email') }}
      <input type="email" name="email" value="{{ old('email', $request->string('email')) }}" required autocomplete="username" class="mt-1 block w-full rounded border border-gray-300 px-2 py-1">
    </label>
    <label class="block text-sm">
      {{ __('Password') }}
      <input type="password" name="password" required autocomplete="new-password" class="mt-1 block w-full rounded border border-gray-300 px-2 py-1">
    </label>
    <label class="block text-sm">
      {{ __('Confirm password') }}
      <input type="password" name="password_confirmation" required autocomplete="new-password" class="mt-1 block w-full rounded border border-gray-300 px-2 py-1">
    </label>
    <button type="submit" class="rounded bg-gray-900 px-3 py-1 text-white">{{ __('Reset password') }}</button>
  </form>
</x-layouts.guest>
