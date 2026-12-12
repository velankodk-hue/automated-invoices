<?php

declare(strict_types=1);

namespace App\Services\Economic\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base for every failure of a call to e-conomic. Carries the HTTP status (null when no
 * response arrived) and e-conomic's logId, which their support uses to find the request.
 */
abstract class EconomicException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?string $logId = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status ?? 0, $previous);
    }
}
