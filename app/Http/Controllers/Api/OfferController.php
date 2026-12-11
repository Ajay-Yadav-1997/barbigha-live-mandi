<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CropListing;
use App\Models\Offer;
use App\Services\OfferNegotiationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OfferController extends Controller
{
    public function store(Request $request, OfferNegotiationService $negotiations)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $data = $request->validate([
            'crop_listing_id' => ['required', 'exists:crop_listings,id'],
            'price_per_quintal' => ['required', 'numeric', 'min:100'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'loading_cost' => ['nullable', 'numeric', 'min:0'],
            'other_cost' => ['nullable', 'numeric', 'min:0'],
            'message' => ['nullable', 'string', 'max:300'],
        ]);
        $listing = CropListing::query()->findOrFail($data['crop_listing_id']);
        $offer = $negotiations->submitBuyerOffer($listing, $user, $data);

        return response()->json([
            'message' => 'ऑफर भेज दिया गया',
            'offer' => $offer,
        ], 201);
    }

    public function counter(Request $request, Offer $offer, OfferNegotiationService $negotiations)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $data = $request->validate([
            'price_per_quintal' => ['required', 'numeric', 'min:100'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'loading_cost' => ['nullable', 'numeric', 'min:0'],
            'other_cost' => ['nullable', 'numeric', 'min:0'],
            'message' => ['nullable', 'string', 'max:300'],
        ]);
        $offer = $negotiations->counter($offer, $user, $data);

        return response()->json([
            'message' => 'Counter-offer sent',
            'offer' => $offer,
        ], 201);
    }

    public function accept(Offer $offer, OfferNegotiationService $negotiations)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $transaction = $negotiations->accept($offer, $user);

        return response()->json([
            'message' => 'ऑफर स्वीकार कर लिया गया',
            'transaction' => $transaction->load(['listing', 'buyer', 'offer', 'offerRevision']),
        ]);
    }

    public function reject(Offer $offer, OfferNegotiationService $negotiations)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $negotiations->reject($offer, $user);

        return response()->json(['message' => 'Offer rejected']);
    }
}
