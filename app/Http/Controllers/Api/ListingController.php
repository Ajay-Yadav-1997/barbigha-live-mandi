<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CropListing;
use App\Models\Offer;
use App\Models\Transaction;
use App\Services\MandiRateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ListingController extends Controller
{
    /**
     * Farmer creates a new crop listing
     * POST /api/listings
     */
    public function store(Request $request, MandiRateService $rates)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        if (!in_array($user->role, ['farmer', 'agent'])) {
            return response()->json(['error' => 'Only farmers/agents can create listings'], 403);
        }

        $data = $request->validate([
            'crop_name'        => 'required|string|max:100',
            'crop_type'        => 'nullable|string|max:50',
            'quantity_quintal' => 'required|numeric|min:0.5|max:500',
            'village'          => 'required|string|max:100',
            'expected_price'   => 'nullable|numeric|min:0',
            'quality_grade'    => 'nullable|in:A,B,C',
            'notes'            => 'nullable|string|max:500',
            'photo'            => 'required|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store('crop-photos', config('filesystems.upload_disk'));
        }

        $district = $user->district ?? 'Sheikhpura';
        $reference = $rates->getReferenceRate($data['crop_name'], $district);

        $listing = CropListing::create([
            'farmer_id'        => $user->role === 'agent' ? ($request->farmer_id ?? $user->id) : $user->id,
            'crop_name'        => $data['crop_name'],
            'crop_type'        => $data['crop_type'] ?? null,
            'quantity_quintal' => $data['quantity_quintal'],
            'village'          => $data['village'],
            'district'         => $district,
            'photo_path'       => $photoPath,
            'expected_price'   => $data['expected_price'] ?? null,
            'reference_price_per_quintal' => $reference['reference_price'],
            'floor_price_per_quintal' => $reference['floor_price'],
            'mandi_market' => $reference['mandi_market'],
            'quality_grade' => $data['quality_grade'] ?? 'A',
            'notes'            => $data['notes'] ?? null,
            'status'           => 'listed',
            'created_by_agent' => $user->role === 'agent',
            'agent_id'         => $user->role === 'agent' ? $user->id : null,
        ]);

        return response()->json([
            'message' => 'लिस्टिंग सफलतापूर्वक बन गई',
            'listing' => $listing->load('farmer'),
        ], 201);
    }

    /**
     * Farmer's own listings
     * GET /api/listings/my
     */
    public function myListings(Request $request)
    {
        if (!Auth::check()) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $listings = CropListing::with(['pendingOffers.buyer'])
            ->where('farmer_id', Auth::id())
            ->latest()
            ->paginate(20);

        return response()->json($listings);
    }

    /**
     * Single listing with all offers (for farmer comparison)
     * GET /api/listings/{id}
     */
    public function show(CropListing $listing)
    {
        $listing->load(['farmer', 'pendingOffers.buyer', 'transaction']);

        // Only owner or buyer can see full details
        $user = Auth::user();
        if (!$user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        if ($listing->farmer_id !== $user->id && $user->role !== 'admin' && $user->role !== 'buyer') {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        if ($listing->is_hidden && $listing->farmer_id !== $user->id && $user->role !== 'admin') {
            return response()->json(['error' => 'Not found'], 404);
        }

        return response()->json($listing);
    }

    /**
     * Browse open listings (for buyers)
     * GET /api/listings
     */
    public function index(Request $request)
    {
        $query = CropListing::with('farmer')
            ->whereIn('status', ['listed', 'offers_received'])
            ->where('is_hidden', false)
            ->latest();

        if ($request->filled('crop')) {
            $query->where('crop_name', 'like', '%' . $request->crop . '%');
        }
        if ($request->filled('village')) {
            $query->where('village', 'like', '%' . $request->village . '%');
        }

        return response()->json($query->paginate(20));
    }
}