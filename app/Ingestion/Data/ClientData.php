<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

/**
 * The client a source bills the item to. Address and registration number are optional
 * (CDS has neither). isAdhoc is the source's own rule for its walk-in client (CDS: code ADHOC);
 * it only sets the flag when the client is first seen, so staff can change it afterwards.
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
        public bool $isAdhoc = false,
    ) {}
}
