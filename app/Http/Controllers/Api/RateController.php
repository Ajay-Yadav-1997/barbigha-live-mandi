<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MandiRateService;
use Illuminate\Http\Request;

class RateController extends Controller
{
    public function __construct(private MandiRateService $rates) {}

    /**
     * GET /api/rates/bihar
     * Query: commodity, district, limit
     */
    public function bihar(Request $request)
    {
        $commodity = $request->query('commodity');
        $district = $request->query('district');
        $limit = min((int) $request->query('limit', 50), 200);

        $data = $this->rates->getBiharRates($commodity, $district, $limit);

        return response()->json($data);
    }

    /**
     * GET /api/rates/bihar/average?commodity=धान
     */
    public function average(Request $request)
    {
        $commodity = $request->query('commodity');
        if (! $commodity) {
            return response()->json(['error' => 'commodity required'], 422);
        }

        $avg = $this->rates->getAveragePrice($commodity);

        return response()->json([
            'commodity' => $commodity,
            'state' => 'Bihar',
            'average_modal_price' => $avg,
            'unit' => '₹ per quintal',
        ]);
    }

    /**
     * GET /api/rates/bihar/reference?commodity=Wheat&district=Sheikhpura
     */
    public function reference(Request $request)
    {
        $data = $request->validate([
            'commodity' => ['required', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
        ]);

        return response()->json([
            'commodity' => $data['commodity'],
            'state' => 'Bihar',
            'unit' => '₹ per quintal',
            ...$this->rates->getReferenceRate($data['commodity'], $data['district'] ?? null),
        ]);
    }
}
