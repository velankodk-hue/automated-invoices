<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Something that needs a person, found by alerts:check (decisions log, phase 9). Each
 * condition knows who hears about it, whether it reminds daily while it lasts, whether its
 * recovery sends an "all clear", and whether it is about single hires (grouped per check).
 */
enum AlertCondition: string
{
    use HasValues;

    case MissedImportRun = 'missed_import_run';
    case ImportHadErrors = 'import_had_errors';
    case EconomicConnectionBroken = 'economic_connection_broken';
    case DraftFailed = 'draft_failed';
    case UnexpectedVat = 'unexpected_vat';
    case TotalMismatch = 'total_mismatch';
    case ChangedAfterDraft = 'changed_after_draft';
    case PossibleDuplicateInvoice = 'possible_duplicate_invoice';
    case QueueStuck = 'queue_stuck';
    case SchedulerNotRunning = 'scheduler_not_running';
    case IngestTokenExpiring = 'ingest_token_expiring';

    public function permission(): Permission
    {
        return match ($this) {
            self::MissedImportRun, self::ImportHadErrors, self::IngestTokenExpiring => Permission::SourcesManage,
            self::EconomicConnectionBroken, self::QueueStuck, self::SchedulerNotRunning => Permission::SettingsManage,
            self::DraftFailed => Permission::InvoicesRetry,
            self::UnexpectedVat, self::TotalMismatch, self::ChangedAfterDraft => Permission::InvoicesView,
            self::PossibleDuplicateInvoice => BlockerType::PossibleDuplicateInvoice->permission(),
        };
    }

    /** About the system rather than single records: its recovery sends an "all clear". */
    public function isSystemLevel(): bool
    {
        return in_array($this, [self::MissedImportRun, self::EconomicConnectionBroken, self::QueueStuck, self::SchedulerNotRunning], true);
    }

    /**
     * Reminds at most once a day while it lasts. The others stay listed on their screen
     * (Imports, Invoices → Unexpected VAT / Total mismatch) and are reported once.
     */
    public function remindsDaily(): bool
    {
        return ! in_array($this, [self::ImportHadErrors, self::UnexpectedVat, self::TotalMismatch], true);
    }

    /** About single hires or invoices: the new ones of one check go out as one notification. */
    public function isPerHire(): bool
    {
        return in_array($this, [self::DraftFailed, self::UnexpectedVat, self::TotalMismatch, self::ChangedAfterDraft, self::PossibleDuplicateInvoice], true);
    }

    public function defaultDelivery(): AlertDelivery
    {
        return $this->isPerHire() ? AlertDelivery::InApp : AlertDelivery::InAppAndMail;
    }

    public function label(): string
    {
        return match ($this) {
            self::MissedImportRun => __('Missed import run'),
            self::ImportHadErrors => __('Import with errors or checksum mismatch'),
            self::EconomicConnectionBroken => __('e-conomic connection broken'),
            self::DraftFailed => __('Draft failed'),
            self::UnexpectedVat => __('Unexpected VAT on a draft'),
            self::TotalMismatch => __('Total mismatch on a draft'),
            self::ChangedAfterDraft => __('Hire changed after its draft'),
            self::PossibleDuplicateInvoice => __('Possible duplicate invoice'),
            self::QueueStuck => __('Queue stuck or failed jobs'),
            self::SchedulerNotRunning => __('Scheduler not running'),
            self::IngestTokenExpiring => __('Import token expiring'),
        };
    }
}
