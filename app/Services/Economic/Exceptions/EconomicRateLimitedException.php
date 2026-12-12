<?php

declare(strict_types=1);

namespace App\Services\Economic\Exceptions;

/**
 * 429 on every attempt, including the retries.
 */
final class EconomicRateLimitedException extends EconomicException {}
