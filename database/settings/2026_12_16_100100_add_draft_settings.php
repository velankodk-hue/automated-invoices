<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Phase 8: the safety switch for creating drafts automatically (off until someone turns it on
 * in Settings → Invoicing defaults) and the template for the draft's heading.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('invoicing.auto_create_drafts', false);
        $this->migrator->add('invoicing.heading_template', 'Hire {hire_ref}');
    }

    public function down(): void
    {
        $this->migrator->delete('invoicing.auto_create_drafts');
        $this->migrator->delete('invoicing.heading_template');
    }
};
