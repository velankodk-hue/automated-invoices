<?php

declare(strict_types=1);

use App\Models\EconomicAgreement;
use App\Services\Economic\Support\CurrentAgreement;
use Illuminate\Support\Facades\DB;

it('reads the agreement once per request', function (): void {
    EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
    app(CurrentAgreement::class)->forget();

    DB::enableQueryLog();
    foreach (range(1, 5) as $ignored) {
        EconomicAgreement::current();
    }

    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'economic_agreements')))->toHaveCount(1);
});

it('forgets the agreement when it is saved or deleted', function (): void {
    expect(EconomicAgreement::current())->toBeNull();

    $agreement = EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
    expect(EconomicAgreement::current()?->agreement_number)->toBe(2477189);

    $agreement->update(['agreement_number' => 1111111]);
    expect(EconomicAgreement::current()?->agreement_number)->toBe(1111111);

    $agreement->delete();
    expect(EconomicAgreement::current())->toBeNull();
});

it('starts every request with a fresh copy', function (): void {
    EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
    EconomicAgreement::current();

    DB::table('economic_agreements')->update(['agreement_number' => 3333333]);
    app()->forgetScopedInstances();

    expect(EconomicAgreement::current()?->agreement_number)->toBe(3333333);
});
