<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('security.require_two_factor_for_admins', true);
    }

    public function down(): void
    {
        $this->migrator->delete('security.require_two_factor_for_admins');
    }
};
