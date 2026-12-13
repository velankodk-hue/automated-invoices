<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Livewire\Concerns\FiltersByDisplayDate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

/**
 * Settings → Logs → Activity: the audit log (logins, invites, roles, two-factor, security
 * and e-conomic changes). Entries that called e-conomic link to their API calls.
 */
final class ActivityLog extends Component
{
    use FiltersByDisplayDate;

    /** Shown at most, newest first; narrow the filters to look further back. */
    public const int LIMIT = 200;

    /** The activity log name Audit::record() writes to. */
    public const string LOG_NAME = 'security';

    #[Url(as: 'activity_user', except: '')]
    public string $userFilter = '';

    #[Url(as: 'activity_event', except: '')]
    public string $eventFilter = '';

    #[Url(as: 'activity_from', except: '')]
    public string $from = '';

    #[Url(as: 'activity_to', except: '')]
    public string $to = '';

    #[Url(as: 'entry')]
    public ?int $selectedEntryId = null;

    public bool $showSheet = false;

    public function mount(): void
    {
        $this->authorize(Permission::SettingsManage->value);

        $this->eventFilter = AuditEvent::tryFrom($this->eventFilter) instanceof AuditEvent ? $this->eventFilter : '';
        $this->userFilter = ctype_digit($this->userFilter) ? $this->userFilter : '';

        if ($this->selectedEntryId !== null) {
            $this->openEntry($this->selectedEntryId);
        }
    }

    public function openEntry(int $entryId): void
    {
        $this->authorize(Permission::SettingsManage->value);

        if (! $this->query()->whereKey($entryId)->exists()) {
            $this->closeSheet();

            return;
        }

        $this->selectedEntryId = $entryId;
        $this->showSheet = true;
        unset($this->selectedEntry);
    }

    public function updatedShowSheet(bool $open): void
    {
        if (! $open) {
            $this->closeSheet();
        }
    }

    /**
     * @return Collection<int, Activity>
     */
    #[Computed]
    public function entries(): Collection
    {
        $user = new User;

        return $this->query()
            ->with(['causer', 'subject'])
            ->when(ctype_digit($this->userFilter), fn (Builder $query) => $query
                ->where('causer_type', $user->getMorphClass())
                ->where('causer_id', (int) $this->userFilter))
            ->when(AuditEvent::tryFrom($this->eventFilter), fn (Builder $query, AuditEvent $event) => $query->where('event', $event->value))
            ->when($this->startOfDisplayDay($this->from), fn (Builder $query, CarbonImmutable $from) => $query->where('created_at', '>=', $from))
            ->when($this->startOfDisplayDay($this->to), fn (Builder $query, CarbonImmutable $to) => $query->where('created_at', '<', $to->addDay()))
            ->latest('created_at')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();
    }

    #[Computed]
    public function selectedEntry(): ?Activity
    {
        return $this->selectedEntryId === null ? null : $this->query()->with(['causer', 'subject'])->find($this->selectedEntryId);
    }

    public function render(): View
    {
        // Every filter change re-renders: a revoked permission stops the next one.
        $this->authorize(Permission::SettingsManage->value);

        return view('livewire.settings.activity-log', [
            'events' => collect(AuditEvent::cases())->mapWithKeys(fn (AuditEvent $event): array => [$event->value => $event->label()])->sort()->all(),
            'users' => User::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    /**
     * @return Builder<Activity>
     */
    private function query(): Builder
    {
        return Activity::query()->where('log_name', self::LOG_NAME);
    }

    private function closeSheet(): void
    {
        $this->showSheet = false;
        $this->selectedEntryId = null;
        unset($this->selectedEntry);
    }
}
