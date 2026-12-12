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
                    <x-ui.button variant="danger" icon="link-slash" wire:click="$set('confirmDisconnect', true)">{{ __('Disconnect') }}</x-ui.button>
                @else
                    <x-ui.button icon="link" wire:click="openConnect">{{ __('Connect') }}</x-ui.button>
                @endif
            </div>
        </div>

        @if ($agreement)
            <dl class="mt-5 grid grid-cols-[auto_1fr] gap-x-8 gap-y-2 text-sm">
                <dt class="text-text-muted">{{ __('Agreement number') }}</dt>
                <dd class="tabular-nums">{{ $agreement->agreement_number }}</dd>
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

        @if ($agreement?->last_error)
            <x-ui.alert variant="danger" :title="__('Last error')" class="mt-4">{{ $agreement->last_error }}</x-ui.alert>
        @endif

        @if ($usesEnvFallback)
            <x-ui.alert variant="info" class="mt-4">{{ __('No agreement is stored yet, so this local environment uses ECONOMIC_AGREEMENT_GRANT_TOKEN from .env. Connect to store a token.') }}</x-ui.alert>
        @endif
    </x-ui.card>

    <x-ui.modal wire:model="showConnect" :title="$agreement?->grant_token !== null ? __('Replace grant token') : __('Connect e-conomic')">
        <form id="connect-form" wire:submit="connect" class="flex flex-col gap-4">
            <p class="text-base text-text-secondary">{{ __('Paste the agreement grant token from e-conomic. It is checked with e-conomic, stored encrypted and never shown again.') }}</p>
            <x-ui.field :label="__('Agreement grant token')" for="grant-token" name="grantToken" required>
                <x-ui.input id="grant-token" type="password" wire:model="grantToken" autocomplete="off" spellcheck="false" required />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showConnect', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="connect-form" target="connect" icon="link">{{ __('Connect') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="confirmDisconnect" :title="__('Disconnect e-conomic?')">
        <p class="text-base text-text-secondary">{{ __('The grant token is deleted. No drafts can be created until e-conomic is connected again.') }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('confirmDisconnect', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="danger" wire:click="disconnect">{{ __('Disconnect') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
