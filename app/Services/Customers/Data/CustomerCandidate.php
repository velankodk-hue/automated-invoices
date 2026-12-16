<?php

declare(strict_types=1);

namespace App\Services\Customers\Data;

use App\Services\Economic\Data\CustomerData;

/**
 * An e-conomic customer the lookup suggests for a source client, as stored on the client.
 */
final readonly class CustomerCandidate
{
    /**
     * @param  list<string>  $matchedOn  email | name
     */
    public function __construct(
        public int $number,
        public string $name,
        public ?string $email,
        public bool $barred,
        public array $matchedOn,
        public bool $exact,
    ) {}

    /**
     * @param  list<string>  $matchedOn
     */
    public static function fromCustomer(CustomerData $customer, array $matchedOn, bool $exact): self
    {
        return new self($customer->customerNumber, $customer->name, $customer->email, $customer->barred, $matchedOn, $exact);
    }

    /**
     * @param  array<array-key, mixed>  $data  stored JSON
     */
    public static function fromArray(array $data): ?self
    {
        $number = $data['number'] ?? null;
        $name = $data['name'] ?? null;

        if (! is_int($number) || ! is_string($name)) {
            return null;
        }

        $matchedOn = is_array($data['matched_on'] ?? null) ? array_values(array_filter($data['matched_on'], is_string(...))) : [];

        return new self(
            $number,
            $name,
            is_string($data['email'] ?? null) ? $data['email'] : null,
            ($data['barred'] ?? false) === true,
            $matchedOn,
            ($data['exact'] ?? false) === true,
        );
    }

    /**
     * @return array{number: int, name: string, email: string|null, barred: bool, matched_on: list<string>, exact: bool}
     */
    public function toArray(): array
    {
        return [
            'number' => $this->number,
            'name' => $this->name,
            'email' => $this->email,
            'barred' => $this->barred,
            'matched_on' => $this->matchedOn,
            'exact' => $this->exact,
        ];
    }

    /** Can be linked automatically: an exact name and email match that isn't barred. */
    public function isLinkableExactMatch(): bool
    {
        return $this->exact && ! $this->barred;
    }
}
