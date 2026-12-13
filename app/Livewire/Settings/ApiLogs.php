<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\ApiService;
use App\Enums\Permission;
use App\Enums\Tone;
use App\Livewire\Concerns\FiltersByDisplayDate;
use App\Models\ApiLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

/**
 * Settings → Logs: the API log. Bodies are stored sanitised (no tokens) by the API logger.
 */
final class ApiLogs extends Component
{
    use FiltersByDisplayDate;

    /** Shown at most, newest first; narrow the filters to look further back. */
    public const int LIMIT = 200;

    /** Status filter key => label translation key. */
    public const array OUTCOMES = [
        'all' => 'All',
        'success' => 'Success',
        'client' => 'Client errors',
        'server' => 'Server errors',
        'failed' => 'No response',
    ];

    #[Url(as: 'service', except: '')]
    public string $serviceFilter = '';

    #[Url(as: 'outcome', except: 'all')]
    public string $outcomeFilter = 'all';

    #[Url(as: 'from', except: '')]
    public string $from = '';

    #[Url(as: 'to', except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $search = '';

    /** Set from an Activity entry's "View API calls": the calls of that one request. */
    #[Url(as: 'correlation', except: '')]
    public string $correlationFilter = '';

    #[Url(as: 'log')]
    public ?int $selectedLogId = null;

    public bool $showSheet = false;

    public function mount(): void
    {
        $this->authorize(Permission::SettingsManage->value);

        $this->outcomeFilter = array_key_exists($this->outcomeFilter, self::OUTCOMES) ? $this->outcomeFilter : 'all';
        $this->serviceFilter = ApiService::tryFrom($this->serviceFilter) instanceof ApiService ? $this->serviceFilter : '';
        $this->correlationFilter = Str::isUuid($this->correlationFilter) ? $this->correlationFilter : '';

        if ($this->selectedLogId !== null) {
            $this->openLog($this->selectedLogId);
        }
    }

    public function openLog(int $logId): void
    {
        $this->authorize(Permission::SettingsManage->value);

        if (! ApiLog::query()->whereKey($logId)->exists()) {
            $this->closeSheet();

            return;
        }

        $this->selectedLogId = $logId;
        $this->showSheet = true;
        unset($this->selectedLog, $this->relatedActivityId);
    }

    public function updatedShowSheet(bool $open): void
    {
        if (! $open) {
            $this->closeSheet();
        }
    }

    /**
     * @return Collection<int, ApiLog>
     */
    #[Computed]
    public function logs(): Collection
    {
        $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->search));

        return ApiLog::query()
            ->select(['id', 'service', 'method', 'endpoint', 'status_code', 'duration_ms', 'error', 'user_id', 'created_at'])
            ->with('user:id,name')
            ->when(Str::isUuid($this->correlationFilter), fn (Builder $query) => $query->where('correlation_id', $this->correlationFilter))
            ->when(ApiService::tryFrom($this->serviceFilter), fn (Builder $query, ApiService $service) => $query->where('service', $service))
            ->when($this->outcomeFilter === 'success', fn (Builder $query) => $query->whereBetween('status_code', [200, 399]))
            ->when($this->outcomeFilter === 'client', fn (Builder $query) => $query->whereBetween('status_code', [400, 499]))
            ->when($this->outcomeFilter === 'server', fn (Builder $query) => $query->where('status_code', '>=', 500))
            ->when($this->outcomeFilter === 'failed', fn (Builder $query) => $query->whereNull('status_code'))
            ->when($this->startOfDisplayDay($this->from), fn (Builder $query, CarbonImmutable $from) => $query->where('created_at', '>=', $from))
            ->when($this->startOfDisplayDay($this->to), fn (Builder $query, CarbonImmutable $to) => $query->where('created_at', '<', $to->addDay()))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('endpoint', "%{$search}%")
                ->orWhere('correlation_id', $search)
                ->orWhere('remote_log_id', $search)))
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();
    }

    #[Computed]
    public function selectedLog(): ?ApiLog
    {
        return $this->selectedLogId === null ? null : ApiLog::query()->with('user:id,name')->find($this->selectedLogId);
    }

    /**
     * The audit entry recorded by the same request as the selected call, if any.
     */
    #[Computed]
    public function relatedActivityId(): ?int
    {
        $correlationId = $this->selectedLog()?->correlation_id;

        if ($correlationId === null) {
            return null;
        }

        $id = Activity::query()
            ->where('log_name', ActivityLog::LOG_NAME)
            ->where('properties->correlation_id', $correlationId)
            ->latest('id')
            ->value('id');

        return is_int($id) ? $id : null;
    }

    public static function toneFor(?int $status): Tone
    {
        return match (true) {
            $status === null, $status >= 500 => Tone::Danger,
            $status >= 400 => Tone::Attention,
            default => Tone::Done,
        };
    }

    public function render(): View
    {
        // Every filter change re-renders: a revoked permission stops the next one.
        $this->authorize(Permission::SettingsManage->value);

        return view('livewire.settings.api-logs', [
            'outcomes' => self::OUTCOMES,
            'services' => collect(ApiService::cases())->mapWithKeys(fn (ApiService $service): array => [$service->value => $service->label()])->all(),
        ]);
    }

    private function closeSheet(): void
    {
        $this->showSheet = false;
        $this->selectedLogId = null;
        unset($this->selectedLog, $this->relatedActivityId);
    }
}
