<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

/**
 * The client a source bills the item to. Address and registration number are optional
 * (CDS has neither).
 */
final readonly class ClientData
{
    /**
     * @param  array<string, mixed>  $rawPayload  the client part of the record, as received
     */
    public function __construct(
        public string $externalCode,
        public string $name,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $address = null,
        public ?string $registrationNo = null,
        public array $rawPayload = [],
    ) {}
}
