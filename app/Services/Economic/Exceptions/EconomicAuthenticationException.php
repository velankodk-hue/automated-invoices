<?php

declare(strict_types=1);

namespace App\Services\Economic\Exceptions;

/**
 * 401/403: the app secret or grant token was rejected, or the grant was revoked.
 */
final class EconomicAuthenticationException extends EconomicException {}
