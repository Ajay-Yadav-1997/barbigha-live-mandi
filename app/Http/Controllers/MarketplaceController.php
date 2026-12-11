<?php

namespace App\Http\Controllers;

use App\Models\Commission;
use App\Models\CropListing;
use App\Models\Offer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DealEventService;
use App\Services\DealLifecycleService;
use App\Services\MandiRateService;
use App\Services\OfferNegotiationService;
use App\Services\SubscriptionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

        $commissions = Commission::query()
            ->with(['transaction.listing', 'paymentRequest'])
            ->where('payer_user_id', $user->id)
            ->latest('calculated_at')
            ->get();

        if ($user->role === 'farmer') {
            $listings = CropListing::with(['pendingOffers.buyer'])
                ->where('farmer_id', $user->id)
                ->latest()
                ->get();
            $transactions = Transaction::with(['listing', 'buyer'])
                ->where('farmer_id', $user->id)
                ->latest()
                ->get();

            return view('market.dashboard', compact('listings', 'transactions', 'commissions'));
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

        return view('market.dashboard', compact('offers', 'transactions', 'commissions'));
    }

    public function browse(Request $request): View
    {
        $query = CropListing::with('farmer')
            ->whereIn('status', ['listed', 'offers_received'])
            ->where('is_hidden', false)
            ->latest();

        if ($request->filled('crop')) {
            $query->where('crop_name', 'like', '%'.$request->string('crop').'%');
        }

        if ($request->filled('village')) {
            $query->where('village', 'like', '%'.$request->string('village').'%');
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

    public function storeListing(
        Request $request,
        MandiRateService $rates,
        SubscriptionService $subscriptions,
    ): RedirectResponse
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

        $photo = $data['photo'];
        unset($data['photo']);

        $reference = $rates->getReferenceRate($data['crop_name'], $farmer->district);
        $photoPath = $photo->store('crop-photos', config('filesystems.upload_disk'));
        abort_if($photoPath === false, 500, 'Crop photo could not be stored.');
        $saved = false;

        try {
            $listing = DB::transaction(function () use ($data, $farmer, $reference, $photoPath, $subscriptions): CropListing {
                $lockedFarmer = User::query()->lockForUpdate()->findOrFail($farmer->id);
                $subscriptions->assertCanCreateListing($lockedFarmer);

                return CropListing::create([
                    ...$data,
                    'farmer_id' => $lockedFarmer->id,
                    'district' => $lockedFarmer->district ?: 'Sheikhpura',
                    'photo_path' => $photoPath,
                    'reference_price_per_quintal' => $reference['reference_price'],
                    'floor_price_per_quintal' => $reference['floor_price'],
                    'mandi_market' => $reference['mandi_market'],
                    'quality_grade' => $data['quality_grade'] ?? 'A',
                    'status' => 'listed',
                ]);
            });
            $saved = true;
        } finally {
            if (! $saved) {
                Storage::disk(config('filesystems.upload_disk'))->delete($photoPath);
            }
        }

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
            foreach ($lockedListing->offers()->where('status', 'pending')->lockForUpdate()->get() as $offer) {
                $offer->revisions()
                    ->where('status', 'pending')
                    ->update(['status' => 'rejected', 'responded_at' => now()]);
                $offer->update([
                    'status' => 'rejected',
                    'pending_recipient_id' => null,
                ]);
            }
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
            ? $listing->offers()->with(['buyer', 'revisions.proposer', 'revisions.recipient'])->latest()->get()
            : collect();
        $myOffer = $user && $user->role === 'buyer'
            ? $listing->offers()
                ->with(['revisions.proposer', 'revisions.recipient'])
                ->where('buyer_id', $user->id)
                ->first()
            : null;

        return view('market.show-listing', compact('listing', 'isOwner', 'offers', 'myOffer'));
    }

    public function storeOffer(
        Request $request,
        CropListing $listing,
        OfferNegotiationService $negotiations,
    ): RedirectResponse {
        $buyer = $request->user();
        $data = $request->validate([
            'price_per_quintal' => ['required', 'numeric', 'min:100'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'loading_cost' => ['nullable', 'numeric', 'min:0'],
            'other_cost' => ['nullable', 'numeric', 'min:0'],
            'message' => ['nullable', 'string', 'max:300'],
        ]);

        $negotiations->submitBuyerOffer($listing, $buyer, $data);

        return redirect()->route('listings.show', $listing)->with('status', 'Your offer has been sent to the farmer.');
    }

    public function counterOffer(
        Request $request,
        Offer $offer,
        OfferNegotiationService $negotiations,
    ): RedirectResponse {
        $data = $request->validate([
            'price_per_quintal' => ['required', 'numeric', 'min:100'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'loading_cost' => ['nullable', 'numeric', 'min:0'],
            'other_cost' => ['nullable', 'numeric', 'min:0'],
            'message' => ['nullable', 'string', 'max:300'],
        ]);
        $negotiations->counter($offer, $request->user(), $data);

        return redirect()->route('listings.show', $offer->crop_listing_id)
            ->with('status', 'Your counter-offer has been sent.');
    }

    public function acceptOffer(Offer $offer, OfferNegotiationService $negotiations): RedirectResponse
    {
        $negotiations->accept($offer, Auth::user());

        return redirect()->route('dashboard')->with('status', 'Offer accepted. The transaction has been created.');
    }

    public function rejectOffer(Offer $offer, OfferNegotiationService $negotiations): RedirectResponse
    {
        $negotiations->reject($offer, Auth::user());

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

        $transaction->load(['listing', 'farmer', 'buyer', 'deliveryPartner', 'events.actor', 'invoices']);
        $deliveryPartners = $user->role === 'buyer'
            ? $user->managedDeliveryDrivers()
                ->where('users.is_verified', true)
                ->where('users.is_active', true)
                ->orderBy('users.name')
                ->get()
            : collect();

        return view('market.delivery', compact('transaction', 'deliveryPartners'));
    }

    public function cancelDeal(Request $request, Transaction $transaction, DealLifecycleService $lifecycle): RedirectResponse
    {
        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:500'],
        ]);

        $lifecycle->cancelByParticipant($transaction, $request->user(), $data['cancellation_reason']);

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Deal cancelled. The reason has been recorded.');
    }

    public function storeDeliveryQuote(Request $request, Transaction $transaction, DealEventService $dealEvents): RedirectResponse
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

        DB::transaction(function () use ($data, $transaction, $buyer, $dealEvents): void {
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
            $previousStatus = $lockedTransaction->delivery_status;

            $lockedTransaction->update([
                ...$data,
                'delivery_partner_id' => $deliveryPartner->id,
                'delivery_partner_name' => $deliveryPartner->name,
                'delivery_partner_phone' => $deliveryPartner->phone,
                'delivery_vehicle' => trim(($deliveryPartner->vehicle_type ?? '').' '.($deliveryPartner->vehicle_registration ?? '')),
                'delivery_handling_fee' => $handling,
                'delivery_toll_fee' => $tolls,
                'delivery_fee' => $fee,
                'delivery_status' => 'quoted',
                'delivery_quoted_at' => now(),
            ]);
            $dealEvents->record(
                $lockedTransaction,
                $buyer,
                'delivery_quote_submitted',
                'delivery',
                $previousStatus,
                'quoted',
            );
        });

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Delivery quote sent to the farmer for approval.');
    }

    public function acceptDeliveryQuote(Transaction $transaction, DealEventService $dealEvents): RedirectResponse
    {
        $farmer = Auth::user();
        abort_unless($farmer->role === 'farmer' && $transaction->farmer_id === $farmer->id, 403);

        DB::transaction(function () use ($transaction, $farmer, $dealEvents): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless(
                $lockedTransaction->farmer_id === $farmer->id
                    && $lockedTransaction->delivery_status === 'quoted',
                409,
                'There is no delivery quote waiting for approval.'
            );

            $previousStatus = $lockedTransaction->delivery_status;
            $previousDealStatus = $lockedTransaction->status;
            $lockedTransaction->update([
                'delivery_status' => 'agreed',
                'status' => 'pickup_scheduled',
            ]);
            $dealEvents->record(
                $lockedTransaction,
                $farmer,
                'delivery_assigned',
                'delivery',
                $previousStatus,
                'agreed',
            );
            $dealEvents->record(
                $lockedTransaction,
                $farmer,
                'delivery_assigned',
                'deal',
                $previousDealStatus,
                'pickup_scheduled',
            );
        });

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Delivery quote approved. The buyer is responsible for the full delivery fee.');
    }

    public function confirmDeliveryPickup(Transaction $transaction, DealEventService $dealEvents): RedirectResponse
    {
        $farmer = Auth::user();
        abort_unless($farmer->role === 'farmer' && $transaction->farmer_id === $farmer->id, 403);

        DB::transaction(function () use ($transaction, $farmer, $dealEvents): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless(
                $lockedTransaction->farmer_id === $farmer->id
                    && $lockedTransaction->delivery_status === 'agreed',
                409,
                'The delivery quote must be approved before pickup.'
            );

            $previousStatus = $lockedTransaction->delivery_status;
            $lockedTransaction->update([
                'delivery_status' => 'picked_up',
                'delivery_picked_up_at' => now(),
            ]);
            $dealEvents->record(
                $lockedTransaction,
                $farmer,
                'crop_picked_up',
                'delivery',
                $previousStatus,
                'picked_up',
            );
        });

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Crop pickup recorded.');
    }

    public function confirmDelivery(Request $request, Transaction $transaction, DealEventService $dealEvents): RedirectResponse
    {
        $buyer = $request->user();
        abort_unless($buyer->role === 'buyer' && $transaction->buyer_id === $buyer->id, 403);

        $data = $request->validate([
            'delivery_proof' => ['required', 'image', 'max:4096'],
        ]);

        DB::transaction(function () use ($data, $transaction, $buyer, $dealEvents): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless(
                $lockedTransaction->buyer_id === $buyer->id
                    && $lockedTransaction->delivery_status === 'picked_up',
                409,
                'The crop must be picked up before delivery can be confirmed.'
            );

            $path = $data['delivery_proof']->store('delivery-proofs', config('filesystems.upload_disk'));
            $previousStatus = $lockedTransaction->delivery_status;
            $previousDealStatus = $lockedTransaction->status;
            $lockedTransaction->update([
                'delivery_proof_path' => $path,
                'delivery_status' => 'delivered',
                'status' => 'completed',
                'delivery_delivered_at' => now(),
                'delivery_tracking_stopped_at' => $lockedTransaction->delivery_tracking_started_at
                    && ! $lockedTransaction->delivery_tracking_stopped_at
                    ? now()
                    : $lockedTransaction->delivery_tracking_stopped_at,
            ]);
            $lockedTransaction->listing()->lockForUpdate()->firstOrFail()->update(['status' => 'completed']);
            $dealEvents->record(
                $lockedTransaction,
                $buyer,
                'delivery_completed',
                'delivery',
                $previousStatus,
                'delivered',
            );
            $dealEvents->record(
                $lockedTransaction,
                $buyer,
                'deal_completed',
                'deal',
                $previousDealStatus,
                'completed',
            );
        });

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Delivery confirmed. The deal is complete; record the direct driver payment separately.');
    }

    public function recordDeliveryPayment(Request $request, Transaction $transaction, DealEventService $dealEvents): RedirectResponse
    {
        $buyer = $request->user();
        abort_unless($buyer->role === 'buyer' && $transaction->buyer_id === $buyer->id, 403);

        $data = $request->validate([
            'delivery_payment_method' => ['required', 'in:cash,upi'],
            'delivery_payment_reference' => ['required_if:delivery_payment_method,upi', 'nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($data, $transaction, $buyer, $dealEvents): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            abort_unless(
                $lockedTransaction->buyer_id === $buyer->id
                    && $lockedTransaction->delivery_status === 'delivered',
                409,
                'Delivery must be confirmed before its payment can be recorded.'
            );

            $previousStatus = $lockedTransaction->delivery_status;
            $lockedTransaction->update([
                'delivery_status' => 'paid',
                'delivery_payment_method' => $data['delivery_payment_method'],
                'delivery_payment_reference' => $data['delivery_payment_reference'] ?? null,
                'delivery_paid_at' => now(),
            ]);
            $dealEvents->record(
                $lockedTransaction,
                $buyer,
                'driver_payment_recorded',
                'delivery',
                $previousStatus,
                'paid',
                ['method' => $data['delivery_payment_method'], 'verified' => false],
            );
        });

        return redirect()->route('transactions.delivery', $transaction)
            ->with('status', 'Delivery payment recorded. The app does not transfer money automatically.');
    }
}
