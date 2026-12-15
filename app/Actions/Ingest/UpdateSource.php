<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Enums\AuditEvent;
use App\Events\SourceUpdated;
use App\Ingestion\SourceRegistry;
use App\Models\Source;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saves a source's import settings (Settings → Sources). Moving the cut-over date earlier
 * brings older work into scope that may have been invoiced by hand, so it must be
 * confirmed explicitly; it and (de)activation get their own audit entries.
 */
final readonly class UpdateSource
{
    public const int MAX_WINDOW_DAYS = 90;

    public function __construct(private SourceRegistry $registry) {}

    public static function movesCutOverEarlier(Source $source, string $cutOverDate): bool
    {
        return $source->cut_over_date !== null
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $cutOverDate) === 1
            && $cutOverDate < $source->cut_over_date->toDateString();
    }

    /**
     * @param  array<string, mixed>  $input  is_active, default_currency, importable_statuses, import_window_days, cut_over_date, duplicate_check_until
     *
     * @throws ValidationException
     */
    public function handle(User $actor, Source $source, array $input, bool $confirmEarlierCutOver = false): Source
    {
        $statuses = $this->registry->statusesFor($source);

        /** @var array{is_active: bool, default_currency: string, importable_statuses: list<string>, import_window_days: int|string, cut_over_date: string, duplicate_check_until: string|null} $validated */
        $validated = Validator::make($input, [
            'is_active' => ['required', 'boolean'],
            'default_currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'importable_statuses' => ['required', 'array', 'min:1'],
            'importable_statuses.*' => ['string', 'distinct', ...($statuses === [] ? ['max:64'] : [Rule::in($statuses)])],
            'import_window_days' => ['required', 'integer', 'min:1', 'max:'.self::MAX_WINDOW_DAYS],
            'cut_over_date' => ['required', 'date_format:Y-m-d'],
            'duplicate_check_until' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'default_currency.regex' => __('Use a three-letter currency code, e.g. EUR.'),
        ])->validate();

        $earlier = self::movesCutOverEarlier($source, $validated['cut_over_date']);

        if ($earlier && ! $confirmEarlierCutOver) {
            throw ValidationException::withMessages(['cut_over_date' => __('Moving the cut-over date earlier must be confirmed.')]);
        }

        // In the source's own order, so the list reads the same everywhere.
        $importable = $statuses === []
            ? array_values(array_unique($validated['importable_statuses']))
            : array_values(array_intersect($statuses, $validated['importable_statuses']));

        return DB::transaction(function () use ($actor, $source, $validated, $earlier, $importable): Source {
            $old = $this->snapshot($source);
            $wasActive = $source->is_active;

            $source->fill([
                'is_active' => $validated['is_active'],
                'default_currency' => $validated['default_currency'],
                'importable_statuses' => $importable,
                'import_window_days' => (int) $validated['import_window_days'],
                'cut_over_date' => $validated['cut_over_date'],
                'duplicate_check_until' => $validated['duplicate_check_until'] ?: null,
            ])->save();

            $new = $this->snapshot($source);
            $changed = array_keys(array_filter($new, static fn (mixed $value, string $key): bool => $value !== $old[$key], ARRAY_FILTER_USE_BOTH));

            if ($changed !== []) {
                SourceUpdated::dispatch($source);
                Audit::record(AuditEvent::SourceSettingsChanged, $source, [
                    'old' => array_intersect_key($old, array_flip($changed)),
                    'new' => array_intersect_key($new, array_flip($changed)),
                ], $actor);
            }

            if ($earlier) {
                Audit::record(AuditEvent::SourceCutOverMovedEarlier, $source, ['from' => $old['cut_over_date'], 'to' => $new['cut_over_date']], $actor);
            }

            if ($wasActive !== $source->is_active) {
                Audit::record($source->is_active ? AuditEvent::SourceActivated : AuditEvent::SourceDeactivated, $source, [], $actor);
            }

            return $source;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Source $source): array
    {
        return [
            'is_active' => $source->is_active,
            'default_currency' => $source->default_currency,
            'importable_statuses' => $source->importable_statuses,
            'import_window_days' => $source->import_window_days,
            'cut_over_date' => $source->cut_over_date?->toDateString(),
            'duplicate_check_until' => $source->duplicate_check_until?->toDateString(),
        ];
    }
}
