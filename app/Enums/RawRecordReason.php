<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Why a raw record ended as it did (raw_records.reason_code). Filter reasons are records
 * the source's rules leave out on purpose; every other rejection is a data error that
 * makes the batch completed_with_errors.
 */
enum RawRecordReason: string
{
    use HasValues;

    /** The record's envelope was malformed (no external_ref, missing raw parts). */
    case InvalidRecord = 'invalid_record';

    /** The transformer could not read the record. */
    case TransformError = 'transform_error';

    /** Transformed, but the canonical rules refused a value. */
    case InvalidData = 'invalid_data';

    /** The record, its batch, client or existing item belong to different sources. */
    case SourceMismatch = 'source_mismatch';

    /** The source's transformer is not configured correctly. */
    case ConfigurationError = 'configuration_error';

    case StatusNotImportable = 'status_not_importable';
    case BeforeCutOver = 'before_cut_over';

    /** A deferred update replaced by a later one before it was applied. */
    case Superseded = 'superseded';

    /** The source went back to the data the draft was built from: nothing to apply. */
    case Reverted = 'reverted';

    public function isDataError(): bool
    {
        return match ($this) {
            self::StatusNotImportable, self::BeforeCutOver, self::Superseded, self::Reverted => false,
            default => true,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::InvalidRecord => __('Invalid record'),
            self::TransformError => __('Could not be read'),
            self::InvalidData => __('Invalid data'),
            self::SourceMismatch => __('Source mismatch'),
            self::ConfigurationError => __('Source misconfigured'),
            self::StatusNotImportable => __('Status not importable'),
            self::BeforeCutOver => __('Before cut-over'),
            self::Superseded => __('Superseded'),
            self::Reverted => __('Reverted to the draft\'s data'),
        };
    }
}
