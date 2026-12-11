<x-ui.card class="max-w-2xl">
    <form wire:submit="save" class="flex flex-col gap-5">
        <x-ui.toggle
            wire:model="requireTwoFactorForAdmins"
            :label="__('Require two-factor for administrators')"
            :description="__('People who can manage users or settings (super admins included) must set up two-factor authentication before they can use the app.')"
        />
        <div><x-ui.button type="submit" target="save">{{ __('Save') }}</x-ui.button></div>
    </form>
</x-ui.card>
