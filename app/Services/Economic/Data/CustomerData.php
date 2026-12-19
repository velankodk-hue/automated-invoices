<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Services\Economic\Support\Fields;

/**
 * A customer as e-conomic returns it.
 */
final readonly class CustomerData
{
    public function __construct(
        public int $customerNumber,
        public string $name,
        public ?string $email,
        public string $currency,
        public ?int $customerGroupNumber,
        public ?int $paymentTermsNumber,
        public ?int $vatZoneNumber,
        public bool $barred,
        public ?int $layoutNumber = null,
        public ?string $address = null,
        public ?string $zip = null,
        public ?string $city = null,
        public ?string $country = null,
    ) {}

    public static function fromFields(Fields $fields): self
    {
        return new self(
            customerNumber: $fields->int('customerNumber'),
            name: $fields->string('name'),
            email: $fields->nullableString('email'),
            currency: $fields->string('currency'),
            customerGroupNumber: $fields->nullableInt('customerGroup.customerGroupNumber'),
            paymentTermsNumber: $fields->nullableInt('paymentTerms.paymentTermsNumber'),
            vatZoneNumber: $fields->nullableInt('vatZone.vatZoneNumber'),
            barred: $fields->bool('barred'),
            layoutNumber: $fields->nullableInt('layout.layoutNumber'),
            address: $fields->nullableString('address'),
            zip: $fields->nullableString('zip'),
            city: $fields->nullableString('city'),
            country: $fields->nullableString('country'),
        );
    }
}
