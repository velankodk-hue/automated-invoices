<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Phase 9: retention and redaction (client-questions A4, awaiting the accountant). Redaction
 * starts off because it can't be undone.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('retention.api_logs_enabled', true);
        $this->migrator->add('retention.api_logs_days', 180);
        $this->migrator->add('retention.failed_jobs_enabled', true);
        $this->migrator->add('retention.failed_jobs_days', 30);
        $this->migrator->add('retention.notifications_enabled', true);
        $this->migrator->add('retention.notifications_days', 90);
        $this->migrator->add('retention.redaction_enabled', false);
        $this->migrator->add('retention.redaction_after_months', 24);
    }

    public function down(): void
    {
        foreach (['api_logs_enabled', 'api_logs_days', 'failed_jobs_enabled', 'failed_jobs_days', 'notifications_enabled', 'notifications_days', 'redaction_enabled', 'redaction_after_months'] as $name) {
            $this->migrator->delete('retention.'.$name);
        }
    }
};
