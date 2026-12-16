<?php

declare(strict_types=1);

namespace App\Services\Invoicing\Data;

use App\Services\Geo\CountryNames;

/**
 * A recipient's address in e-conomic's fields. The country is kept as its ISO code and sent to
 * e-conomic as its English name (the recipient's country is free text there, at most 50).
 */
final readonly class PostalAddress
{
    public const int MAX_STREET = 250;

    public const int MAX_ZIP = 50;

    public const int MAX_CITY = 250;

    public function __construct(
        public ?string $street = null,
        public ?string $zip = null,
        public ?string $city = null,
        public ?string $countryCode = null,
    ) {}

    /**
     * Trims every part and turns empty parts into null.
     */
    public static function of(?string $street, ?string $zip, ?string $city, ?string $countryCode): self
    {
        $clean = static fn (?string $value): ?string => $value === null || trim($value) === '' ? null : trim($value);
        $country = $clean($countryCode);

        return new self($clean($street), $clean($zip), $clean($city), $country === null ? null : strtoupper($country));
    }

    public function isEmpty(): bool
    {
        return $this->street === null && $this->zip === null && $this->city === null && $this->countryCode === null;
    }

    public function countryName(?string $locale = null): ?string
    {
        return $this->countryCode === null ? null : CountryNames::label($this->countryCode, $locale);
    }

    /**
     * For display: street, then "zip city", then the country in the UI language.
     *
     * @return list<string>
     */
    public function lines(): array
    {
        return array_values(array_filter([
            $this->street,
            trim(($this->zip ?? '').' '.($this->city ?? '')),
            $this->countryName(),
        ], static fn (?string $line): bool => $line !== null && $line !== ''));
    }

    /**
     * @return array{recipient_street: string|null, recipient_zip: string|null, recipient_city: string|null, recipient_country_code: string|null}
     */
    public function toColumns(): array
    {
        return [
            'recipient_street' => $this->street,
            'recipient_zip' => $this->zip,
            'recipient_city' => $this->city,
            'recipient_country_code' => $this->countryCode,
        ];
    }
}
