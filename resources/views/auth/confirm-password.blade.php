<x-layouts::guest :title="__('Confirm password')" :subtitle="__('Please confirm your password before continuing.')">
    <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-4">
        <x-ui.username-field />
        @csrf
        <x-ui.field :label="__('Password')" for="password">
            <x-ui.input id="password" type="password" name="password" required autofocus autocomplete="current-password" :invalid="$errors->has('password')" />
        </x-ui.field>

        <x-ui.button type="submit" class="w-full">{{ __('Confirm') }}</x-ui.button>
    </form>
</x-layouts::guest>
