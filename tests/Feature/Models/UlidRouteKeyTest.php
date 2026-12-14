<?php

declare(strict_types=1);

use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Model;

it('resolves a route ULID in upper or lower case', function (Closure $create): void {
    /** @var Model $model */
    $model = $create();
    $ulid = (string) $model->getRouteKey();

    expect($model->resolveRouteBinding(strtoupper($ulid))?->is($model))->toBeTrue()
        ->and($model->resolveRouteBinding(strtolower($ulid))?->is($model))->toBeTrue();
})->with([
    'import batch' => [fn (): Model => ImportBatch::factory()->create()],
    'billable item' => [fn (): Model => BillableItem::factory()->create()],
    'invoice' => [fn (): Model => Invoice::factory()->create()],
]);

it('finds nothing for a value that is not a ULID', function (): void {
    ImportBatch::factory()->create();

    (new ImportBatch)->resolveRouteBinding('not-a-ulid');
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);
