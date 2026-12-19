<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Invoice defaults for e-conomic (docs/database-schema.md §3.3). The layout, payment terms
 * and VAT zone stay null until e-conomic is connected (phase 4); the settings_incomplete
 * blocker holds items until they are set.
 */
final class InvoicingSettings extends Settings
{
    public ?int $default_layout_number = null;

    public ?int $default_payment_terms_number = null;

    public ?int $default_vat_zone_number = null;

    /** e-conomic product numbers are strings. */
    public string $product_international;

    public string $product_domestic;

    public string $product_merchant_charge;

    /** 400 = 4%. */
    public int $merchant_charge_rate_bps;

    /** The customer group a customer created from the app joins. */
    public int $customer_group_number;

    /** The e-conomic customer for the source's ad hoc client. */
    public int $adhoc_customer_number;

    /** Link a client automatically only on an exact name and email match. */
    public bool $auto_link_customers;

    /** The safety switch: queued hires become drafts on their own only while this is on. */
    public bool $auto_create_drafts;

    /** The draft's heading, see HeadingTemplate for the placeholders. */
    public string $heading_template;

    /** Alert when no import has finished for this many hours. */
    public int $missed_run_alert_hours;

    public static function group(): string
    {
        return 'invoicing';
    }
}
