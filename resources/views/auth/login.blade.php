<x-layouts::guest :title="__('Log in')" :subtitle="__('Sign in to manage hires and draft invoices.')">
    <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4">
        @csrf
        <x-ui.field :label="__('Email')" for="email">
            <x-ui.input id="email" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" :invalid="$errors->has('email')" />
        </x-ui.field>

        <x-ui.field :label="__('Password')" for="password">
            <x-ui.input id="password" type="password" name="password" required autocomplete="current-password" :invalid="$errors->has('password')" />
        </x-ui.field>

        <div class="flex items-center justify-between">
            <x-ui.checkbox name="remember" :label="__('Remember me')" />
            <a href="{{ route('password.request') }}" class="text-sm font-medium">{{ __('Forgot your password?') }}</a>
        </div>

        <x-ui.button type="submit" class="w-full">{{ __('Log in') }}</x-ui.button>
    </form>
</x-layouts::guest>
