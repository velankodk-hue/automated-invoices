<div class="flex flex-col gap-4">
    @if ($required && ! $enabled && $graceEndsAt)
        <x-ui.alert variant="warning" :title="__('Set up two-factor authentication')">
            {{ __('Your role can manage users or settings, so two-factor is required. Set it up by :date; after that you can only open your account page until you do.', ['date' => \App\Support\Format::datetime($graceEndsAt)]) }}
        </x-ui.alert>
    @elseif ($required && ! $enabled)
        <x-ui.alert variant="warning" :title="__('Set up two-factor to continue')">
            {{ __('Your role can manage users or settings, so two-factor authentication is required before you can use the rest of the app.') }}
        </x-ui.alert>
    @endif

    @if (! $this->passwordConfirmed())
        <x-ui.card>
            <form wire:submit="submitPassword" class="flex flex-col gap-4">
                <x-ui.username-field />
                <p class="text-base text-text-secondary">
                    {{ $enabled ? __('Two-factor authentication is on.') : __('Two-factor authentication is off.') }}
                    {{ __('Confirm your password to change it.') }}
                </p>
                <x-ui.field :label="__('Password')" for="confirm-password" name="confirm_password">
                    <x-ui.input id="confirm-password" type="password" wire:model="confirmPassword" autocomplete="current-password" required :invalid="$errors->has('confirm_password') || $errors->has('current_password')" />
                </x-ui.field>
                @error('current_password')
                    <p class="text-sm text-danger" role="alert">{{ $message }}</p>
                @enderror
                <div><x-ui.button type="submit" target="submitPassword">{{ __('Confirm password') }}</x-ui.button></div>
            </form>
        </x-ui.card>
    @elseif ($pending)
        <x-ui.card>
            <div class="flex flex-col gap-5">
                <div>
                    <x-ui.section-heading>{{ __('1. Scan the QR code') }}</x-ui.section-heading>
                    <p class="mt-2 text-base text-text-secondary">{{ __('Use an authenticator app such as 1Password, Google Authenticator or Microsoft Authenticator.') }}</p>
                </div>
                <div class="flex flex-wrap items-start gap-6">
                    {{-- The SVG comes from Fortify and is drawn on a white tile, as authenticator apps expect. --}}
                    <div class="rounded-control border border-border bg-white p-3" role="img" aria-label="{{ __('QR code for your authenticator app') }}">{!! $user->twoFactorQrCodeSvg() !!}</div>
                    <div class="flex min-w-0 flex-col gap-1.5">
                        <span class="text-sm text-text-muted">{{ __("Can't scan it? Enter this setup key:") }}</span>
                        <code class="rounded-chip bg-surface-muted px-2 py-1 font-mono text-sm break-all text-text">{{ decrypt($user->two_factor_secret) }}</code>
                    </div>
                </div>
                <form wire:submit="confirm" class="flex flex-col gap-4">
                    <x-ui.username-field />
                    <x-ui.section-heading>{{ __('2. Enter the 6-digit code') }}</x-ui.section-heading>
                    <x-ui.field :label="__('Code')" for="two-factor-code" name="code">
                        <x-ui.input id="two-factor-code" wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" class="max-w-40 font-mono tracking-label" required :invalid="$errors->has('code')" />
                    </x-ui.field>
                    <div class="flex gap-3">
                        <x-ui.button type="submit" target="confirm">{{ __('Turn on two-factor') }}</x-ui.button>
                        <x-ui.button variant="ghost" wire:click="disable">{{ __('Cancel') }}</x-ui.button>
                    </div>
                </form>
            </div>
        </x-ui.card>
    @elseif ($enabled)
        <x-ui.card>
            <div class="flex flex-col gap-4">
                <div class="flex items-center gap-3">
                    <x-ui.status-pill status="done" size="md">{{ __('On') }}</x-ui.status-pill>
                    <p class="text-base text-text-secondary">{{ __('You enter a code from your authenticator app when you log in.') }}</p>
                </div>

                @if ($recoveryCodes !== [])
                    <div class="flex flex-col gap-3 rounded-control border border-attention-border bg-attention-panel p-4">
                        <p class="text-sm font-medium text-attention-title">{{ __('Save these recovery codes now. Each works once if you lose your phone. They are not shown again.') }}</p>
                        <ul id="recovery-codes" class="grid grid-cols-2 gap-x-6 gap-y-1 font-mono text-sm text-text">
                            @foreach ($recoveryCodes as $recoveryCode)
                                <li wire:key="code-{{ $loop->index }}">{{ $recoveryCode }}</li>
                            @endforeach
                        </ul>
                        <div>
                            <x-ui.copy-button target="recovery-codes" :failed="__('Couldn\'t copy, select the codes manually')">{{ __('Copy codes') }}</x-ui.copy-button>
                        </div>
                    </div>
                @endif

                <div class="flex flex-wrap gap-3">
                    <x-ui.button variant="secondary" icon="arrow-path" wire:click="regenerate">{{ __('New recovery codes') }}</x-ui.button>
                    @unless ($required)
                        <x-ui.button variant="danger" wire:click="$set('confirmDisable', true)">{{ __('Turn off two-factor') }}</x-ui.button>
                    @endunless
                </div>
            </div>
        </x-ui.card>
    @else
        <x-ui.card>
            <div class="flex flex-col gap-4">
                <p class="text-base text-text-secondary">{{ __('Add a second step to your login: a 6-digit code from an authenticator app on your phone.') }}</p>
                <div><x-ui.button icon="shield-check" wire:click="enable">{{ __('Set up two-factor') }}</x-ui.button></div>
            </div>
        </x-ui.card>
    @endif

    @unless ($required)
    <x-ui.modal wire:model="confirmDisable" :title="__('Turn off two-factor?')">
        <p class="text-base text-text-secondary">{{ __('Your account will only be protected by your password.') }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('confirmDisable', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="danger" wire:click="disable">{{ __('Turn off two-factor') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
    @endunless
</div>
