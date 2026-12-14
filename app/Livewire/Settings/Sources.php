<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Ingest\CreateIngestToken;
use App\Actions\Ingest\RevokeIngestToken;
use App\Actions\Ingest\UpdateSource;
use App\Enums\Permission;
use App\Ingestion\SourceRegistry;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\Source;
use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Settings → Sources: each import source's settings and its MCP tokens. Moving the
 * cut-over date earlier warns first; that, deactivating and creating or revoking a token
 * need a recent password confirmation and are audited.
 */
final class Sources extends Component
{
    use ConfirmsPassword;
    use DispatchesToasts;

    #[Url(as: 'source')]
    public string $sourceKey = '';

    public bool $isActive = true;

    public string $defaultCurrency = '';

    /** @var list<string> */
    public array $importableStatuses = [];

    public string $importWindowDays = '';

    public string $cutOverDate = '';

    public string $duplicateCheckUntil = '';

    public bool $showEarlierCutOverWarning = false;

    /** Set only by acknowledging the warning; any change to the date clears it. */
    #[Locked]
    public bool $earlierCutOverAcknowledged = false;

    public bool $showCreateToken = false;

    public string $tokenName = '';

    public string $tokenDays = '';

    public bool $showNewToken = false;

    /** The new token's plain text, held only until its modal closes. */
    #[Locked]
    public ?string $newToken = null;

    #[Locked]
    public ?int $revokeTokenId = null;

    public bool $showRevokeToken = false;

    public function mount(): void
    {
        $this->authorize(Permission::SourcesManage->value);
        $this->loadSource();
    }

    public function updatedSourceKey(): void
    {
        $this->authorize(Permission::SourcesManage->value);
        $this->resetErrorBag();
        $this->loadSource();
    }

    public function updatedCutOverDate(): void
    {
        $this->earlierCutOverAcknowledged = false;
    }

    /**
     * "1st of this month" / "1st of next month", in the display time zone.
     */
    public function setCutOver(string $which): void
    {
        $first = CarbonImmutable::now(Format::displayTimezone())->startOfMonth();
        $this->cutOverDate = ($which === 'next' ? $first->addMonth() : $first)->toDateString();
        $this->earlierCutOverAcknowledged = false;
    }

    public function save(UpdateSource $updateSource): void
    {
        $this->authorize(Permission::SourcesManage->value);
        $this->resetErrorBag();
        $source = $this->source();
        $earlier = UpdateSource::movesCutOverEarlier($source, $this->cutOverDate);

        if ($earlier && ! $this->earlierCutOverAcknowledged) {
            $this->showEarlierCutOverWarning = true;

            return;
        }

        $sensitive = $earlier || ($source->is_active && ! $this->isActive);

        if ($sensitive && ! $this->confirmPasswordThen(__FUNCTION__)) {
            return;
        }

        if ($sensitive) {
            $this->ensurePasswordConfirmed();
        }

        $updateSource->handle($this->actor(), $source, [
            'is_active' => $this->isActive,
            'default_currency' => strtoupper(trim($this->defaultCurrency)),
            'importable_statuses' => $this->importableStatuses,
            'import_window_days' => trim($this->importWindowDays),
            'cut_over_date' => $this->cutOverDate,
            'duplicate_check_until' => $this->duplicateCheckUntil === '' ? null : $this->duplicateCheckUntil,
        ], confirmEarlierCutOver: $earlier);

        $this->earlierCutOverAcknowledged = false;
        unset($this->sources);
        $this->loadSource();
        $this->toast(__('Source settings saved.'));
    }

    public function acknowledgeEarlierCutOver(UpdateSource $updateSource): void
    {
        $this->authorize(Permission::SourcesManage->value);
        $this->showEarlierCutOverWarning = false;
        $this->earlierCutOverAcknowledged = true;

        $this->save($updateSource);
    }

    public function openCreateToken(): void
    {
        $this->authorize(Permission::SourcesManage->value);

        if (! $this->confirmPasswordThen(__FUNCTION__)) {
            return;
        }

        $this->resetErrorBag();
        $this->tokenName = __('Scheduled task');
        $this->tokenDays = (string) CreateIngestToken::DEFAULT_DAYS;
        $this->showCreateToken = true;
    }

    public function createToken(CreateIngestToken $createIngestToken): void
    {
        $this->authorize(Permission::SourcesManage->value);
        $this->ensurePasswordConfirmed();

        $days = trim($this->tokenDays);

        if (preg_match('/^\d{1,4}$/', $days) !== 1) {
            throw ValidationException::withMessages(['days' => __('Enter a whole number of days.')]);
        }

        $this->newToken = $createIngestToken->handle($this->actor(), $this->source(), $this->tokenName, (int) $days);
        $this->showCreateToken = false;
        $this->showNewToken = true;
        unset($this->tokens);
    }

    /**
     * The token is shown once: closing the modal forgets it.
     */
    public function closeNewToken(): void
    {
        $this->newToken = null;
        $this->showNewToken = false;
    }

    public function updatedShowNewToken(bool $open): void
    {
        if (! $open) {
            $this->closeNewToken();
        }
    }

    public function askRevoke(int $tokenId): void
    {
        $this->authorize(Permission::SourcesManage->value);
        $this->revokeTokenId = $tokenId;

        if (! $this->confirmPasswordThen('openRevoke')) {
            return;
        }

        $this->openRevoke();
    }

    public function openRevoke(): void
    {
        $this->authorize(Permission::SourcesManage->value);
        $this->showRevokeToken = $this->revokeTokenId !== null;
    }

    public function revoke(RevokeIngestToken $revokeIngestToken): void
    {
        $this->authorize(Permission::SourcesManage->value);
        $this->ensurePasswordConfirmed();

        if ($this->revokeTokenId !== null) {
            $revokeIngestToken->handle($this->actor(), $this->source(), $this->revokeTokenId);
        }

        $this->revokeTokenId = null;
        $this->showRevokeToken = false;
        unset($this->tokens);
        $this->toast(__('Token revoked.'));
    }

    /**
     * @return Collection<int, Source>
     */
    #[Computed]
    public function sources(): Collection
    {
        return Source::query()->orderBy('name')->get();
    }

    /**
     * The selected source; null only before any source has been seeded.
     */
    #[Computed]
    public function selected(): ?Source
    {
        return $this->sources()->firstWhere('key', $this->sourceKey) ?? $this->sources()->first();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function knownStatuses(): array
    {
        $known = app(SourceRegistry::class)->statusesFor($this->source());

        // Statuses saved earlier stay listed, so unticking them stays possible.
        return array_values(array_unique([...$known, ...$this->source()->importable_statuses]));
    }

    /**
     * The source's tokens, newest first; never the token hash.
     *
     * @return Collection<int, PersonalAccessToken>
     */
    #[Computed]
    public function tokens(): Collection
    {
        return PersonalAccessToken::query()
            ->where('tokenable_type', (new User)->getMorphClass())
            ->whereIn('tokenable_id', User::query()->where('service_source_id', $this->source()->id)->select('id'))
            ->latest('id')
            ->get(['id', 'name', 'abilities', 'last_used_at', 'expires_at', 'created_at']);
    }

    public function render(): View
    {
        return view('livewire.settings.sources');
    }

    /**
     * @return list<string>
     */
    protected function passwordProtectedMethods(): array
    {
        return ['save', 'openCreateToken', 'openRevoke'];
    }

    private function source(): Source
    {
        $source = $this->selected();
        abort_unless($source instanceof Source, 404);

        return $source;
    }

    private function loadSource(): void
    {
        unset($this->selected, $this->tokens, $this->knownStatuses);
        $source = $this->selected();

        if (! $source instanceof Source) {
            return;
        }

        $this->sourceKey = $source->key;
        $this->isActive = $source->is_active;
        $this->defaultCurrency = $source->default_currency;
        $this->importableStatuses = $source->importable_statuses;
        $this->importWindowDays = (string) $source->import_window_days;
        $this->cutOverDate = $source->cut_over_date?->toDateString() ?? '';
        $this->duplicateCheckUntil = $source->duplicate_check_until?->toDateString() ?? '';
        $this->earlierCutOverAcknowledged = false;
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
