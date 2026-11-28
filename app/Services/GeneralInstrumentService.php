<?php

namespace App\Services;

use Illuminate\Support\Collection;

class GeneralInstrumentService
{
    /**
     * Ordered list of General Instrument umbrella domains.
     *
     * @return string[]
     */
    public static function domains(): array
    {
        return config('general_instrument.domains', []);
    }

    /**
     * Exact [bodyCode => [specificArea => generalDomain]] crosswalk map.
     *
     * @return array<string, array<string, string>>
     */
    public static function areaMappings(): array
    {
        return config('general_instrument.area_mappings', []);
    }

    /**
     * Resolve one specific accrediting-body area string to its General Instrument domain.
     */
    public static function resolveSingle(?string $bodyCode, string $area): ?string
    {
        $areaTrimmed = trim($area);
        if ($areaTrimmed === '' || strcasecmp($areaTrimmed, 'General') === 0 || strcasecmp($areaTrimmed, 'N/A') === 0) {
            return null;
        }

        $mappings = self::areaMappings();
        $bodyKey  = strtoupper(trim((string) $bodyCode));

        // 1. Exact case-insensitive match within specified accrediting body
        if ($bodyKey !== '' && isset($mappings[$bodyKey])) {
            foreach ($mappings[$bodyKey] as $specific => $domain) {
                if (strcasecmp($specific, $areaTrimmed) === 0) {
                    return $domain;
                }
            }
        }

        // 2. Exact match across any configured body
        foreach ($mappings as $bodyMap) {
            foreach ($bodyMap as $specific => $domain) {
                if (strcasecmp($specific, $areaTrimmed) === 0) {
                    return $domain;
                }
            }
        }

        // 3. Keyword fallback for legacy or custom area labels
        $lower = strtolower($areaTrimmed);
        foreach (config('general_instrument.keyword_rules', []) as $domain => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($lower, strtolower($keyword))) {
                    return $domain;
                }
            }
        }

        return null;
    }

    /**
     * Resolve one or more specific area strings (array or semicolon-delimited) into
     * a unique semicolon-separated General Instrument domain string.
     */
    public static function resolveForAreas(?string $bodyCode, array|string|null $areas): ?string
    {
        $items = is_array($areas)
            ? $areas
            : preg_split('/[;]+/', (string) $areas);

        $resolved = [];
        foreach ($items as $item) {
            $domain = self::resolveSingle($bodyCode, (string) $item);
            if ($domain !== null && !in_array($domain, $resolved, true)) {
                $resolved[] = $domain;
            }
        }

        return !empty($resolved) ? implode('; ', $resolved) : null;
    }

    /**
     * Aggregate cross-body compliance metrics grouped by General Instrument domain.
     *
     * @return Collection<int, object>
     */
    public static function buildSummary(Collection $records): Collection
    {
        $buckets = [];
        foreach (self::domains() as $domain) {
            $buckets[$domain] = [
                'domain'              => $domain,
                'total'               => 0,
                'accomplished'        => 0,
                'pending_approval'    => 0,
                'resolution_tracking' => 0,
                'not_accomplished'    => 0,
                'bodies'              => [],
                'records'             => collect(),
            ];
        }

        foreach ($records as $record) {
            $rawDomains = $record->general_area
                ?: self::resolveForAreas($record->accrediting_body, $record->area);

            $assignedDomains = $rawDomains
                ? array_values(array_filter(array_map('trim', preg_split('/[;]+/', $rawDomains))))
                : ['Unmapped / Other'];

            foreach ($assignedDomains as $domainName) {
                if (!isset($buckets[$domainName])) {
                    $buckets[$domainName] = [
                        'domain'              => $domainName,
                        'total'               => 0,
                        'accomplished'        => 0,
                        'pending_approval'    => 0,
                        'resolution_tracking' => 0,
                        'not_accomplished'    => 0,
                        'bodies'              => [],
                        'records'             => collect(),
                    ];
                }

                $buckets[$domainName]['total']++;
                if ($record->status === 'Accomplished') {
                    $buckets[$domainName]['accomplished']++;
                } elseif ($record->status === 'Pending Approval') {
                    $buckets[$domainName]['pending_approval']++;
                } elseif ($record->status === 'Not Accomplished') {
                    $buckets[$domainName]['not_accomplished']++;
                } else {
                    $buckets[$domainName]['resolution_tracking']++;
                }

                if (!empty($record->accrediting_body) && !in_array($record->accrediting_body, $buckets[$domainName]['bodies'], true)) {
                    $buckets[$domainName]['bodies'][] = $record->accrediting_body;
                }

                $buckets[$domainName]['records']->push($record);
            }
        }

        return collect($buckets)
            ->reject(fn ($b, $key) => $key === 'Unmapped / Other' && $b['total'] === 0)
            ->map(function (array $b) {
                $b['rate'] = $b['total'] > 0
                    ? (int) round(($b['accomplished'] / $b['total']) * 100)
                    : 0;
                return (object) $b;
            })
            ->values();
    }
}
