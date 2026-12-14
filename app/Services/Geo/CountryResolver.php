<?php

declare(strict_types=1);

namespace App\Services\Geo;

use App\Enums\CountrySource;
use App\Enums\ResolutionMethod;
use App\Models\AddressCountryCache;
use App\Models\DanishPostcode;
use App\Models\PlaceAlias;
use App\Services\Geo\Data\Resolution;
use App\Support\AddressHash;
use App\Support\MatchText;
use App\Support\PlaceholderAddress;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Str;

/**
 * Finds the country of an address from our own data only: the address cache, country names,
 * Danish postcodes with their towns and place aliases. It never calls a geocoder, so it is
 * fast, repeatable and testable without HTTP (docs/application-spec.md §1.1 "rules are pure").
 *
 * Order: placeholder → manual choice → country name → Danish postcode + town → alias →
 * unresolved. "Not found" never means "foreign".
 *
 * Bound as scoped: the reference data is loaded once per request or job.
 */
final class CountryResolver
{
    /** Bump when the rules change: every cached rule result is then recomputed when next used. */
    public const string VERSION = 'rules-1';

    public const int CONFIDENCE_MANUAL = 100;

    public const int CONFIDENCE_COUNTRY_NAME = 95;

    /** The rightmost segment names a country and a segment to its left names another. */
    public const int CONFIDENCE_COUNTRY_NAME_CONFLICT = 70;

    /**
     * The country name is likely part of a venue or street name: it shares its segment with other
     * words ("Hotel Sverige", "Grønland 2", "Jordan Road 5") or only the first of 3+ segments
     * names it ("Hotel Danmark, …"). A postcode + town or an alias for another country wins.
     */
    public const int CONFIDENCE_COUNTRY_NAME_WEAK = 50;

    public const int CONFIDENCE_POSTCODE_TOWN = 90;

    public const int CONFIDENCE_ALIAS = 75;

    public const int CONFIDENCE_ALIAS_CONFLICT = 50;

    private const string DENMARK = 'DK';

    /** Rows written per upsert statement. */
    private const int WRITE_CHUNK = 500;

    /** @var array<string, list<string>>|null postcode => its towns in match form, with and without the district */
    private ?array $postcodes = null;

    /** @var array<string, string>|null alias in match form => country code (active aliases only) */
    private ?array $aliases = null;

    private ?string $version = null;

    /**
     * Resolves a batch of addresses with one cache read and at most one write and one delete.
     *
     * @param  iterable<string>  $addresses
     * @return array<string, Resolution> keyed by AddressHash::of()
     */
    public function resolveMany(iterable $addresses): array
    {
        $results = [];
        $real = [];

        foreach ($addresses as $address) {
            $hash = AddressHash::of($address);

            if (PlaceholderAddress::is($address)) {
                $results[$hash] = Resolution::unresolved();
            } else {
                $real[$hash] = $address;
            }
        }

        if ($real === []) {
            return $results;
        }

        $cached = AddressCountryCache::query()
            ->whereIn('address_hash', array_keys($real))
            ->get(['id', 'address_hash', 'country_code', 'source', 'method', 'evidence', 'confidence', 'resolver_version'])
            ->keyBy('address_hash');

        $toWrite = [];
        $toForget = [];

        foreach ($real as $hash => $address) {
            /** @var AddressCountryCache|null $row */
            $row = $cached->get($hash);

            if ($row instanceof AddressCountryCache && $row->source === CountrySource::Manual) {
                $results[$hash] = Resolution::found($row->country_code, ResolutionMethod::Manual, self::CONFIDENCE_MANUAL, $row->evidence);

                continue;
            }

            if ($row instanceof AddressCountryCache && $row->resolver_version === $this->version() && $row->method instanceof ResolutionMethod) {
                $results[$hash] = Resolution::found($row->country_code, $row->method, $row->confidence, $row->evidence);

                continue;
            }

            $resolution = $this->evaluate($address);
            $results[$hash] = $resolution;

            if ($resolution->isResolved()) {
                $toWrite[$hash] = [$address, $resolution];
            } elseif ($row instanceof AddressCountryCache) {
                // A rule result the current data no longer supports (e.g. an alias was switched off).
                $toForget[] = $hash;
            }
        }

        $this->write($toWrite);
        $this->forget($toForget);

        return $results;
    }

    public function resolve(string $address): Resolution
    {
        return $this->resolveMany([$address])[AddressHash::of($address)];
    }

    /**
     * The rules alone, without the cache: steps c–f.
     */
    public function evaluate(string $address): Resolution
    {
        if (PlaceholderAddress::is($address)) {
            return Resolution::unresolved();
        }

        $byName = $this->byCountryName($address);

        if ($byName->isResolved() && $byName->confidence > self::CONFIDENCE_COUNTRY_NAME_WEAK) {
            return $byName;
        }

        $text = MatchText::of($address);
        $byPostcode = $this->byPostcodeAndTown($text);
        $byPlace = $byPostcode->isResolved() ? $byPostcode : $this->byAlias($address, $text);

        // A weak country name (a venue in the first segment) only stands when no postcode + town
        // and no alias says anything; when they do, they win (or agree, and are surer).
        return $byPlace->isResolved() ? $byPlace : $byName;
    }

    /**
     * Identifies the rules and the reference data a cached rule result was computed with.
     */
    public function version(): string
    {
        if ($this->version === null) {
            $this->loadReferenceData();
        }

        return (string) $this->version;
    }

    /**
     * Step c: the rightmost comma-separated segment that names a country, as whole words.
     */
    private function byCountryName(string $address): Resolution
    {
        $segments = array_values(array_filter(
            array_map(MatchText::of(...), explode(',', $address)),
            static fn (string $segment): bool => $segment !== '',
        ));

        $found = null;
        $foundIndex = null;
        $other = false;

        for ($index = count($segments) - 1; $index >= 0; $index--) {
            $match = $this->countryInSegment($segments[$index]);

            if ($match === null) {
                continue;
            }

            if ($found === null) {
                $found = $match;
                $foundIndex = $index;
            } elseif ($match[0] !== $found[0]) {
                $other = true;
            }
        }

        if ($found === null) {
            return Resolution::unresolved();
        }

        $confidence = match (true) {
            ! $found[2], $foundIndex === 0 && count($segments) >= 3 => self::CONFIDENCE_COUNTRY_NAME_WEAK,
            $other => self::CONFIDENCE_COUNTRY_NAME_CONFLICT,
            default => self::CONFIDENCE_COUNTRY_NAME,
        };

        return Resolution::found($found[0], ResolutionMethod::CountryName, $confidence, $found[1]);
    }

    /**
     * The country named last in the segment; of two names ending at the same word, the longer
     * ("papua new guinea" over "guinea"). The third value says whether the segment names only
     * the country, apart from postcodes ("denmark", "1134 hungary", "d03 e5y8 ireland"): only
     * then is it surely the address's country, not part of a street or venue name.
     *
     * @return array{0: string, 1: string, 2: bool}|null [code, name, segment is just the country]
     */
    private function countryInSegment(string $segment): ?array
    {
        $words = explode(' ', $segment);
        $count = count($words);

        for ($end = $count - 1; $end >= 0; $end--) {
            for ($length = min(CountryNames::MAX_WORDS, $end + 1); $length >= 1; $length--) {
                $name = implode(' ', array_slice($words, $end - $length + 1, $length));
                $code = CountryNames::codeFor($name);

                if ($code !== null) {
                    $rest = [...array_slice($words, 0, $end - $length + 1), ...array_slice($words, $end + 1)];

                    return [$code, $name, array_filter($rest, $this->isPostcodeWord(...)) === $rest];
                }
            }
        }

        return null;
    }

    /** A postcode or part of one: 3+ letters and digits with at least one digit ("0117", "w1k", "e5y8"). */
    private function isPostcodeWord(string $word): bool
    {
        return preg_match('/^(?=.*[0-9])[a-z0-9]{3,}$/', $word) === 1;
    }

    /**
     * Step d: a 4-digit Danish postcode together with one of its towns. A postcode alone never
     * decides: 1134 is also Budapest, 2060 is also Norway.
     */
    private function byPostcodeAndTown(string $text): Resolution
    {
        if (preg_match_all('/(?<![0-9])[0-9]{4}(?![0-9])/', $text, $matches) === 0) {
            return Resolution::unresolved();
        }

        $postcodes = $this->postcodes();

        foreach (array_reverse($matches[0]) as $postcode) {
            foreach ($postcodes[$postcode] ?? [] as $town) {
                if (MatchText::containsWords($text, $town)) {
                    return Resolution::found(self::DENMARK, ResolutionMethod::PostcodeTown, self::CONFIDENCE_POSTCODE_TOWN, $postcode.' '.$town);
                }
            }
        }

        return Resolution::unresolved();
    }

    /**
     * Step e: an active alias as whole words; the rightmost wins. A three-letter alias (an
     * airport code: HEL, BUD…) counts only in upper case or in brackets, because as a word it
     * is often something else ("hel dag" is Danish for "a whole day").
     */
    private function byAlias(string $address, string $text): Resolution
    {
        $best = null;
        $bestPosition = -1;
        $countries = [];

        foreach ($this->aliases() as $alias => $country) {
            $position = MatchText::lastPosition($text, $alias);

            if ($position === null || ($this->isCode($alias) && ! $this->codeAppears($address, $alias))) {
                continue;
            }

            $countries[$country] = true;

            if ($position > $bestPosition || ($position === $bestPosition && $best !== null && strlen($alias) > strlen($best))) {
                $best = $alias;
                $bestPosition = $position;
            }
        }

        if ($best === null) {
            return Resolution::unresolved();
        }

        return Resolution::found(
            $this->aliases()[$best],
            ResolutionMethod::Alias,
            count($countries) > 1 ? self::CONFIDENCE_ALIAS_CONFLICT : self::CONFIDENCE_ALIAS,
            $best,
        );
    }

    private function isCode(string $alias): bool
    {
        return preg_match('/^[a-z]{3}$/', $alias) === 1;
    }

    private function codeAppears(string $address, string $code): bool
    {
        if (preg_match('/\(\s*'.$code.'\s*\)/iu', $address) === 1) {
            return true;
        }

        // In an address written all in capitals ("HEL DAG"), capitals say nothing.
        if (preg_match('/\p{Ll}/u', $address) !== 1) {
            return false;
        }

        return preg_match('/(?<![\p{L}\p{N}])'.strtoupper($code).'(?![\p{L}\p{N}])/u', $address) === 1;
    }

    /**
     * @param  array<string, array{0: string, 1: Resolution}>  $rows  hash => [address, resolution]
     */
    private function write(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        // A fixed order, so two jobs writing the same new addresses never deadlock.
        ksort($rows, SORT_STRING);
        $now = CarbonImmutable::now()->format('Y-m-d H:i:s.u');
        $values = [];

        foreach ($rows as $hash => [$address, $resolution]) {
            $values[] = [
                'address_hash' => $hash,
                'normalized_address' => AddressHash::normalize($address),
                'country_code' => $resolution->countryCode,
                'source' => CountrySource::Rule->value,
                'method' => $resolution->method?->value,
                'evidence' => $resolution->evidence === null ? null : Str::limit($resolution->evidence, 250),
                'confidence' => $resolution->confidence,
                'resolver_version' => $this->version(),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($values, self::WRITE_CHUNK) as $chunk) {
            // A manual choice made in the meantime ('manual' = CountrySource::Manual) is never overwritten.
            AddressCountryCache::query()->toBase()->upsert($chunk, ['address_hash'], [
                'country_code' => new Expression("IF(`source` = 'manual', `country_code`, VALUES(`country_code`))"),
                'method' => new Expression("IF(`source` = 'manual', `method`, VALUES(`method`))"),
                'evidence' => new Expression("IF(`source` = 'manual', `evidence`, VALUES(`evidence`))"),
                'confidence' => new Expression("IF(`source` = 'manual', `confidence`, VALUES(`confidence`))"),
                'resolver_version' => new Expression("IF(`source` = 'manual', `resolver_version`, VALUES(`resolver_version`))"),
                'updated_at' => new Expression("IF(`source` = 'manual', `updated_at`, VALUES(`updated_at`))"),
            ]);
        }
    }

    /**
     * @param  list<string>  $hashes
     */
    private function forget(array $hashes): void
    {
        sort($hashes, SORT_STRING);

        if ($hashes !== []) {
            AddressCountryCache::query()->whereIn('address_hash', $hashes)->where('source', '!=', CountrySource::Manual)->delete();
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function postcodes(): array
    {
        if ($this->postcodes === null) {
            $this->loadReferenceData();
        }

        return $this->postcodes ?? [];
    }

    /**
     * @return array<string, string>
     */
    private function aliases(): array
    {
        if ($this->aliases === null) {
            $this->loadReferenceData();
        }

        return $this->aliases ?? [];
    }

    private function loadReferenceData(): void
    {
        $postcodes = [];
        $rows = DanishPostcode::query()->orderBy('postcode')->orderBy('town_normalized')->get(['postcode', 'town_normalized']);

        foreach ($rows as $row) {
            $town = MatchText::of($row->town_normalized);
            $postcodes[$row->postcode][] = $town;

            // "København K" also counts as "København", "Frederiksberg C" as "Frederiksberg".
            if (preg_match('/^(.+) [a-z]{1,2}$/', $town, $matches) === 1) {
                $postcodes[$row->postcode][] = $matches[1];
            }

        }

        $this->postcodes = array_map(static fn (array $towns): array => array_values(array_unique($towns)), $postcodes);

        $aliases = [];
        $aliasRows = PlaceAlias::query()->where('is_active', true)->orderBy('id')->get(['id', 'alias_normalized', 'country_code', 'updated_at']);

        foreach ($aliasRows as $alias) {
            $aliases[MatchText::of($alias->alias_normalized)] = $alias->country_code;
        }

        unset($aliases['']);
        $this->aliases = $aliases;

        // From the content only: re-seeding an unchanged postcode file keeps the cached results.
        ksort($aliases, SORT_STRING);
        $this->version = self::VERSION.':'.substr(hash('sha256', implode('|', [
            CountryNames::FINGERPRINT,
            json_encode($aliases, JSON_THROW_ON_ERROR),
            json_encode($this->postcodes, JSON_THROW_ON_ERROR),
        ])), 0, 16);
    }
}
