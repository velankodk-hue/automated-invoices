<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * The customer group a customer created from the app joins (phase 7b). Group 1 exists in a new
 * e-conomic company; Settings → Invoicing defaults checks it.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('invoicing.customer_group_number', 1);
    }

    public function down(): void
    {
        $this->migrator->delete('invoicing.customer_group_number');
    }
};
