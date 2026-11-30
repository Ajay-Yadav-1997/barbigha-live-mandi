<?php

namespace App\Http\Controllers;

use App\Models\CropListing;
use App\Models\Offer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MandiRateService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MarketplaceController extends Controller
{
    public function home(): View
    {
        return view('home', [
            'stats' => [
                'farmers' => User::query()->whereIn('role', ['farmer', 'agent'])->count(),
                'buyers' => User::query()->where('role', 'buyer')->count(),
                'active_listings' => CropListing::query()->whereIn('status', ['listed', 'offers_received'])->where('is_hidden', false)->count(),
                'monthly_volume' => Transaction::query()
                    ->where('created_at', '>=', now()->startOfMonth())
                    ->sum('final_amount'),
            ],
        ]);
    }

    public function dashboard(): View|RedirectResponse
    {
        $user = Auth::user();

        if ($user->role === 'admin') {
            return redirect()->route('admin.dashboard');
        }

        if ($user->role === 'delivery_partner') {
            $deliveries = Transaction::with(['listing', 'farmer', 'buyer'])
                ->where('delivery_partner_id', $user->id)
                ->whereIn('delivery_status', ['agreed', 'picked_up'])
                ->latest()
                ->get();

            return view('market.driver-dashboard', compact('deliveries'));
        }

        if ($user->role === 'farmer') {
            $listings = CropListing::with(['pendingOffers.buyer'])
                ->where('farmer_id', $user->id)
                ->latest()
                ->get();
            $transactions = Transaction::with(['listing', 'buyer'])
                ->where('farmer_id', $user->id)
                ->latest()
                ->get();

            return view('market.dashboard', compact('listings', 'transactions'));
        }

        abort_unless($user->role === 'buyer', 403);

        $offers = Offer::with('listing.farmer')
            ->where('buyer_id', $user->id)
            ->latest()
            ->get();
        $transactions = Transaction::with(['listing', 'farmer'])
            ->where('buyer_id', $user->id)
            ->latest()
            ->get();

        return view('market.dashboard', compact('offers', 'transactions'));
    }

    public function browse(Request $request): View
    {
        $query = CropListing::with('farmer')
            ->whereIn('status', ['listed', 'offers_received'])
            ->where('is_hidden', false)
            ->latest();

        if ($request->filled('crop')) {
            $query->where('crop_name', 'like', '%' . $request->string('crop') . '%');
        }

        if ($request->filled('village')) {
            $query->where('village', 'like', '%' . $request->string('village') . '%');
        }

        return view('market.browse', [
            'listings' => $query->paginate(12)->withQueryString(),
            'crop' => $request->query('crop', ''),
            'village' => $request->query('village', ''),
        ]);
    }

    public function createListing(): View
    {
        abort_unless(Auth::user()->role === 'farmer', 403);

        return view('market.create-listing');
    }

    public function storeListing(Request $request, MandiRateService $rates): RedirectResponse
    {
        $farmer = $request->user();
        abort_unless($farmer->role === 'farmer', 403);

        $data = $request->validate([
            'crop_name' => ['required', 'string', 'max:100'],
            'crop_type' => ['nullable', 'string', 'max:50'],
            'quantity_quintal' => ['required', 'numeric', 'min:0.5', 'max:500'],
            'village' => ['required', 'string', 'max:100'],
            'expected_price' => ['nullable', 'numeric', 'min:0'],
            'quality_grade' => ['nullable', 'in:A,B,C'],
            'notes' => ['nullable', 'string', 'max:500'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $photoPath = $data['photo']->store('crop-photos', config('filesystems.upload_disk'));
        unset($data['photo']);

        $reference = $rates->getReferenceRate($data['crop_name'], $farmer->district);

        $listing = CropListing::create([
            ...$data,
            'farmer_id' => $farmer->id,
            'district' => $farmer->district ?: 'Sheikhpura',
            'photo_path' => $photoPath,
            'reference_price_per_quintal' => $reference['reference_price'],
            'floor_price_per_quintal' => $reference['floor_price'],
            'mandi_market' => $reference['mandi_market'],
            'quality_grade' => $data['quality_grade'] ?? 'A',
            'status' => 'listed',
        ]);

        return redirect()
            ->route('listings.show', $listing)
            ->with('status', 'Your crop listing is now available to buyers.');
    }

    public function cancelListing(CropListing $listing): RedirectResponse
    {
        $user = Auth::user();

        DB::transaction(function () use ($listing, $user): void {
            $lockedListing = CropListing::query()->lockForUpdate()->findOrFail($listing->id);

            abort_unless($user->role === 'farmer' && $lockedListing->farmer_id === $user->id, 403);
            abort_unless(in_array($lockedListing->status, ['listed', 'offers_received'], true), 409, 'This listing can no longer be cancelled.');

            $lockedListing->update(['status' => 'cancelled']);
            $lockedListing->offers()->where('status', 'pending')->update(['status' => 'rejected']);
        });

        return redirect()->route('dashboard')->with('status', 'Your listing has been cancelled.');
    }

    public function showListing(CropListing $listing): View
    {
        $user = Auth::user();
        abort_if($listing->is_hidden && (! $user || ($user->id !== $listing->farmer_id && $user->role !== 'admin')), 404);

        $listing->load('farmer');
        $isOwner = $user && $listing->farmer_id === $user->id;
        $offers = $isOwner
            ? $listing->offers()->with('buyer')->latest()->get()
            : collect();
        $myOffer = $user && $user->role === 'buyer'
            ? $listing->offers()->where('buyer_id', $user->id)->first()
            : null;

        return view('market.show-listing', compact('listing', 'isOwner', 'offers', 'myOffer'));
    }

    public function storeOffer(Request $request, CropListing $listing): RedirectResponse
    {
        $buyer = $request->user();
        abort_unless($buyer->role === 'buyer', 403);
        abort_if($listing->is_hidden, 404);
        abort_if($listing->farmer_id === $buyer->id, 403, 'You cannot make an offer on your own listing.');
        abort_unless(in_array($listing->status, ['listed', 'offers_received'], true), 409, 'This listing is no longer open for offers.');

        $data = $request->validate([
            'price_per_quintal' => ['required', 'numeric', 'min:100'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'loading_cost' => ['nullable', 'numeric', 'min:0'],
            'other_cost' => ['nullable', 'numeric', 'min:0'],
            'message' => ['nullable', 'string', 'max:300'],
        ]);

        $transport = (float) ($data['transport_cost'] ?? 0);
        $loading = (float) ($data['loading_cost'] ?? 0);
        $other = (float) ($data['other_cost'] ?? 0);

        if ($listing->floor_price_per_quintal !== null
            && (float) $data['price_per_quintal'] < (float) $listing->floor_price_per_quintal) {
            return back()->withInput()->withErrors([
                'price_per_quintal' => 'The bid is below the official mandi floor of ₹'
                    . number_format((float) $listing->floor_price_per_quintal, 2)
                    . ' per quintal.',
            ]);
        }

        Offer::updateOrCreate(
            ['crop_listing_id' => $listing->id, 'buyer_id' => $buyer->id],
            [
                'price_per_quintal' => $data['price_per_quintal'],
                'transport_cost' => $transport,
                'loading_cost' => $loading,
                'other_cost' => $other,
                'net_amount' => Offer::calculateNet(
                    (float) $listing->quantity_quintal,
                    (float) $data['price_per_quintal'],
                    $transport,
                    $loading,
                    $other,
                ),
                'message' => $data['message'] ?? null,
                'status' => 'pending',
                'expires_at' => now()->addDays(3),
            ],
        );

        if ($listing->status === 'listed') {
            $listing->update(['status' => 'offers_received']);
        }

        return redirect()->route('listings.show', $listing)->with('status', 'Your offer has been sent to the farmer.');
    }

    public function acceptOffer(Offer $offer): RedirectResponse
    {
        $user = Auth::user();

        DB::transaction(function () use ($offer, $user): void {
            $lockedOffer = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            $listing = CropListing::query()->lockForUpdate()->findOrFail($lockedOffer->crop_listing_id);

            abort_unless($user->role === 'farmer' && $listing->farmer_id === $user->id, 403);
            abort_if($listing->is_hidden, 409, 'This listing is hidden from the marketplace.');
            abort_unless($lockedOffer->status === 'pending', 409, 'This offer is no longer pending.');
            abort_unless(in_array($listing->status, ['listed', 'offers_received'], true), 409, 'This listing is no longer open.');
            abort_unless(
                $listing->floor_price_per_quintal === null
                    || (float) $lockedOffer->price_per_quintal >= (float) $listing->floor_price_per_quintal,
                422,
                'This offer is below the official mandi floor.'
            );

            Transaction::create([
                'crop_listing_id' => $listing->id,
                'offer_id' => $lockedOffer->id,
                'farmer_id' => $user->id,
                'buyer_id' => $lockedOffer->buyer_id,
                'agreed_price_per_quintal' => $lockedOffer->price_per_quintal,
                'agreed_quantity' => $listing->quantity_quintal,
                'transport_cost' => $lockedOffer->transport_cost,
                'loading_cost' => $lockedOffer->loading_cost,
                'other_deductions' => $lockedOffer->other_cost,
                'final_amount' => $lockedOffer->net_amount,
                'status' => 'accepted',
            ]);

            $lockedOffer->update(['status' => 'accepted']);
            $listing->update(['status' => 'accepted']);

            Offer::query()
                ->where('crop_listing_id', $listing->id)
                ->whereKeyNot($lockedOffer->id)
                ->where('status', 'pending')
                ->update(['status' => 'rejected']);
        });

        return redirect()->route('dashboard')->with('status', 'Offer accepted. The transaction has been created.');
    }

    public function rejectOffer(Offer $offer): RedirectResponse
    {
        $user = Auth::user();
        $listing = $offer->listing;

        abort_unless($user->role === 'farmer' && $listing->farmer_id === $user->id, 403);
        abort_unless($offer->status === 'pending', 409, 'This offer is no longer pending.');

        $offer->update(['status' => 'rejected']);

        if ($listing->status === 'offers_received' && ! $listing->pendingOffers()->exists()) {
            $listing->update(['status' => 'listed']);
        }

        return redirect()->route('dashboard')->with('status', 'Offer declined.');
    }

    public function showDelivery(Transaction $transaction): View
    {
        $user = Auth::user();
        $isFarmer = $user->role === 'farmer' && $transaction->farmer_id === $user->id;
        $isBuyer = $user->role === 'buyer' && $transaction->buyer_id === $user->id;
        $isAssignedDriver = $user->role === 'delivery_partner'
            && $user->is_verified
            && $user->is_active
            && $transaction->delivery_partner_id === $user->id;
        abort_unless($isFarmer || $isBuyer || $isAssignedDriver, 403);

        $transaction->load(['listing', 'farmer', 'buyer', 'deliveryPartner']);
        $deliveryPartners = $user->role === 'buyer'
            ? $user->managedDeliveryDrivers()
                ->where('users.is_verified', true)
                ->where('users.is_active', true)
                ->orderBy('users.name')
                ->get()
            : collect();

        return view('market.delivery', compact('transaction', 'deliveryPartners'));
    }

    public function storeDeliveryQuote(Request $request, Transaction $transaction): RedirectResponse
    {
        $buyer = $request->user();
        abort_unless($buyer->role === 'buyer' && $transaction->buyer_id === $buyer->id, 403);

        $data = $request->validate([
            'delivery_partner_id' => ['required', 'integer', 'exists:users,id'],
            'delivery_destination' => ['required', 'string', 'max:200'],
            'delivery_distance_km' => ['required', 'numeric', 'gt:0', 'max:2000'],
            'delivery_rate_per_km' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'delivery_handling_fee' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'delivery_toll_fee' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        DB::transaction(function () use ($data, $transaction, $buyer): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless(
                $lockedTransaction->buyer_id === $buyer->id
                    && in_array($lockedTransaction->delivery_status, ['not_requested', 'quoted'], true),
                409,
                'A delivery quote cannot be changed after the farmer accepts it.'
            );

            $deliveryPartner = $buyer->managedDeliveryDrivers()
                ->whereKey($data['delivery_partner_id'])
                ->where('users.role', 'delivery_partner')
                ->where('users.is_verified', true)
                ->where('users.is_active', true)
                ->firstOrFail();
            $handling = (float) ($data['delivery_handling_fee'] ?? 0);
            $tolls = (float) ($data['delivery_toll_fee'] ?? 0);
            $fee = round(
                ((float) $data['delivery_distance_km'] * (float) $data['delivery_rate_per_km'])
                    + $handling
                    + $tolls,
                2
            );

            $lockedTransaction->update([
                ...$data,
                'delivery_partner_id' => $deliveryPartner->id,
                'delivery_partner_name' => $deliveryPartner->name,
                'delivery_partner_phone' => $deliveryPartner->phone,
                'delivery_vehicle' => trim(($deliveryPartner->vehicle_type ?? '') . ' ' . ($deliveryPartner->vehicle_registration ?? '')),
                'delivery_handling_fee' => $handling,
                'delivery_toll_fee' => $tolls,
                'delivery_fee' => $fee,
                'delivery_status' => 'quoted',
                'delivery_quoted_at' => now(),
            ]);
        });

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Delivery quote sent to the farmer for approval.');
    }

    public function acceptDeliveryQuote(Transaction $transaction): RedirectResponse
    {
        $farmer = Auth::user();
        abort_unless($farmer->role === 'farmer' && $transaction->farmer_id === $farmer->id, 403);

        DB::transaction(function () use ($transaction, $farmer): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless(
                $lockedTransaction->farmer_id === $farmer->id
                    && $lockedTransaction->delivery_status === 'quoted',
                409,
                'There is no delivery quote waiting for approval.'
            );

            $lockedTransaction->update(['delivery_status' => 'agreed']);
        });

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Delivery quote approved. The buyer is responsible for the full delivery fee.');
    }

    public function confirmDeliveryPickup(Transaction $transaction): RedirectResponse
    {
        $farmer = Auth::user();
        abort_unless($farmer->role === 'farmer' && $transaction->farmer_id === $farmer->id, 403);

        DB::transaction(function () use ($transaction, $farmer): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless(
                $lockedTransaction->farmer_id === $farmer->id
                    && $lockedTransaction->delivery_status === 'agreed',
                409,
                'The delivery quote must be approved before pickup.'
            );

            $lockedTransaction->update([
                'delivery_status' => 'picked_up',
                'delivery_picked_up_at' => now(),
            ]);
        });

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Crop pickup recorded.');
    }

    public function confirmDelivery(Request $request, Transaction $transaction): RedirectResponse
    {
        $buyer = $request->user();
        abort_unless($buyer->role === 'buyer' && $transaction->buyer_id === $buyer->id, 403);

        $data = $request->validate([
            'delivery_proof' => ['required', 'image', 'max:4096'],
        ]);

        DB::transaction(function () use ($data, $transaction, $buyer): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless(
                $lockedTransaction->buyer_id === $buyer->id
                    && $lockedTransaction->delivery_status === 'picked_up',
                409,
                'The crop must be picked up before delivery can be confirmed.'
            );

            $path = $data['delivery_proof']->store('delivery-proofs', config('filesystems.upload_disk'));
            $lockedTransaction->update([
                'delivery_proof_path' => $path,
                'delivery_status' => 'delivered',
                'delivery_delivered_at' => now(),
                'delivery_tracking_stopped_at' => $lockedTransaction->delivery_tracking_started_at
                    && ! $lockedTransaction->delivery_tracking_stopped_at
                    ? now()
                    : $lockedTransaction->delivery_tracking_stopped_at,
            ]);
        });

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Delivery recorded. Record the direct payment to the driver when it is paid.');
    }

    public function recordDeliveryPayment(Request $request, Transaction $transaction): RedirectResponse
    {
        $buyer = $request->user();
        abort_unless($buyer->role === 'buyer' && $transaction->buyer_id === $buyer->id, 403);

        $data = $request->validate([
            'delivery_payment_method' => ['required', 'in:cash,upi'],
            'delivery_payment_reference' => ['required_if:delivery_payment_method,upi', 'nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($data, $transaction, $buyer): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless(
                $lockedTransaction->buyer_id === $buyer->id
                    && $lockedTransaction->delivery_status === 'delivered',
                409,
                'Delivery must be confirmed before its payment can be recorded.'
            );

            $lockedTransaction->update([
                'delivery_status' => 'paid',
                'delivery_payment_method' => $data['delivery_payment_method'],
                'delivery_payment_reference' => $data['delivery_payment_reference'] ?? null,
                'delivery_paid_at' => now(),
            ]);
        });

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Delivery payment recorded. The app does not transfer money automatically.');
    }
}
