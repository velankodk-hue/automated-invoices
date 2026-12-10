<x-layouts::guest :title="__('Forgot password')" :subtitle="__('We will email you a link to choose a new password.')">
    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4">
        @csrf
        <x-ui.field :label="__('Email')" for="email">
            <x-ui.input id="email" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" :invalid="$errors->has('email')" />
        </x-ui.field>

        <x-ui.button type="submit" class="w-full">{{ __('Email password reset link') }}</x-ui.button>
        <a href="{{ route('login') }}" class="text-center text-sm font-medium">{{ __('Back to log in') }}</a>
    </form>
</x-layouts::guest>
