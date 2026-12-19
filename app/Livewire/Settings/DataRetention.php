<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Retention\RedactPersonalData;
use App\Actions\Retention\UpdateRetentionSettings;
use App\Enums\Permission;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\User;
use App\Settings\RetentionSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Settings → Data retention: how long logs, failed jobs and notifications are kept, and when
 * personal data in source payloads is redacted. Switching redaction on needs the password.
 */
final class DataRetention extends Component
{
    use ConfirmsPassword;
    use DispatchesToasts;

    public bool $apiLogsEnabled = true;

    /** Strings, so clearing a number field is a validation error rather than a type error. */
    public string $apiLogsDays = '180';

    public bool $failedJobsEnabled = true;

    public string $failedJobsDays = '30';

    public bool $notificationsEnabled = true;

    public string $notificationsDays = '90';

    public bool $redactionEnabled = false;

    public string $redactionAfterMonths = '24';

    public function mount(RetentionSettings $settings): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $this->fillFrom($settings);
    }

    public function save(UpdateRetentionSettings $update): void
    {
        $this->resetErrorBag();
        $values = $this->values();

        if ($update->turnsRedactionOn($values) && ! $this->confirmPasswordThen(__FUNCTION__)) {
            return;
        }

        $update->handle($this->user(), $values);
        $this->fillFrom(app(RetentionSettings::class));
        unset($this->redactionPreview);

        $this->toast(__('Data retention settings saved.'));
    }

    /**
     * What a redaction run would change now, with the saved setting.
     *
     * @return array{raw_records: int, billable_items: int}
     */
    #[Computed]
    public function redactionPreview(): array
    {
        $result = app(RedactPersonalData::class)->handle(dryRun: true);

        return ['raw_records' => $result['raw_records'], 'billable_items' => $result['billable_items']];
    }

    public function render(): View
    {
        return view('livewire.settings.data-retention', ['ranges' => UpdateRetentionSettings::RANGES]);
    }

    /**
     * @return list<string>
     */
    protected function passwordProtectedMethods(): array
    {
        return ['save'];
    }

    /**
     * Form fields under the names the action validates, so its errors land on the right field.
     *
     * @return array<string, bool|string>
     */
    private function values(): array
    {
        return [
            'api_logs_enabled' => $this->apiLogsEnabled,
            'api_logs_days' => $this->apiLogsDays,
            'failed_jobs_enabled' => $this->failedJobsEnabled,
            'failed_jobs_days' => $this->failedJobsDays,
            'notifications_enabled' => $this->notificationsEnabled,
            'notifications_days' => $this->notificationsDays,
            'redaction_enabled' => $this->redactionEnabled,
            'redaction_after_months' => $this->redactionAfterMonths,
        ];
    }

    private function fillFrom(RetentionSettings $settings): void
    {
        $this->apiLogsEnabled = $settings->api_logs_enabled;
        $this->apiLogsDays = (string) $settings->api_logs_days;
        $this->failedJobsEnabled = $settings->failed_jobs_enabled;
        $this->failedJobsDays = (string) $settings->failed_jobs_days;
        $this->notificationsEnabled = $settings->notifications_enabled;
        $this->notificationsDays = (string) $settings->notifications_days;
        $this->redactionEnabled = $settings->redaction_enabled;
        $this->redactionAfterMonths = (string) $settings->redaction_after_months;
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
