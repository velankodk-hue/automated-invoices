<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Services\Economic\Support\Fields;

/**
 * GET /self: which agreement the tokens open, and who granted them.
 */
final readonly class AgreementData
{
    public function __construct(
        public int $agreementNumber,
        public string $companyName,
        public ?string $userName,
        public ?string $userEmail,
    ) {}

    public static function fromFields(Fields $fields): self
    {
        return new self(
            agreementNumber: $fields->int('agreementNumber'),
            companyName: $fields->string('company.name'),
            userName: $fields->nullableString('user.name') ?? $fields->nullableString('userName'),
            userEmail: $fields->nullableString('user.email'),
        );
    }
}
