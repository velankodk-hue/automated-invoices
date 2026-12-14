<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Geo\SetAddressCountry;
use App\Enums\Tone;
use App\Models\AddressCountryCache;
use App\Models\ItemLocation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * The "Set country" dialog of Settings → Addresses (country cache and unresolved list). The
 * address is picked by its hash on the server, never sent from the browser as text.
 */
trait SetsAddressCountry
{
    use DispatchesToasts;

    public bool $showSetCountry = false;

    #[Locked]
    public string $countryAddressHash = '';

    #[Locked]
    public string $countryAddress = '';

    public string $countryCode = '';

    public function openSetCountry(string $hash): void
    {
        $this->authorize('manageAddressCountries');

        $address = ItemLocation::query()->where('address_hash', $hash)->value('address');
        $cached = AddressCountryCache::query()->where('address_hash', $hash)->first(['normalized_address', 'country_code']);
        $address = is_string($address) ? $address : $cached?->normalized_address;

        if ($address === null) {
            return;
        }

        $this->resetErrorBag();
        $this->countryAddressHash = $hash;
        $this->countryAddress = $address;
        $this->countryCode = $cached->country_code ?? '';
        $this->showSetCountry = true;
    }

    public function saveCountry(SetAddressCountry $setAddressCountry): void
    {
        $this->authorize('manageAddressCountries');

        if ($this->countryAddress === '') {
            $this->showSetCountry = false;

            return;
        }

        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $count = $setAddressCountry->handle($user, $this->countryAddress, $this->countryCode);

        $this->showSetCountry = false;
        $this->countryAddressHash = '';
        $this->countryAddress = '';
        $this->countryCode = '';
        $this->countryWasSet();
        $this->toast(trans_choice('Country saved. :count hire will be checked again.|Country saved. :count hires will be checked again.', $count, ['count' => $count]), Tone::Done);
    }

    /** Lets the component refresh its lists after a save. */
    abstract protected function countryWasSet(): void;
}
