<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

/**
 * A customer to create. Without a customerNumber e-conomic assigns the next free one.
 */
final readonly class NewCustomerData
{
    public function __construct(
        public string $name,
        public string $currency,
        public int $customerGroupNumber,
        public int $paymentTermsNumber,
        public int $vatZoneNumber,
        public ?int $customerNumber = null,
        public ?string $email = null,
        public ?int $layoutNumber = null,
    ) {}

    /**
     * customerNumber is left out, not null, when absent: e-conomic rejects null
     * ("Expected Integer but got Null").
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return array_filter([
            'customerNumber' => $this->customerNumber,
            'name' => $this->name,
            'email' => $this->email,
            'currency' => $this->currency,
            'customerGroup' => ['customerGroupNumber' => $this->customerGroupNumber],
            'paymentTerms' => ['paymentTermsNumber' => $this->paymentTermsNumber],
            'vatZone' => ['vatZoneNumber' => $this->vatZoneNumber],
            'layout' => $this->layoutNumber === null ? null : ['layoutNumber' => $this->layoutNumber],
        ], static fn (mixed $value): bool => $value !== null);
    }
}
