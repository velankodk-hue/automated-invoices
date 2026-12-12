<?php

declare(strict_types=1);

namespace App\Services\Economic\Exceptions;

/**
 * 5xx or no response (timeout, DNS, refused connection) on every attempt, including the retries.
 */
final class EconomicUnavailableException extends EconomicException {}
