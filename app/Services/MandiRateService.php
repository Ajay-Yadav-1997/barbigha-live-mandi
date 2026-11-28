<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MandiRateService
{
    /**
     * Fetch live mandi rates for Bihar (or specific district/commodity).
     * Primary: data.gov.in (official Agmarknet)
     * Fallback: api.dharun.dev
     */
    public function getBiharRates(?string $commodity = null, ?string $district = null, int $limit = 50): array
    {
        $cacheKey = 'mandi_rates_bihar_' . md5(($commodity ?? '') . '_' . ($district ?? '') . '_' . $limit);

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($commodity, $district, $limit) {
            // 1. Try official data.gov.in
            $rates = $this->fetchFromDataGovIn($commodity, $district, $limit);

            if (!empty($rates)) {
                return [
                    'source' => 'data.gov.in (Agmarknet)',
                    'state'  => 'Bihar',
                    'updated_at' => now()->toIso8601String(),
                    'count'  => count($rates),
                    'data'   => $rates,
                ];
            }

            // 2. Fallback
            $rates = $this->fetchFromDharun($commodity, $district, $limit);

            return [
                'source' => 'api.dharun.dev (fallback)',
                'state'  => 'Bihar',
                'updated_at' => now()->toIso8601String(),
                'count'  => count($rates),
                'data'   => $rates,
            ];
        });
    }

    /**
     * Official Government API – data.gov.in
     * Requires DATA_GOV_IN_API_KEY in .env
     */
    protected function fetchFromDataGovIn(?string $commodity, ?string $district, int $limit): array
    {
        $apiKey = config('services.data_gov_in.key');

        if (empty($apiKey)) {
            Log::warning('DATA_GOV_IN_API_KEY not set');
            return [];
        }

        try {
            $params = [
                'api-key'       => $apiKey,
                'format'        => 'json',
                'limit'         => $limit,
                'filters[state.keyword]' => 'Bihar',
            ];

            if ($commodity) {
                $params['filters[commodity]'] = $commodity;
            }
            if ($district) {
                $params['filters[district]'] = $district;
            }

            $response = Http::timeout(15)
                ->get('https://api.data.gov.in/resource/9ef84268-d588-465a-a308-a864a43d0070', $params);

            if (!$response->successful()) {
                Log::warning('data.gov.in failed', ['status' => $response->status()]);
                return [];
            }

            $records = $response->json('records') ?? [];

            return collect($records)->map(function ($row) {
                return [
                    'commodity'   => $row['commodity'] ?? $row['Commodity'] ?? null,
                    'variety'     => $row['variety'] ?? $row['Variety'] ?? null,
                    'market'      => $row['market'] ?? $row['Market'] ?? null,
                    'district'    => $row['district'] ?? $row['District'] ?? null,
                    'min_price'   => (float) ($row['min_price'] ?? $row['Min_Price'] ?? 0),
                    'max_price'   => (float) ($row['max_price'] ?? $row['Max_Price'] ?? 0),
                    'modal_price' => (float) ($row['modal_price'] ?? $row['Modal_Price'] ?? 0),
                    'price_date'  => $row['arrival_date'] ?? $row['Arrival_Date'] ?? null,
                    'state'       => 'Bihar',
                ];
            })->filter(fn ($r) => $r['commodity'] && $r['modal_price'] > 0)->values()->all();

        } catch (\Throwable $e) {
            Log::error('data.gov.in exception: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Free fallback – api.dharun.dev (no key needed for basic use)
     */
    protected function fetchFromDharun(?string $commodity, ?string $district, int $limit): array
    {
        try {
            $params = [
                'state' => 'Bihar',
                'limit' => $limit,
            ];
            if ($commodity) $params['commodity'] = $commodity;
            if ($district)  $params['district']  = $district;

            $response = Http::timeout(12)
                ->get('https://api.dharun.dev/v1/mandi', $params);

            if (!$response->successful()) {
                return [];
            }

            $records = $response->json('data') ?? $response->json() ?? [];

            if (!is_array($records)) return [];

            return collect($records)->map(function ($row) {
                return [
                    'commodity'   => $row['commodity'] ?? null,
                    'variety'     => $row['variety'] ?? null,
                    'market'      => $row['market'] ?? null,
                    'district'    => $row['district'] ?? null,
                    'min_price'   => (float) ($row['min_price'] ?? $row['min'] ?? 0),
                    'max_price'   => (float) ($row['max_price'] ?? $row['max'] ?? 0),
                    'modal_price' => (float) ($row['modal_price'] ?? $row['modal'] ?? 0),
                    'price_date'  => $row['date'] ?? $row['price_date'] ?? null,
                    'state'       => 'Bihar',
                ];
            })->filter(fn ($r) => $r['commodity'] && $r['modal_price'] > 0)->values()->all();

        } catch (\Throwable $e) {
            Log::error('dharun API exception: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Quick helper – average modal price for a commodity in Bihar
     */
    public function getAveragePrice(string $commodity): ?float
    {
        $result = $this->getBiharRates($commodity, null, 30);
        $prices = collect($result['data'] ?? [])->pluck('modal_price')->filter();
        return $prices->isNotEmpty() ? round($prices->avg(), 0) : null;
    }

    /**
     * Resolve the official mandi reference and the minimum permitted bid.
     * The minimum is the highest safely comparable mandi floor available:
     * district minimum, or the average minimum if district data is absent.
     */
    public function getReferenceRate(string $commodity, ?string $district = null): array
    {
        $result = $this->getBiharRates($commodity, $district, 30);
        $rows = collect($result['data'] ?? []);

        $modalPrices = $rows->pluck('modal_price')->filter(fn ($price) => (float) $price > 0);
        $minPrices = $rows->pluck('min_price')->filter(fn ($price) => (float) $price > 0);

        $reference = $modalPrices->isNotEmpty() ? round($modalPrices->avg(), 2) : null;
        $floor = $minPrices->isNotEmpty()
            ? round($minPrices->avg(), 2)
            : $reference;

        $market = $rows->pluck('market')->filter()->unique()->sort()->first();

        return [
            'reference_price' => $reference,
            'floor_price' => $floor,
            'mandi_market' => $market,
            'source' => $result['source'] ?? null,
        ];
    }
}