<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Actions\Account\UpdateLocale;
use App\Actions\Account\UpdatePassword;
use App\Actions\Account\UpdateProfile;
use App\Enums\Locale;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

final class Account extends Component
{
    use DispatchesToasts;

    /** Tab key => label translation key. */
    public const array TABS = [
        'profile' => 'Profile',
        'password' => 'Password',
        'language' => 'Language',
        'two-factor' => 'Two-factor authentication',
    ];

    #[Url]
    public string $tab = 'profile';

    public string $name = '';

    public string $email = '';

    public string $emailPassword = '';

    public string $currentPassword = '';

    public string $password = '';

    public string $passwordConfirmation = '';

    public string $locale = '';

    public function mount(): void
    {
        $user = $this->user();
        $this->name = $user->name;
        $this->email = $user->email;
        $this->locale = $user->locale->value;
        $this->normaliseTab();
    }

    public function updatedTab(): void
    {
        $this->normaliseTab();
    }

    public function saveProfile(UpdateProfile $updateProfile): void
    {
        try {
            $user = $updateProfile->handle($this->user(), [
                'name' => $this->name,
                'email' => $this->email,
                'current_password' => $this->emailPassword,
            ]);
        } finally {
            $this->reset('emailPassword');
        }

        $this->email = $user->email;
        unset($this->emailChanged);
        // The sidebar is persisted across navigation, so it learns the new name from this event.
        $this->dispatch('profile-updated', name: $user->name, initials: $user->initials());
        $this->toast(__('Profile saved.'));
    }

    public function savePassword(UpdatePassword $updatePassword): void
    {
        try {
            $updatePassword->handle($this->user(), [
                'current_password' => $this->currentPassword,
                'password' => $this->password,
                'password_confirmation' => $this->passwordConfirmation,
            ]);
        } finally {
            $this->reset('currentPassword', 'password', 'passwordConfirmation');
        }

        $this->toast(__('Password changed.'));
    }

    public function saveLocale(UpdateLocale $updateLocale): void
    {
        $locale = $updateLocale->handle($this->user(), $this->locale);

        // Reload so the whole page, including the sidebar, switches language.
        $this->redirectRoute('account', ['tab' => 'language'], navigate: false);
        session()->flash('status', __('Language saved.', locale: $locale->value));
    }

    #[Computed]
    public function emailChanged(): bool
    {
        return mb_strtolower(trim($this->email)) !== mb_strtolower($this->user()->email);
    }

    public function render(): View
    {
        return view('livewire.pages.account', [
            'locales' => Locale::cases(),
        ])->title(__('Account'));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function normaliseTab(): void
    {
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'profile';
    }
}
