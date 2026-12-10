<x-layouts::guest :title="__('Reset password')">
    <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <x-ui.field :label="__('Email')" for="email">
            <x-ui.input id="email" type="email" name="email" :value="old('email', $request->string('email'))" required autocomplete="username" :invalid="$errors->has('email')" />
        </x-ui.field>

        <x-ui.field :label="__('New password')" for="password">
            <x-ui.input id="password" type="password" name="password" required autocomplete="new-password" :invalid="$errors->has('password')" />
        </x-ui.field>

        <x-ui.field :label="__('Confirm password')" for="password_confirmation">
            <x-ui.input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" />
        </x-ui.field>

        <x-ui.button type="submit" class="w-full">{{ __('Reset password') }}</x-ui.button>
    </form>
</x-layouts::guest>
