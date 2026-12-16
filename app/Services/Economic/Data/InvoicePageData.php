<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

/**
 * One page of an invoice list: the invoice numbers on it and how many match in all.
 */
final readonly class InvoicePageData
{
    /**
     * @param  list<int>  $numbers
     */
    public function __construct(
        public array $numbers,
        public int $total,
        public bool $hasNextPage,
    ) {}
}
