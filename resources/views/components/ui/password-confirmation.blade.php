{{--
    Password step-up modal for components using App\Livewire\Concerns\ConfirmsPassword.
    Rendered once per component; opened by confirmPasswordThen().
    Props:
      id  form id, unique on the page (default password-confirmation)
--}}
@props(['id' => 'password-confirmation'])
<x-ui.modal wire:model="showPasswordConfirmation" :title="__('Confirm your password')">
    <form id="{{ $id }}" wire:submit="submitPasswordConfirmation" class="flex flex-col gap-4">
        <x-ui.username-field />
        <p class="text-base text-text-secondary">{{ __('Confirm your password to continue. You won\'t be asked again for the next few hours.') }}</p>
        <x-ui.field :label="__('Password')" :for="$id.'-input'" name="confirm_password">
            <x-ui.input :id="$id.'-input'" type="password" wire:model="confirmablePassword" autocomplete="current-password" required :invalid="$errors->has('confirm_password') || $errors->has('current_password')" />
        </x-ui.field>
        @error('current_password')
            <p class="text-sm text-danger" role="alert">{{ $message }}</p>
        @enderror
    </form>
    <x-slot:footer>
        <x-ui.button variant="secondary" wire:click="cancelPasswordConfirmation">{{ __('Cancel') }}</x-ui.button>
        <x-ui.button type="submit" :form="$id" target="submitPasswordConfirmation">{{ __('Confirm password') }}</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
