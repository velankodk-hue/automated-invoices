<?php

declare(strict_types=1);

namespace App\Services\Economic\Resources;

use App\Enums\EconomicInvoiceKind;
use App\Services\Economic\Data\InvoicePageData;
use App\Services\Economic\Data\InvoiceTextData;
use App\Services\Economic\EconomicClient;
use App\Services\Economic\Exceptions\EconomicNotFoundException;
use App\Services\Economic\Support\EconomicFilter;
use App\Services\Economic\Support\Fields;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Drafts and booked invoices, read for the duplicate check. e-conomic can't filter by line text
 * ("Could not parse query string filter" on lines.description), and lists carry no lines, so
 * the lines come from each invoice's own GET.
 */
final readonly class InvoicesApi
{
    public const int PAGE_SIZE = 500;

    public function __construct(private EconomicClient $client) {}

    /**
     * Invoice numbers dated on or after $from, a page at a time.
     */
    public function page(EconomicInvoiceKind $kind, int $skipPages, ?CarbonInterface $from = null): InvoicePageData
    {
        $query = ['pagesize' => self::PAGE_SIZE, 'skippages' => $skipPages];

        if ($from instanceof CarbonInterface) {
            $query['filter'] = 'date$gte:'.$from->format('Y-m-d');
        }

        $response = $this->client->get($this->path($kind), $query);
        $page = $response->page();
        $results = data_get($response->json(), 'pagination.results');
        $field = InvoiceTextData::numberField($kind);

        return new InvoicePageData(
            numbers: array_map(static fn (Fields $fields): int => $fields->int($field), $page['items']),
            total: is_int($results) ? $results : count($page['items']),
            hasNextPage: $page['hasNextPage'],
        );
    }

    /**
     * One invoice with its lines; null when it is gone (a draft booked or deleted meanwhile).
     */
    public function find(EconomicInvoiceKind $kind, int $number): ?InvoiceTextData
    {
        try {
            return InvoiceTextData::fromFields($kind, $this->client->get($this->path($kind).'/'.$number)->fields());
        } catch (EconomicNotFoundException) {
            return null;
        }
    }

    /**
     * The number of a booked invoice whose references.other is $reference, if any: a draft we
     * posted may have been booked before a retry, and findByReference only sees drafts.
     */
    public function bookedNumberByReference(string $reference, ?Model $loggable = null): ?int
    {
        $booked = $this->client->get('/invoices/booked', ['filter' => EconomicFilter::eq('references.other', $reference)], $loggable)->collection();

        return $booked === [] ? null : $booked[0]->int(InvoiceTextData::numberField(EconomicInvoiceKind::Booked));
    }

    private function path(EconomicInvoiceKind $kind): string
    {
        return match ($kind) {
            EconomicInvoiceKind::Draft => '/invoices/drafts',
            EconomicInvoiceKind::Booked => '/invoices/booked',
        };
    }
}
