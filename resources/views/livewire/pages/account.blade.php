<div class="contents">
    <x-ui.page-header :title="__('Account')" :subtitle="__('Your profile, password, language and two-factor authentication.')" />

    <x-ui.tabs :label="__('Account sections')">
        @foreach (\App\Livewire\Pages\Account::TABS as $key => $label)
            <x-ui.tabs.tab
                wire:key="tab-{{ $key }}"
                wire:click="$set('tab', '{{ $key }}')"
                :active="$tab === $key"
                controls="account-panel"
            >{{ __($label) }}</x-ui.tabs.tab>
        @endforeach
    </x-ui.tabs>

    <div id="account-panel" role="tabpanel" class="max-w-xl">
        @if (session('status'))
            <x-ui.alert variant="success" class="mb-4">{{ session('status') }}</x-ui.alert>
        @endif

        @switch($tab)
            @case('profile')
                <x-ui.card>
                    <form wire:submit="saveProfile" class="flex flex-col gap-4">
                        <x-ui.field :label="__('Name')" for="name">
                            <x-ui.input id="name" wire:model="name" autocomplete="name" :invalid="$errors->has('name')" />
                        </x-ui.field>
                        <x-ui.field :label="__('Email')" for="email">
                            <x-ui.input id="email" type="email" wire:model.live.debounce.400ms="email" autocomplete="email" :invalid="$errors->has('email')" />
                        </x-ui.field>
                        @if ($this->emailChanged)
                            <x-ui.field :label="__('Current password')" for="email-password" name="current_password" :hint="__('Needed to change your email address.')">
                                <x-ui.input id="email-password" type="password" wire:model="emailPassword" autocomplete="current-password" :invalid="$errors->has('current_password')" />
                            </x-ui.field>
                        @endif
                        <div><x-ui.button type="submit" target="saveProfile">{{ __('Save') }}</x-ui.button></div>
                    </form>
                </x-ui.card>
                @break

            @case('password')
                <x-ui.card>
                    <form wire:submit="savePassword" class="flex flex-col gap-4">
                        <x-ui.username-field />
                        <x-ui.field :label="__('Current password')" for="current-password" name="current_password">
                            <x-ui.input id="current-password" type="password" wire:model="currentPassword" autocomplete="current-password" :invalid="$errors->has('current_password')" />
                        </x-ui.field>
                        <x-ui.field :label="__('New password')" for="password" name="password">
                            <x-ui.input id="password" type="password" wire:model="password" autocomplete="new-password" :invalid="$errors->has('password')" />
                        </x-ui.field>
                        <x-ui.field :label="__('Confirm password')" for="password-confirmation">
                            <x-ui.input id="password-confirmation" type="password" wire:model="passwordConfirmation" autocomplete="new-password" />
                        </x-ui.field>
                        <div><x-ui.button type="submit" target="savePassword">{{ __('Change password') }}</x-ui.button></div>
                    </form>
                </x-ui.card>
                @break

            @case('language')
                <x-ui.card>
                    <form wire:submit="saveLocale" class="flex flex-col gap-4">
                        <x-ui.field :label="__('Language')" for="locale" :hint="__('Used for the whole app and for emails to you.')">
                            <x-ui.select id="locale" wire:model="locale" :options="collect($locales)->mapWithKeys(fn ($l) => [$l->value => $l->label()])->all()" />
                        </x-ui.field>
                        <div><x-ui.button type="submit" target="saveLocale">{{ __('Save') }}</x-ui.button></div>
                    </form>
                </x-ui.card>
                @break

            @case('notifications')
                <x-ui.card>
                    <form wire:submit="saveNotifications" class="flex flex-col gap-4">
                        <p class="text-sm text-text-muted">{{ __('Choose how you hear about each alert. Each alert is sent once, with at most one reminder a day while it lasts.') }}</p>
                        @forelse ($this->alertConditions as $condition)
                            <x-ui.field :label="$condition->label()" for="delivery-{{ $condition->value }}" name="deliveries.{{ $condition->value }}" wire:key="delivery-{{ $condition->value }}">
                                <x-ui.select id="delivery-{{ $condition->value }}" name="deliveries[{{ $condition->value }}]" wire:model="deliveries.{{ $condition->value }}" :options="$deliveryOptions" />
                            </x-ui.field>
                        @empty
                            <p class="text-sm text-text-muted">{{ __('Your role receives no alerts.') }}</p>
                        @endforelse
                        @if ($this->alertConditions !== [])
                            <div><x-ui.button type="submit" target="saveNotifications">{{ __('Save') }}</x-ui.button></div>
                        @endif
                    </form>
                </x-ui.card>
                @break

            @default
                <livewire:account.two-factor wire:key="account-two-factor" />
        @endswitch
    </div>
</div>
