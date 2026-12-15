<?php

declare(strict_types=1);

use App\Enums\ProductStrategy;
use App\Enums\SourceChannel;
use App\Models\CityCountry;
use App\Models\Source;
use App\Models\User;
use Database\Seeders\CdsSourceSeeder;
use Database\Seeders\CityCountrySeeder;
use Database\Seeders\DatabaseSeeder;
use Spatie\Permission\Models\Role;

it('seeds the CDS source', function (): void {
    $this->seed(CdsSourceSeeder::class);

    $source = Source::query()->where('key', 'cds')->sole();

    expect($source->channel)->toBe(SourceChannel::McpPush)
        ->and($source->transformer)->toBe(App\Ingestion\Transformers\CdsTransformer::class)
        ->and($source->default_currency)->toBe('EUR')
        ->and($source->importable_statuses)->toBe(['Hire Complete'])
        ->and($source->import_window_days)->toBe(14)
        ->and($source->product_strategy)->toBe(ProductStrategy::TripScope)
        ->and($source->cut_over_date)->toBeNull();
});

it('seeds the 48 CDS cities with their countries', function (): void {
    $this->seed([CdsSourceSeeder::class, CityCountrySeeder::class]);

    $countries = CityCountry::query()->pluck('country_code', 'city_normalized');

    expect($countries)->toHaveCount(48)
        ->and($countries['copenhagen'])->toBe('DK')
        ->and($countries['tromso'])->toBe('NO')
        ->and($countries['guernsey'])->toBe('GG')
        ->and($countries['doha'])->toBe('QA');
});

it('changes nothing when seeded again, keeping what admins edited', function (): void {
    $this->seed([CdsSourceSeeder::class, CityCountrySeeder::class]);
    $source = Source::query()->where('key', 'cds')->sole();
    $source->update(['cut_over_date' => '2027-01-01', 'importable_statuses' => ['Hire Complete', 'No Show']]);
    $cityIds = CityCountry::query()->orderBy('id')->pluck('id')->all();

    $this->seed([CdsSourceSeeder::class, CityCountrySeeder::class]);

    expect(Source::query()->count())->toBe(1)
        ->and(CityCountry::query()->orderBy('id')->pluck('id')->all())->toBe($cityIds)
        ->and($source->fresh()?->cut_over_date?->toDateString())->toBe('2027-01-01')
        ->and($source->fresh()?->importable_statuses)->toBe(['Hire Complete', 'No Show']);
});

it('creates no users when seeding production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    // As a deploy runs it: production asks for confirmation unless --force is given.
    $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();
    $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

    expect(User::query()->count())->toBe(0)
        ->and(Role::query()->count())->toBeGreaterThan(0)
        ->and(Source::query()->count())->toBe(1)
        ->and(CityCountry::query()->count())->toBe(48);
});

it('creates the test user once outside production', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->where('email', 'test@example.com')->count())->toBe(1);
});
