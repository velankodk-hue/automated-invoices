<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\Permission;
use App\Models\DanishPostcode;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Settings → Addresses → Postcodes: the Danish postcode list's size and when it was loaded.
 * Read-only: it changes only with geo:fetch-danish-postcodes and the seeder.
 */
final class DanishPostcodes extends Component
{
    public function mount(): void
    {
        $this->authorize(Permission::SettingsManage->value);
    }

    public function render(): View
    {
        $stats = DanishPostcode::query()
            ->selectRaw('count(*) as towns, count(distinct postcode) as postcodes, max(imported_at) as imported_at')
            ->toBase()
            ->first();

        $importedAt = $stats?->imported_at;

        return view('livewire.settings.danish-postcodes', [
            'towns' => $stats === null ? 0 : (int) $stats->towns,
            'postcodes' => $stats === null ? 0 : (int) $stats->postcodes,
            'importedAt' => is_string($importedAt) ? CarbonImmutable::parse($importedAt, 'UTC') : null,
        ]);
    }
}
