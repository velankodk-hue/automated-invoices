<?php

declare(strict_types=1);

namespace App\Alerts;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Detectors\ChangedAfterDraftDetector;
use App\Alerts\Detectors\DraftFailedDetector;
use App\Alerts\Detectors\EconomicConnectionBrokenDetector;
use App\Alerts\Detectors\ImportHadErrorsDetector;
use App\Alerts\Detectors\IngestTokenExpiringDetector;
use App\Alerts\Detectors\MissedImportRunDetector;
use App\Alerts\Detectors\PossibleDuplicateInvoiceDetector;
use App\Alerts\Detectors\QueueStuckDetector;
use App\Alerts\Detectors\SchedulerNotRunningDetector;
use App\Alerts\Detectors\TotalMismatchDetector;
use App\Alerts\Detectors\UnexpectedVatDetector;
use Illuminate\Contracts\Container\Container;

/**
 * Every alert detector, one per AlertCondition.
 */
final readonly class AlertRegistry
{
    /** @var list<class-string<AlertDetector>> */
    public const array DETECTORS = [
        MissedImportRunDetector::class,
        ImportHadErrorsDetector::class,
        EconomicConnectionBrokenDetector::class,
        DraftFailedDetector::class,
        UnexpectedVatDetector::class,
        TotalMismatchDetector::class,
        ChangedAfterDraftDetector::class,
        PossibleDuplicateInvoiceDetector::class,
        QueueStuckDetector::class,
        SchedulerNotRunningDetector::class,
        IngestTokenExpiringDetector::class,
    ];

    public function __construct(private Container $container) {}

    /**
     * @return list<AlertDetector>
     */
    public function detectors(): array
    {
        return array_map(fn (string $class): AlertDetector => $this->container->make($class), self::DETECTORS);
    }
}
