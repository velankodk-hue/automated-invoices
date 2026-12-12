<?php

declare(strict_types=1);

namespace App\Services\Economic\Exceptions;

/**
 * 400: e-conomic refused the request body. errors is e-conomic's "errors" as sent, kept
 * as-is for the blocker context; messages() flattens it for display.
 */
final class EconomicValidationException extends EconomicException
{
    /**
     * @param  array<array-key, mixed>  $errors
     */
    public function __construct(
        string $message,
        public readonly array $errors = [],
        public readonly ?string $developerHint = null,
        ?string $logId = null,
    ) {
        parent::__construct($message, 400, $logId);
    }

    /**
     * The readable messages: e-conomic sends "errors" either as a list of strings (schema
     * errors) or as property => {errors: [{errorMessage, ...}]} (validation errors).
     *
     * @return list<string>
     */
    public function messages(): array
    {
        $messages = [];
        $errors = $this->errors;
        array_walk_recursive($errors, function (mixed $value, int|string $key) use (&$messages): void {
            if (is_string($value) && ($key === 'errorMessage' || is_int($key))) {
                $messages[] = $value;
            }
        });

        return $messages === [] ? [$this->getMessage()] : $messages;
    }
}
