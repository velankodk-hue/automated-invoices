<x-layouts::guest :title="__('Two-factor authentication')">
    <div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }" class="flex flex-col gap-4">
        <p class="text-base text-text-muted" @if ($errors->has('recovery_code')) x-cloak @endif x-show="! recovery">{{ __('Enter the 6-digit code from your authenticator app.') }}</p>
        <p class="text-base text-text-muted" x-cloak x-show="recovery">{{ __('Enter one of your emergency recovery codes.') }}</p>

        <form method="POST" action="{{ route('two-factor.login.store') }}" class="flex flex-col gap-4">
            @csrf
            <div x-show="! recovery">
                <x-ui.field :label="__('Authentication code')" for="code">
                    <x-ui.input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" autofocus x-bind:disabled="recovery" :invalid="$errors->has('code')" />
                </x-ui.field>
            </div>
            <div x-cloak x-show="recovery">
                <x-ui.field :label="__('Recovery code')" for="recovery_code">
                    <x-ui.input id="recovery_code" name="recovery_code" autocomplete="off" x-bind:disabled="! recovery" :invalid="$errors->has('recovery_code')" />
                </x-ui.field>
            </div>

            <x-ui.button type="submit" class="w-full">{{ __('Continue') }}</x-ui.button>
        </form>

        <x-ui.button variant="ghost" x-on:click="recovery = ! recovery">
            <span x-show="! recovery">{{ __('Use a recovery code') }}</span>
            <span x-cloak x-show="recovery">{{ __('Use an authentication code') }}</span>
        </x-ui.button>
    </div>
</x-layouts::guest>
