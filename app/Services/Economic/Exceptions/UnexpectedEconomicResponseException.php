<?php

declare(strict_types=1);

namespace App\Services\Economic\Exceptions;

/**
 * e-conomic answered 2xx with a body the client can't read (missing or mistyped field).
 */
final class UnexpectedEconomicResponseException extends EconomicException {}
