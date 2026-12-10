<x-layouts.guest :title="__('Two-factor authentication')">
  <form method="POST" action="{{ route('two-factor.login.store') }}" class="space-y-4">
    @csrf
    <label class="block text-sm">
      {{ __('Authentication code') }}
      <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" autofocus class="mt-1 block w-full rounded border border-gray-300 px-2 py-1">
    </label>
    <label class="block text-sm">
      {{ __('Or a recovery code') }}
      <input type="text" name="recovery_code" autocomplete="off" class="mt-1 block w-full rounded border border-gray-300 px-2 py-1">
    </label>
    <button type="submit" class="rounded bg-gray-900 px-3 py-1 text-white">{{ __('Continue') }}</button>
  </form>
</x-layouts.guest>
