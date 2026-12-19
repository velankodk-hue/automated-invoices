<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * How one run of the draft job ended (for the job, the command output and tests; not stored).
 */
enum DraftOutcome: string
{
    use HasValues;

    /** e-conomic answered 201: a new draft. */
    case Created = 'created';

    /** A draft with our reference, customer and total was already there (an earlier attempt). */
    case Adopted = 'adopted';

    /** Nothing done: not queued, blockers, switch off, or another worker has it. */
    case Skipped = 'skipped';

    /** A raised blocker (customer invalid, e-conomic rejected): the hire is blocked. */
    case Blocked = 'blocked';

    /** e-conomic refused the token: the agreement is invalid and the hire queued again. */
    case Requeued = 'requeued';

    /** The hire failed and waits for a person's Retry (e.g. the agreement changed mid-draft). */
    case Failed = 'failed';
}
