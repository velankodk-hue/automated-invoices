@php($agreement = $this->agreement)
<div class="flex max-w-3xl flex-col gap-5">
    <x-ui.card>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-col gap-1.5">
                <x-ui.section-heading>{{ __('e-conomic connection') }}</x-ui.section-heading>
                <div class="flex items-center gap-3">
                    @if ($agreement)
                        <x-ui.status-pill :status="$agreement->status->tone()" size="md">{{ $agreement->status->label() }}</x-ui.status-pill>
                        <span class="text-lg font-semibold text-text">{{ $agreement->name }}</span>
                    @else
                        <x-ui.status-pill status="neutral" size="md">{{ __('Not connected') }}</x-ui.status-pill>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                @if ($agreement || $usesEnvFallback)
                    <x-ui.button variant="secondary" icon="signal" wire:click="testConnection">{{ __('Test connection') }}</x-ui.button>
                @endif
                @if ($agreement?->grant_token !== null)
                    <x-ui.button variant="secondary" icon="key" wire:click="openConnect">{{ __('Replace grant token') }}</x-ui.button>
                    <x-ui.button variant="danger" icon="link-slash" wire:click="askDisconnect">{{ __('Disconnect') }}</x-ui.button>
                @else
                    <x-ui.button icon="link" wire:click="openConnect">{{ __('Connect company e-conomic account') }}</x-ui.button>
                @endif
            </div>
        </div>

        @if ($agreement)
            <dl class="mt-5 grid grid-cols-[auto_1fr] gap-x-8 gap-y-2 text-sm">
                <dt class="text-text-muted">{{ __('Agreement number') }}</dt>
                <dd class="tabular-nums">{{ $agreement->agreement_number }}</dd>
                <dt class="text-text-muted">{{ __('Granted by') }}</dt>
                <dd>{{ $agreement->grantedBy() ?? __('Unknown') }}</dd>
                <dt class="text-text-muted">{{ __('Last verified') }}</dt>
                <dd>
                    @if ($agreement->verified_at)
                        <x-ui.datetime :value="$agreement->verified_at" />
                    @else
                        {{ __('Never') }}
                    @endif
                </dd>
            </dl>
        @endif

        <x-ui.alert variant="info" class="mt-4">{{ __('This connection is shared by everyone who uses the app and by background jobs. Replacing it affects all users immediately.') }}</x-ui.alert>

        @if ($agreement?->last_error)
            <x-ui.alert variant="danger" :title="__('Last error')" class="mt-4">{{ $agreement->last_error }}</x-ui.alert>
        @endif

        @if ($usesEnvFallback)
            <x-ui.alert variant="info" class="mt-4">{{ __('No agreement is stored yet, so this local environment uses ECONOMIC_AGREEMENT_GRANT_TOKEN from .env. Connect to store a token.') }}</x-ui.alert>
        @endif
    </x-ui.card>

    @php($replacing = $agreement?->grant_token !== null)
    <x-ui.modal wire:model="showConnect" :title="$replacing ? __('Replace grant token') : __('Connect company e-conomic account')">
        <div class="flex flex-col gap-4">
            <x-ui.alert variant="info">{{ __('This connection is shared by everyone who uses the app and by background jobs. Replacing it affects all users immediately.') }}</x-ui.alert>

            @if ($pendingSwitch)
                <x-ui.alert variant="warning" :title="__('This token opens a different company')">
                    {{ __('The token belongs to :new (agreement :newNumber), not :current (agreement :currentNumber). Every user and job will switch to :new.', [
                        'new' => $pendingSwitch['name'],
                        'newNumber' => $pendingSwitch['number'],
                        'current' => $agreement?->name,
                        'currentNumber' => $agreement?->agreement_number,
                    ]) }}
                </x-ui.alert>
                <div class="flex flex-col gap-1 text-sm text-text-secondary">
                    <p class="font-semibold text-text">{{ __('What switching does') }}</p>
                    <ul class="list-disc pl-5">
                        <li>{{ __('Every client is unlinked on :new until it is linked there (Clients → Go-live matching).', ['new' => $pendingSwitch['name']]) }}</li>
                        <li>{{ __('Invoices and client links made so far stay with agreement :currentNumber, as history.', ['currentNumber' => $agreement?->agreement_number]) }}</li>
                        <li>{{ __('The token for agreement :currentNumber is cleared. Switching back needs that token again.', ['currentNumber' => $agreement?->agreement_number]) }}</li>
                    </ul>
                </div>
                <form id="switch-form" wire:submit="confirmSwitch" class="flex flex-col gap-4">
                    <x-ui.field :label="__('Type :number to switch to :name', ['number' => $pendingSwitch['number'], 'name' => $pendingSwitch['name']])" for="confirm-agreement-number" name="confirmAgreementNumber" required>
                        <x-ui.input id="confirm-agreement-number" wire:model="confirmAgreementNumber" inputmode="numeric" autocomplete="off" required :invalid="$errors->has('confirmAgreementNumber')" />
                    </x-ui.field>
                    @error('grantToken')
                        <p class="text-sm text-danger" role="alert">{{ $message }}</p>
                    @enderror
                </form>
            @else
                @if ($replacing)
                    <x-ui.alert variant="warning">{{ __('You are replacing the token for :name (agreement :number).', ['name' => $agreement->name, 'number' => $agreement->agreement_number]) }}</x-ui.alert>
                @endif
                <form id="connect-form" wire:submit="connect" class="flex flex-col gap-4">
                    <p class="text-base text-text-secondary">{{ __('Paste the agreement grant token from e-conomic. It is checked with e-conomic, stored encrypted and never shown again.') }}</p>
                    <x-ui.field :label="__('Agreement grant token')" for="grant-token" name="grantToken" required>
                        {{-- A secret, so type="password" (masked everywhere, not read aloud). It is not a login, so
                             password managers are told to leave it alone, and the hidden username names the
                             agreement rather than the user, so nothing offers to save it as their password. --}}
                        <input type="text" name="token-label" value="e-conomic agreement" autocomplete="off" class="hidden" readonly tabindex="-1" aria-hidden="true">
                        <x-ui.input id="grant-token" type="password" wire:model="grantToken" autocomplete="off" spellcheck="false" data-1p-ignore data-lpignore="true" data-bwignore required />
                    </x-ui.field>
                </form>
            @endif
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="closeConnect">{{ __('Cancel') }}</x-ui.button>
            @if ($pendingSwitch)
                <x-ui.button variant="danger" type="submit" form="switch-form" target="confirmSwitch" icon="arrows-right-left">{{ __('Switch company') }}</x-ui.button>
            @else
                <x-ui.button type="submit" form="connect-form" target="connect" icon="link">{{ $replacing ? __('Replace grant token') : __('Connect') }}</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="confirmDisconnect" :title="__('Disconnect e-conomic?')">
        <p class="text-base text-text-secondary">{{ __('The grant token is deleted. No drafts can be created until e-conomic is connected again.') }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('confirmDisconnect', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="danger" wire:click="disconnect">{{ __('Disconnect') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.password-confirmation id="economic-password-confirmation" />
</div>
