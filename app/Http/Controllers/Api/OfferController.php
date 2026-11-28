<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CropListing;
use App\Models\Offer;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OfferController extends Controller
{
    /**
     * Buyer places / updates an offer
     * POST /api/offers
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        if ($user->role !== 'buyer') {
            return response()->json(['error' => 'Only buyers can place offers'], 403);
        }

        $data = $request->validate([
            'crop_listing_id'  => 'required|exists:crop_listings,id',
            'price_per_quintal'=> 'required|numeric|min:100',
            'transport_cost'   => 'nullable|numeric|min:0',
            'loading_cost'     => 'nullable|numeric|min:0',
            'other_cost'       => 'nullable|numeric|min:0',
            'message'          => 'nullable|string|max:300',
        ]);

        $listing = CropListing::findOrFail($data['crop_listing_id']);
        if ($listing->is_hidden) {
            return response()->json(['error' => 'Listing is not available'], 404);
        }
        if (!in_array($listing->status, ['listed', 'offers_received'])) {
            return response()->json(['error' => 'Listing is not open for offers'], 400);
        }
        if ($listing->floor_price_per_quintal !== null
            && (float) $data['price_per_quintal'] < (float) $listing->floor_price_per_quintal) {
            return response()->json([
                'error' => 'Bid is below the official mandi floor',
                'floor_price_per_quintal' => (float) $listing->floor_price_per_quintal,
            ], 422);
        }

        $transport = $data['transport_cost'] ?? 0;
        $loading   = $data['loading_cost'] ?? 0;
        $other     = $data['other_cost'] ?? 0;
        $net = Offer::calculateNet(
            (float) $listing->quantity_quintal,
            $data['price_per_quintal'],
            $transport, $loading, $other
        );

        $offer = Offer::updateOrCreate(
            [
                'crop_listing_id' => $listing->id,
                'buyer_id'        => $user->id,
            ],
            [
                'price_per_quintal' => $data['price_per_quintal'],
                'transport_cost'    => $transport,
                'loading_cost'      => $loading,
                'other_cost'        => $other,
                'net_amount'        => $net,
                'message'           => $data['message'] ?? null,
                'status'            => 'pending',
                'expires_at'        => now()->addDays(3),
            ]
        );

        if ($listing->status === 'listed') {
            $listing->update(['status' => 'offers_received']);
        }

        // TODO: notify farmer (SMS / WhatsApp / push)

        return response()->json([
            'message' => 'ऑफर भेज दिया गया',
            'offer'   => $offer->load('buyer'),
        ], 201);
    }

    /**
     * Farmer accepts an offer
     * POST /api/offers/{offer}/accept
     */
    public function accept(Offer $offer)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $listing = $offer->listing;

        if ($listing->farmer_id !== $user->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        if ($listing->is_hidden) {
            return response()->json(['error' => 'Listing is hidden from the marketplace'], 409);
        }
        if ($offer->status !== 'pending') {
            return response()->json(['error' => 'Offer is not pending'], 400);
        }
        if ($listing->floor_price_per_quintal !== null
            && (float) $offer->price_per_quintal < (float) $listing->floor_price_per_quintal) {
            return response()->json([
                'error' => 'Offer is below the official mandi floor',
            ], 422);
        }

        $transaction = DB::transaction(function () use ($offer, $listing, $user) {
            $tx = Transaction::create([
                'crop_listing_id'          => $listing->id,
                'offer_id'                 => $offer->id,
                'farmer_id'                => $user->id,
                'buyer_id'                 => $offer->buyer_id,
                'agreed_price_per_quintal' => $offer->price_per_quintal,
                'agreed_quantity'          => $listing->quantity_quintal,
                'transport_cost'           => $offer->transport_cost,
                'loading_cost'             => $offer->loading_cost,
                'other_deductions'         => $offer->other_cost,
                'final_amount'             => $offer->net_amount,
                'status'                   => 'accepted',
            ]);

            $offer->update(['status' => 'accepted']);
            $listing->update(['status' => 'accepted']);

            // Reject other pending offers
            Offer::where('crop_listing_id', $listing->id)
                ->where('id', '!=', $offer->id)
                ->where('status', 'pending')
                ->update(['status' => 'rejected']);

            return $tx;
        });

        // TODO: notify buyer

        return response()->json([
            'message'     => 'ऑफर स्वीकार कर लिया गया',
            'transaction' => $transaction->load(['listing', 'buyer', 'offer']),
        ]);
    }
}