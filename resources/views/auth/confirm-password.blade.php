<x-layouts.guest :title="__('Confirm password')">
  <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-4">
    @csrf
    <label class="block text-sm">
      {{ __('Password') }}
      <input type="password" name="password" required autofocus autocomplete="current-password" class="mt-1 block w-full rounded border border-gray-300 px-2 py-1">
    </label>
    <button type="submit" class="rounded bg-gray-900 px-3 py-1 text-white">{{ __('Confirm') }}</button>
  </form>
</x-layouts.guest>
