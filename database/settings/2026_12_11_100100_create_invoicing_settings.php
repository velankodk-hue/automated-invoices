<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    /** @var array<string, int|string|bool|null> */
    private const array DEFAULTS = [
        'default_layout_number' => null,
        'default_payment_terms_number' => null,
        'default_vat_zone_number' => null,
        'product_international' => '1002',
        'product_domestic' => '1008',
        'product_merchant_charge' => '1007',
        'merchant_charge_rate_bps' => 400,
        'adhoc_customer_number' => 111,
        'auto_link_customers' => true,
        'missed_run_alert_hours' => 26,
    ];

    public function up(): void
    {
        foreach (self::DEFAULTS as $name => $value) {
            $this->migrator->add('invoicing.'.$name, $value);
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::DEFAULTS) as $name) {
            $this->migrator->delete('invoicing.'.$name);
        }
    }
};
