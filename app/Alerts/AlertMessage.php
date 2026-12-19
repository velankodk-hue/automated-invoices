<?php

declare(strict_types=1);

namespace App\Alerts;

use App\Enums\AlertCondition;
use App\Enums\AlertKind;
use App\Support\Format;
use Carbon\CarbonImmutable;

/**
 * What an alert notification says. Stored as translation keys with their values (the English
 * sentence is the key, as everywhere in the app) and rendered in the reader's language, so a
 * notification shows in Danish to a Danish reader whoever triggered it.
 *
 * Every key built here must be in lang/en.json and lang/da.json (AlertMessageTest).
 */
final class AlertMessage
{
    /** Hire refs listed in a grouped notification; the rest is counted. */
    public const int LISTED_REFS = 10;

    /**
     * The notification's stored data.
     *
     * @param  list<array<string, int|string|null>>  $contexts  the alerts' contexts, oldest first
     * @return array{condition: string, kind: string, title_key: string, title_params: array<string, int|string>, title_count: int|null, body_key: string, body_params: array<string, int|string>, url: string}
     */
    public static function build(AlertCondition $condition, AlertKind $kind, array $contexts): array
    {
        $first = $contexts[0] ?? [];
        [$titleKey, $titleParams, $titleCount] = $condition->isPerHire()
            ? self::perHireTitle($condition, count($contexts))
            : self::title($condition, $kind, $first);
        [$bodyKey, $bodyParams] = $condition->isPerHire()
            ? self::refs($contexts)
            : self::body($condition, $kind, $first);

        return [
            'condition' => $condition->value,
            'kind' => $kind->value,
            'title_key' => $titleKey,
            'title_params' => $titleParams,
            'title_count' => $titleCount,
            'body_key' => $bodyKey,
            'body_params' => $bodyParams,
            'url' => self::url($condition, $first),
        ];
    }

    /**
     * The stored data in the current locale.
     *
     * @param  array<array-key, mixed>  $data
     * @return array{title: string, body: string, url: string, kind: AlertKind, condition: AlertCondition|null}
     */
    public static function render(array $data): array
    {
        $titleKey = is_string($data['title_key'] ?? null) ? $data['title_key'] : '';
        $titleParams = self::params($data['title_params'] ?? []);
        $title = is_int($data['title_count'] ?? null)
            ? trans_choice($titleKey, $data['title_count'], $titleParams)
            : __($titleKey, $titleParams);
        $kind = AlertKind::tryFrom(is_string($data['kind'] ?? null) ? $data['kind'] : '') ?? AlertKind::Opened;

        if ($kind === AlertKind::Reminder) {
            $title = __('Still open: :title', ['title' => $title]);
        }

        $bodyKey = is_string($data['body_key'] ?? null) ? $data['body_key'] : '';
        $bodyParams = self::params($data['body_params'] ?? []);
        $body = match (true) {
            $bodyKey === '' => '',
            // A key with plural forms ("one|many") counts its :count.
            str_contains($bodyKey, '|') && ctype_digit($bodyParams['count'] ?? '') => trans_choice($bodyKey, (int) $bodyParams['count'], $bodyParams),
            default => __($bodyKey, $bodyParams),
        };

        return [
            'title' => $title,
            'body' => $body,
            'url' => is_string($data['url'] ?? null) ? $data['url'] : route('dashboard', absolute: false),
            'kind' => $kind,
            'condition' => AlertCondition::tryFrom(is_string($data['condition'] ?? null) ? $data['condition'] : ''),
        ];
    }

    /**
     * @return array{0: string, 1: array<string, int|string>, 2: int}
     */
    private static function perHireTitle(AlertCondition $condition, int $count): array
    {
        $key = match ($condition) {
            AlertCondition::DraftFailed => ':count draft failed|:count drafts failed',
            AlertCondition::UnexpectedVat => ':count draft has VAT that was not expected|:count drafts have VAT that was not expected',
            AlertCondition::TotalMismatch => ':count draft total differs from ours|:count draft totals differ from ours',
            AlertCondition::ChangedAfterDraft => ':count hire changed after its draft|:count hires changed after their drafts',
            default => ':count hire may already be invoiced|:count hires may already be invoiced',
        };

        return [$key, ['count' => $count], $count];
    }

    /**
     * @param  list<array<string, int|string|null>>  $contexts
     * @return array{0: string, 1: array<string, int|string>}
     */
    private static function refs(array $contexts): array
    {
        $refs = array_map(static fn (array $context): string => (string) ($context['ref'] ?? '?'), $contexts);
        $listed = implode(', ', array_slice($refs, 0, self::LISTED_REFS));
        $more = count($refs) - self::LISTED_REFS;

        return $more > 0
            ? ['Hires: :refs and :more more', ['refs' => $listed, 'more' => $more]]
            : ['Hires: :refs', ['refs' => $listed]];
    }

    /**
     * @param  array<string, int|string|null>  $context
     * @return array{0: string, 1: array<string, int|string>, 2: null}
     */
    private static function title(AlertCondition $condition, AlertKind $kind, array $context): array
    {
        $resolved = $kind === AlertKind::Resolved;
        $source = (string) ($context['source'] ?? '');

        [$key, $params] = match ($condition) {
            AlertCondition::MissedImportRun => $resolved
                ? ['Imports from :source are arriving again', ['source' => $source]]
                : ['No import from :source for over :hours hours', ['source' => $source, 'hours' => (int) ($context['hours'] ?? 0)]],
            AlertCondition::ImportHadErrors => ($context['checksum_mismatch'] ?? 0) === 1
                ? ['Import from :source: the checksum did not match', ['source' => $source]]
                : ['Import from :source finished with errors', ['source' => $source]],
            AlertCondition::EconomicConnectionBroken => $resolved
                ? ['The e-conomic connection works again', []]
                : ['The e-conomic connection is not working', []],
            AlertCondition::QueueStuck => isset($context['queue'])
                ? ($resolved ? ['The :queue queue is moving again', ['queue' => (string) $context['queue']]] : ['The :queue queue is stuck', ['queue' => (string) $context['queue']]])
                : ($resolved ? ['No more failed background jobs', []] : ['Background jobs failed', []]),
            AlertCondition::SchedulerNotRunning => $resolved
                ? ['The scheduler is running again', []]
                : ['The scheduler is not running', []],
            default => ($context['expired'] ?? 0) === 1
                ? ['The import token for :source has expired', ['source' => $source]]
                : ['The import token for :source expires :date', ['source' => $source, 'date' => self::date($context['expires_at'] ?? null)]],
        };

        return [$key, $params, null];
    }

    /**
     * @param  array<string, int|string|null>  $context
     * @return array{0: string, 1: array<string, int|string>}
     */
    private static function body(AlertCondition $condition, AlertKind $kind, array $context): array
    {
        if ($kind === AlertKind::Resolved) {
            return ['All clear.', []];
        }

        return match ($condition) {
            AlertCondition::MissedImportRun => ['The last import finished :last. Check the scheduled import task.', ['last' => self::date($context['last_import_at'] ?? null)]],
            AlertCondition::ImportHadErrors => [':received received, :rejected rejected. Open the import to see the records.', ['received' => (int) ($context['received'] ?? 0), 'rejected' => (int) ($context['rejected'] ?? 0)]],
            AlertCondition::EconomicConnectionBroken => ['No drafts can be created until the connection is fixed in Settings → e-conomic connection.', []],
            AlertCondition::QueueStuck => isset($context['queue'])
                ? ['The oldest job has waited :minutes minutes. Check that the queue workers are running.', ['minutes' => (int) ($context['minutes'] ?? 0)]]
                : [':count job failed in the last 24 hours. See the failed job in Horizon.|:count jobs failed in the last 24 hours. See the failed jobs in Horizon.', ['count' => (int) ($context['count'] ?? 0)]],
            AlertCondition::SchedulerNotRunning => ($context['minutes'] ?? null) === null
                ? ['The scheduler has never run. Import checks, nightly re-checks and alerts are paused.', []]
                : ['No scheduled task has run for :minutes minutes. Import checks, nightly re-checks and alerts are paused.', ['minutes' => (int) $context['minutes']]],
            default => ['Create a new token in Settings → Sources and give it to the scheduled task.', []],
        };
    }

    /**
     * @param  array<string, int|string|null>  $context
     */
    private static function url(AlertCondition $condition, array $context): string
    {
        return match ($condition) {
            AlertCondition::MissedImportRun => route('imports', absolute: false),
            AlertCondition::ImportHadErrors => route('imports', ['batch' => (string) ($context['batch'] ?? '')], false),
            AlertCondition::EconomicConnectionBroken => route('settings', ['tab' => 'connection'], false),
            AlertCondition::DraftFailed => route('hires', ['status' => 'failed'], false),
            AlertCondition::UnexpectedVat => route('invoices', ['tab' => 'vat'], false),
            AlertCondition::TotalMismatch => route('invoices', ['tab' => 'mismatch'], false),
            AlertCondition::ChangedAfterDraft => route('hires', ['status' => 'changed'], false),
            AlertCondition::PossibleDuplicateInvoice => route('hires', ['status' => 'attention', 'blocker' => 'possible_duplicate_invoice'], false),
            AlertCondition::QueueStuck, AlertCondition::SchedulerNotRunning => route('dashboard', absolute: false),
            AlertCondition::IngestTokenExpiring => route('settings', ['tab' => 'sources'], false),
        };
    }

    private static function date(int|string|null $iso): string
    {
        return is_string($iso) && $iso !== '' ? Format::datetime(CarbonImmutable::parse($iso)) : '?';
    }

    /**
     * Values read back from a stored notification (decoded JSON, so of any type until checked).
     *
     * @return array<string, string>
     */
    private static function params(mixed $params): array
    {
        if (! is_array($params)) {
            return [];
        }

        $clean = [];

        foreach ($params as $name => $value) {
            if (is_string($name) && (is_string($value) || is_int($value))) {
                $clean[$name] = (string) $value;
            }
        }

        return $clean;
    }
}
