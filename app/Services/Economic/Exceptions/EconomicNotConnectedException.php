<?php

declare(strict_types=1);

namespace App\Services\Economic\Exceptions;

/**
 * No usable credentials: no connected agreement and no local fallback token.
 */
final class EconomicNotConnectedException extends EconomicException {}
