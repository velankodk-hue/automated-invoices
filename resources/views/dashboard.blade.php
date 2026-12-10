<x-layouts.guest :title="__('Dashboard')">
  <p class="mb-4 text-sm">{{ __('Signed in as :name.', ['name' => auth()->user()?->name]) }}</p>
  <form method="POST" action="{{ route('logout') }}">
    @csrf
    <button type="submit" class="rounded bg-gray-900 px-3 py-1 text-white">{{ __('Log out') }}</button>
  </form>
</x-layouts.guest>
