<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('security.two_factor_grace_days', 7);
    }

    public function down(): void
    {
        $this->migrator->delete('security.two_factor_grace_days');
    }
};
