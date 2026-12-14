<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

/**
 * What submit_records answers per record: "received" (stored, transformed shortly) or
 * "rejected" (the record itself was malformed; stored for inspection only).
 */
final readonly class ReceivedRecord
{
    public const string RECEIVED = 'received';

    public const string REJECTED = 'rejected';

    /**
     * @param  list<array{field: string, message: string}>  $errors
     */
    public function __construct(
        public ?string $externalRef,
        public string $result,
        public array $errors = [],
    ) {}

    /**
     * @return array{external_ref: string|null, result: string, errors?: list<array{field: string, message: string}>}
     */
    public function toArray(): array
    {
        $data = ['external_ref' => $this->externalRef, 'result' => $this->result];

        if ($this->errors !== []) {
            $data['errors'] = $this->errors;
        }

        return $data;
    }
}
