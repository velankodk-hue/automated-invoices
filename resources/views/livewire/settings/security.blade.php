<x-ui.card class="max-w-2xl">
    <form wire:submit="save" class="flex flex-col gap-5">
        <x-ui.toggle
            wire:model="requireTwoFactorForAdmins"
            :label="__('Require two-factor for administrators')"
            :description="__('People who can manage users or settings (super admins included) must set up two-factor authentication before they can use the app.')"
        />
        <x-ui.field :label="__('Grace period (days)')" for="two-factor-grace-days" name="twoFactorGraceDays" :hint="__('How long a new administrator can use the app before two-factor is required, counted from when their account was created. 0 means straight away.')">
            <x-ui.input id="two-factor-grace-days" type="number" wire:model="twoFactorGraceDays" min="0" :max="$maxGraceDays" class="max-w-28 tabular-nums" required :invalid="$errors->has('twoFactorGraceDays')" />
        </x-ui.field>
        <div><x-ui.button type="submit" target="save">{{ __('Save') }}</x-ui.button></div>
    </form>

    <x-ui.password-confirmation id="security-password-confirmation" />
</x-ui.card>
