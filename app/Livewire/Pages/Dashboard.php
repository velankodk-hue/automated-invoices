<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Actions\Dashboard\LoadDashboard;
use App\Actions\Operations\CheckSystemHealth;
use App\Enums\BlockerType;
use App\Enums\Permission;
use App\Models\EconomicAgreement;
use App\Models\TaskRun;
use App\Models\User;
use App\Services\Invoicing\EconomicInvoiceIndex;
use App\Services\Operations\Data\DashboardData;
use App\Services\Operations\Data\SystemHealth;
use App\Settings\InvoicingSettings;
use App\Support\Format;
use App\Support\Operations\TaskRuns;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * What needs a person today (spec §3.1): tile counts, the last import per source, the
 * reader's own blockers and, for administrators, the system's health. Cached briefly; never
 * calls e-conomic.
 */
final class Dashboard extends Component
{
    #[Computed]
    public function data(): DashboardData
    {
        return app(LoadDashboard::class)->handle();
    }

    /**
     * Blocker types the reader can fix, with how many hires each blocks, in the sheet's order.
     *
     * @return list<array{type: BlockerType, hires: int}>
     */
    #[Computed]
    public function yourBlockers(): array
    {
        if (! $this->showsHires()) {
            return [];
        }

        $actor = $this->actor();
        $counts = $this->data()->blockerCounts;

        $types = array_filter(BlockerType::cases(), static fn (BlockerType $type): bool => ($counts[$type->value] ?? 0) > 0 && $type->canBeFixedBy($actor));
        usort($types, static fn (BlockerType $a, BlockerType $b): int => $a->severity() <=> $b->severity());

        return array_map(static fn (BlockerType $type): array => ['type' => $type, 'hires' => $counts[$type->value]], $types);
    }

    /** The tiles, imports and blockers are hire data: items.view. */
    #[Computed]
    public function showsHires(): bool
    {
        return Gate::allows(Permission::ItemsView->value);
    }

    #[Computed]
    public function showsSystemHealth(): bool
    {
        return Gate::allows(Permission::SettingsManage->value);
    }

    #[Computed]
    public function health(): ?SystemHealth
    {
        return $this->showsSystemHealth() ? app(CheckSystemHealth::class)->handle() : null;
    }

    /**
     * @return Collection<string, TaskRun>
     */
    #[Computed]
    public function taskRuns(): Collection
    {
        return $this->showsSystemHealth() ? TaskRuns::all() : new Collection;
    }

    /**
     * The duplicate-check index's last run and the currency refresh, from what they stored.
     *
     * @return array{index_finished_at: CarbonImmutable|null, index_count: int|null, index_seconds: int|null, index_running: bool, currencies_refreshed_at: CarbonImmutable|null}
     */
    #[Computed]
    public function economicJobs(): array
    {
        $agreement = $this->showsSystemHealth() ? EconomicAgreement::current() : null;
        $state = $agreement instanceof EconomicAgreement ? app(EconomicInvoiceIndex::class)->state($agreement) : null;
        $finished = $state['finished_at'] ?? null;

        return [
            'index_finished_at' => $finished === null ? null : CarbonImmutable::parse($finished),
            'index_count' => $state['last_count'] ?? null,
            'index_seconds' => $state['last_seconds'] ?? null,
            'index_running' => $state['running'] ?? false,
            'currencies_refreshed_at' => $agreement?->currencies_refreshed_at,
        ];
    }

    public function draftsPaused(): bool
    {
        return ! app(InvoicingSettings::class)->auto_create_drafts;
    }

    public function canViewInvoices(): bool
    {
        return Gate::allows(Permission::InvoicesView->value);
    }

    /** "Drafts created today" on the Invoices screen: today's Copenhagen date as its range. */
    public function todayInvoicesUrl(): string
    {
        $today = CarbonImmutable::now(Format::displayTimezone())->toDateString();

        return route('invoices', ['tab' => 'draft', 'from' => $today, 'to' => $today]);
    }

    public static function age(?int $seconds): string
    {
        if ($seconds === null) {
            return __('never');
        }

        return match (true) {
            $seconds < 120 => __(':count seconds ago', ['count' => $seconds]),
            $seconds < 7200 => __(':count minutes ago', ['count' => intdiv($seconds, 60)]),
            default => __(':count hours ago', ['count' => intdiv($seconds, 3600)]),
        };
    }

    /** A task run's result field, named for people. */
    public static function resultLabel(string $name): string
    {
        return match ($name) {
            'hires' => __('hires'),
            'chunks' => __('chunks'),
            'opened' => __('opened'),
            'reminded' => __('reminded'),
            'resolved' => __('resolved'),
            'notified' => __('notified'),
            'failed' => __('conditions not checked'),
            'disk' => __('disk'),
            'api_logs' => __('API logs'),
            'failed_jobs' => __('failed jobs'),
            'notifications' => __('notifications'),
            'raw_records' => __('raw records'),
            'billable_items' => __('hires'),
            'enabled' => __('switched on'),
            default => $name,
        };
    }

    public function render(): View
    {
        return view('livewire.pages.dashboard')->title(__('Dashboard'));
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
