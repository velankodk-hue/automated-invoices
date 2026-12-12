<?php

declare(strict_types=1);

use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Data\DraftInvoiceData;
use App\Services\Economic\Data\DraftInvoiceLineData;
use App\Services\Economic\Data\NewCustomerData;
use App\Services\Economic\EconomicReferenceData;
use App\Services\Economic\Resources\CurrenciesApi;
use App\Services\Economic\Resources\CustomerGroupsApi;
use App\Services\Economic\Resources\CustomersApi;
use App\Services\Economic\Resources\DraftInvoicesApi;
use App\Services\Economic\Resources\LayoutsApi;
use App\Services\Economic\Resources\PaymentTermsApi;
use App\Services\Economic\Resources\ProductsApi;
use App\Services\Economic\Resources\SelfApi;
use App\Services\Economic\Resources\VatZonesApi;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Sleep::fake(syncWithCarbon: true);
});

it('reads the agreement from GET /self', function (): void {
    Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

    $agreement = app(SelfApi::class)->get();

    expect($agreement)
        ->agreementNumber->toBe(2477189)
        ->companyName->toBe('Din virksomhed')
        ->userName->toBe('Test User')
        ->userEmail->toBe('owner@example.test');
});

it('reads the reference lists from the real samples', function (): void {
    Http::fake([
        'restapi.e-conomic.com/layouts*' => economicResponse('layouts'),
        'restapi.e-conomic.com/payment-terms*' => economicResponse('payment-terms'),
        'restapi.e-conomic.com/vat-zones*' => economicResponse('vat-zones'),
        'restapi.e-conomic.com/products*' => economicResponse('products'),
        'restapi.e-conomic.com/currencies*' => economicResponse('currencies'),
        'restapi.e-conomic.com/customer-groups*' => economicResponse('customer-groups'),
    ]);

    $layouts = app(LayoutsApi::class)->all();
    $terms = app(PaymentTermsApi::class)->all();
    $zones = app(VatZonesApi::class)->all();
    $products = app(ProductsApi::class)->all();
    $currencies = app(CurrenciesApi::class)->all();
    $groups = app(CustomerGroupsApi::class)->all();

    expect(array_map(fn (App\Services\Economic\Data\LayoutData $layout): array => [$layout->number, $layout->name], $layouts))->toBe([[21, 'DK. std. m. bankoplys. 1.8'], [22, 'DK. std. m. girokort 1.8']])
        ->and($terms[0])->number->toBe(1)->name->toBe('Netto 8 dage')->type->toBe('net')->daysOfCredit->toBe(8)
        ->and($zones)->toHaveCount(32)
        ->and($zones[1])->number->toBe(2)->name->toBe('EU')
        ->and(array_map(fn (App\Services\Economic\Data\ProductData $product): string => $product->productNumber, $products))->toBe(['1002', '1007', '1008'])
        ->and($currencies)->toHaveCount(108)
        ->and(collect($currencies)->pluck('code'))->toContain('EUR', 'DKK')
        ->and($groups[0]->number)->toBe(1);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://restapi.e-conomic.com/layouts?skippages=0&pagesize=1000');
});

it('follows nextPage until the last page', function (): void {
    $page = fn (array $items, bool $more): array => [
        'collection' => $items,
        'pagination' => array_filter(['nextPage' => $more ? 'https://restapi.e-conomic.com/products?skippages=1&pagesize=1000' : null]),
    ];
    Http::fake(['restapi.e-conomic.com/products*' => Http::sequence()
        ->push($page([['productNumber' => '1', 'name' => 'A']], true))
        ->push($page([['productNumber' => '2', 'name' => 'B']], false))]);

    expect(array_map(fn (App\Services\Economic\Data\ProductData $product): string => $product->productNumber, app(ProductsApi::class)->all()))->toBe(['1', '2']);

    Http::assertSentInOrder([
        fn (Request $request): bool => str_ends_with($request->url(), '/products?skippages=0&pagesize=1000'),
        fn (Request $request): bool => str_ends_with($request->url(), '/products?skippages=1&pagesize=1000'),
    ]);
});

describe('customers', function (): void {
    it('finds a customer by email with an encoded filter', function (): void {
        Http::fake(['restapi.e-conomic.com/customers*' => economicResponse('customers-by-email')]);

        $customer = app(CustomersApi::class)->findByEmail(' bookings+cds@flux-tours.example ');

        expect($customer)->toBeInstanceOf(CustomerData::class)
            ->customerNumber->toBe(112)
            ->name->toBe('Flux Tours')
            ->email->toBe('bookings@flux-tours.example')
            ->currency->toBe('EUR')
            ->vatZoneNumber->toBe(2);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://restapi.e-conomic.com/customers?filter=email%24eq%3Abookings%2Bcds%40flux-tours.example');
    });

    it('returns null when no customer has the email', function (): void {
        Http::fake(['restapi.e-conomic.com/customers*' => Http::response(['collection' => [], 'pagination' => ['results' => 0]])]);

        expect(app(CustomersApi::class)->findByEmail('nobody@example.test'))->toBeNull();
    });

    it('searches names with spaces, & and filter characters, at most five', function (): void {
        $customer = economicJson('customers-by-email')['collection'][0];
        Http::fake(['restapi.e-conomic.com/customers*' => Http::response(['collection' => array_fill(0, 6, $customer)])]);

        expect(app(CustomersApi::class)->searchByName('A & B (test)'))->toHaveCount(5);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://restapi.e-conomic.com/customers?filter=name%24like%3AA%20%26%20B%20%24%28test%24%29&pagesize=5');
    });

    it('returns null for an unknown customer number', function (): void {
        Http::fake(['restapi.e-conomic.com/customers/999999' => economicResponse('customer-not-found', 404)]);

        expect(app(CustomersApi::class)->find(999999))->toBeNull();
    });

    it('omits customerNumber when e-conomic should assign it, and returns the assigned number', function (): void {
        Http::fake(['restapi.e-conomic.com/customers' => economicResponse('customer-created', 201)]);

        $created = app(CustomersApi::class)->create(new NewCustomerData('Flux Tours', 'EUR', 1, 1, 2));

        expect($created->customerNumber)->toBe(112);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && ! str_contains($request->body(), 'customerNumber')
            && $request->data() === [
                'name' => 'Flux Tours',
                'currency' => 'EUR',
                'customerGroup' => ['customerGroupNumber' => 1],
                'paymentTerms' => ['paymentTermsNumber' => 1],
                'vatZone' => ['vatZoneNumber' => 2],
            ]);
    });

    it('sends customerNumber when one is chosen', function (): void {
        Http::fake(['restapi.e-conomic.com/customers' => economicResponse('customer-created', 201)]);

        app(CustomersApi::class)->create(new NewCustomerData('Adhoc Clients', 'EUR', 1, 1, 2, customerNumber: 111, email: 'adhoc@example.test'));

        Http::assertSent(fn (Request $request): bool => $request->data()['customerNumber'] === 111
            && $request->data()['email'] === 'adhoc@example.test');
    });
});

describe('draft invoices', function (): void {
    it('posts the sample request shape with 135.00 built from 13500 minor units', function (): void {
        Http::fake(['restapi.e-conomic.com/invoices/drafts' => economicResponse('draft-created', 201)]);

        $draft = app(DraftInvoicesApi::class)->create(new DraftInvoiceData(
            date: CarbonImmutable::parse('2026-12-12'),
            currency: 'EUR',
            customerNumber: 112,
            recipientName: 'Flux Tours',
            vatZoneNumber: 2,
            paymentTermsNumber: 1,
            layoutNumber: 21,
            lines: [new DraftInvoiceLineData('1002', 'Test transfer H1699', 13_500)],
            reference: 'H1699',
        ));

        Http::assertSent(function (Request $request): bool {
            expect($request->data())->toEqual(json_decode(economicFixture('draft-create-request'), true))
                ->and($request->body())->toContain('"unitNetPrice":135.00');

            return true;
        });

        expect($draft)
            ->draftInvoiceNumber->toBe(1)
            ->currency->toBe('EUR')
            ->netAmountMinor->toBe(13_500)
            ->vatAmountMinor->toBe(0)
            ->grossAmountMinor->toBe(13_500)
            ->dueDate->toDateString()->toBe('2026-12-20')
            ->layoutNumber->toBe(21)
            ->reference->toBe('H1699');
    });

    it('converts decimal totals to minor units without floats', function (): void {
        $body = str_replace(['"grossAmount": 135', '"vatAmount": 0,'], ['"grossAmount": 168.76', '"vatAmount": 33.76,'], economicFixture('draft-created'));
        Http::fake(['restapi.e-conomic.com/invoices/drafts/1' => Http::response($body)]);

        expect(app(DraftInvoicesApi::class)->find(1))
            ->vatAmountMinor->toBe(3_376)
            ->grossAmountMinor->toBe(16_876);
    });

    it('finds a draft by our reference with an encoded filter', function (): void {
        Http::fake(['restapi.e-conomic.com/invoices/drafts*' => economicResponse('drafts-by-reference')]);

        expect(app(DraftInvoicesApi::class)->findByReference('H1699')?->draftInvoiceNumber)->toBe(1);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://restapi.e-conomic.com/invoices/drafts?filter=references.other%24eq%3AH1699');
    });

    it('returns null when no draft has the reference', function (): void {
        Http::fake(['restapi.e-conomic.com/invoices/drafts*' => economicResponse('drafts-empty')]);

        expect(app(DraftInvoicesApi::class)->findByReference('H1&2 x'))->toBeNull();

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'filter=references.other%24eq%3AH1%262%20x'));
    });

    it('returns null for an unknown draft number', function (): void {
        Http::fake(['restapi.e-conomic.com/invoices/drafts/404' => Http::response(['message' => 'Not found'], 404)]);

        expect(app(DraftInvoicesApi::class)->find(404))->toBeNull();
    });

    it('downloads the PDF', function (): void {
        Http::fake(['restapi.e-conomic.com/invoices/drafts/1/pdf' => Http::response('%PDF-1.7', 200, ['Content-Type' => 'application/pdf'])]);

        expect(app(DraftInvoicesApi::class)->pdf(1))->toBe('%PDF-1.7');
    });
});

describe('the reference cache', function (): void {
    it('reads each list once per agreement until refreshed', function (): void {
        Http::fake(['restapi.e-conomic.com/vat-zones*' => economicResponse('vat-zones')]);
        $reference = app(EconomicReferenceData::class);

        $reference->vatZones();
        $reference->vatZones();
        Http::assertSentCount(1);

        $reference->refresh();
        $reference->vatZones();
        Http::assertSentCount(2);
    });

    it('hides deleted layouts', function (): void {
        Http::fake(['restapi.e-conomic.com/layouts*' => Http::response(['collection' => [
            ['layoutNumber' => 21, 'name' => 'Live', 'deleted' => false],
            ['layoutNumber' => 19, 'name' => 'Old', 'deleted' => true],
        ]])]);

        expect(array_map(fn (App\Services\Economic\Data\LayoutData $layout): int => $layout->number, app(EconomicReferenceData::class)->layouts()))->toBe([21]);
    });
});

it('reads cached reference lists back from a serializing cache store', function (): void {
    // Like Redis in production: the store serializes and refuses to unserialize objects.
    config(['cache.stores.array.serialize' => true, 'cache.serializable_classes' => false]);
    app('cache')->forgetDriver('array');
    Http::fake([
        'restapi.e-conomic.com/layouts*' => economicResponse('layouts'),
        'restapi.e-conomic.com/products*' => economicResponse('products'),
    ]);
    $reference = app(EconomicReferenceData::class);

    $reference->layouts();
    $reference->products();
    $layouts = $reference->layouts();
    $products = $reference->products();

    Http::assertSentCount(2);
    expect($layouts[0]->number)->toBe(21)
        ->and($products[0]->productNumber)->toBe('1002');
});
