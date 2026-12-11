<x-layouts::guest :title="__('Welcome to Automated Invoices')" :subtitle="__('Choose a password to activate your account.')">
    <form method="POST" action="{{ route('invitation.store') }}" class="flex flex-col gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <x-ui.field :label="__('Email')" for="email">
            <x-ui.input id="email" type="email" name="email" :value="old('email', $email)" required readonly autocomplete="username" :invalid="$errors->has('email')" />
        </x-ui.field>

        <x-ui.field :label="__('Password')" for="password">
            <x-ui.input id="password" type="password" name="password" required autofocus autocomplete="new-password" :invalid="$errors->has('password')" />
        </x-ui.field>

        <x-ui.field :label="__('Confirm password')" for="password_confirmation">
            <x-ui.input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" />
        </x-ui.field>

        <x-ui.button type="submit" class="w-full">{{ __('Activate account') }}</x-ui.button>
    </form>
</x-layouts::guest>
