<?php

declare(strict_types=1);

namespace App\Services\Economic\Support;

use App\Services\Economic\Exceptions\UnexpectedEconomicResponseException;
use JsonException;

/**
 * A successful e-conomic response.
 */
final readonly class EconomicResponse
{
    public function __construct(public int $status, public string $body) {}

    /**
     * @return array<array-key, mixed>
     */
    public function json(): array
    {
        try {
            return EconomicJson::decode($this->body);
        } catch (JsonException $exception) {
            throw new UnexpectedEconomicResponseException('e-conomic sent a body that is not JSON.', $this->status, previous: $exception);
        }
    }

    public function fields(): Fields
    {
        return new Fields($this->json());
    }

    /**
     * The objects of a collection response.
     *
     * @return list<Fields>
     */
    public function collection(): array
    {
        $items = $this->json()['collection'] ?? null;

        if (! is_array($items)) {
            throw new UnexpectedEconomicResponseException('e-conomic sent no "collection".', $this->status);
        }

        return array_values(array_map(
            static fn (mixed $item): Fields => new Fields(is_array($item) ? $item : []),
            $items,
        ));
    }

    public function hasNextPage(): bool
    {
        return is_string(data_get($this->json(), 'pagination.nextPage'));
    }
}
