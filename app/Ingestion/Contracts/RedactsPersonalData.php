<?php

declare(strict_types=1);

namespace App\Ingestion\Contracts;

/**
 * A transformer that knows where its source's raw payload holds personal data (names,
 * phones and emails of people), for retention:redact. Amounts, refs, routes and client
 * (company) data are never listed.
 */
interface RedactsPersonalData
{
    /**
     * Dot paths into the raw payload; "*" stands for every element of a list
     * ("hire.passengers.*.name").
     *
     * @return list<string>
     */
    public function personalDataPaths(): array;
}
