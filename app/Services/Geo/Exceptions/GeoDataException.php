<?php

declare(strict_types=1);

namespace App\Services\Geo\Exceptions;

use RuntimeException;

/**
 * Reference data for country detection could not be fetched or read.
 */
final class GeoDataException extends RuntimeException {}
