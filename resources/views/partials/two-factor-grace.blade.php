{{-- Reminder for administrators still inside their two-factor grace period (TwoFactorRequirement). --}}
@auth
    @inject('twoFactorRequirement', 'App\Support\TwoFactorRequirement')
    @php($graceUser = auth()->user())
    @if ($graceUser instanceof \App\Models\User && ! request()->routeIs('account') && $twoFactorRequirement->inGracePeriod($graceUser))
        <x-ui.alert variant="warning" :title="__('Set up two-factor authentication')">
            {{ __('Your role can manage users or settings, so two-factor is required. Set it up by :date; after that you can only open your account page until you do.', ['date' => \App\Support\Format::datetime($twoFactorRequirement->graceEndsAt($graceUser))]) }}
            <a href="{{ route('account', ['tab' => 'two-factor']) }}" wire:navigate class="font-semibold underline">{{ __('Set up two-factor') }}</a>
        </x-ui.alert>
    @endif
@endauth
