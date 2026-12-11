<?php

namespace App\Http\Controllers;

use App\Models\AdminActivityLog;
use App\Models\Commission;
use App\Models\CropListing;
use App\Models\ManualPaymentTransaction;
use App\Models\Offer;
use App\Models\Refund;
use App\Models\RefundCase;
use App\Models\UserSubscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DealLifecycleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function dashboard(): View
    {
        $stats = [
            'users' => User::query()->count(),
            'active_users' => User::query()->where('is_active', true)->count(),
            'suspended_users' => User::query()->where('is_active', false)->count(),
            'pending_drivers' => User::query()->where('role', 'delivery_p artner')->where('is_verified', false)->count(),
            'active_listings' => CropListing::query()->whereIn('status', ['listed', 'offers_received'])->where('is_hidden', false)->count(),
            'hidden_listings' => CropListing::query()->where('is_hidden', true)->count(),
            'pending_offers' => Offer::query()->where('status', 'pending')->count(),
            'transactions' => Transaction::query()->count(),
            'active_deliveries' => Transaction::query()->whereIn('delivery_status', ['agreed', 'picked_up'])->count(),
            'recorded_driver_payments' => Transaction::query()->where('delivery_status', 'paid')->sum('delivery_fee'),
            'commission_generated' => Commission::query()->sum('commission_amount'),
            'commission_collected' => max(
                0,
                (float) Commission::query()->whereIn('payment_status', ['paid', 'refunded'])->sum('commission_amount')
                    - (float) Refund::query()->sum('amount'),
            ),
            'commission_pending' => Commission::query()->where('payment_status', 'pending')->sum('commission_amount'),
            'pending_refund_cases' => RefundCase::query()
                ->whereIn('status', ['pending_review', 'partially_refunded'])
                ->count(),
            'verified_refunds' => Refund::query()->sum('amount'),
            'pending_payment_verifications' => ManualPaymentTransaction::query()
                ->where('payment_transactions.status', 'pending_verification')
                ->count(),
            'pending_payment_amount' => ManualPaymentTransaction::query()
                ->where('payment_transactions.status', 'pending_verification')
                ->join('payment_requests', 'payment_requests.id', '=', 'payment_transactions.payment_request_id')
                ->sum('payment_requests.amount'),
            'subscription_revenue' => ManualPaymentTransaction::query()
                ->where('payment_transactions.status', 'verified')
                ->join('payment_requests', 'payment_requests.id', '=', 'payment_transactions.payment_request_id')
                ->where('payment_requests.purpose', 'subscription')
                ->sum('payment_requests.amount'),
            'active_subscriptions' => UserSubscription::query()
                ->where('status', 'active')
                ->where('starts_at', '<=', now())
                ->where('expires_at', '>', now())
                ->count(),
            'pending_subscriptions' => UserSubscription::query()
                ->where('status', 'pending_payment')
                ->count(),
            'expired_subscriptions' => UserSubscription::query()
                ->where(function ($subscriptions): void {
                    $subscriptions->where('status', 'expired')
                        ->orWhere(function ($subscriptions): void {
                            $subscriptions->where('status', 'active')
                                ->where('expires_at', '<=', now());
                        });
                })
                ->count(),
        ];

        $recentTransactions = Transaction::query()
            ->with(['listing', 'farmer', 'buyer'])
            ->latest()
            ->limit(8)
            ->get();
        $recentActivity = AdminActivityLog::query()
            ->with('actor')
            ->latest()
            ->limit(8)
            ->get();

        return view('admin.dashboard', compact('stats', 'recentTransactions', 'recentActivity'));
    }

    public function users(Request $request): View
    {
        $roles = ['farmer', 'buyer', 'agent', 'delivery_partner', 'admin'];
        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', Rule::in($roles)],
            'account_status' => ['nullable', Rule::in(['active', 'suspended'])],
        ]);
        $query = User::query()->latest();

        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(function ($users) use ($search): void {
                $users->where('name', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        if (\in_array($request->query('role'), $roles, true)) {
            $query->where('role', $request->query('role'));
        }

        if (\in_array($request->query('account_status'), ['active', 'suspended'], true)) {
            $query->where('is_active', $request->query('account_status') === 'active');
        }

        return view('admin.users', [
            'users' => $query->paginate(20)->withQueryString(),
            'roles' => $roles,
            'filters' => [
                'q' => $request->query('q', ''),
                'role' => $request->query('role', ''),
                'account_status' => $request->query('account_status', ''),
            ],
        ]);
    }

    public function updateUserStatus(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);
        $isActive = (bool) $data['is_active'];

        abort_if($user->role === 'admin', 409, 'Admin accounts cannot be suspended from this panel.');

        DB::transaction(function () use ($user, $isActive): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if($lockedUser->role === 'admin', 409, 'Admin accounts cannot be suspended from this panel.');

            $lockedUser->update(['is_active' => $isActive]);
            if (! $isActive) {
                $lockedUser->tokens()->delete();
            }
            $this->recordActivity(
                $isActive ? 'user.reactivated' : 'user.suspended',
                $lockedUser,
                $isActive ? 'Account reactivated.' : 'Account suspended.'
            );
        });

        return redirect()->route('admin.users.index')
            ->with('status', $isActive ? 'Account reactivated.' : 'Account suspended.');
    }

    public function deliveryPartners(): View
    {
        $deliveryPartners = User::query()
            ->where('role', 'delivery_partner')
            ->withCount([
                'deliveryTransactions as active_deliveries_count' => fn ($query) => $query
                    ->whereIn('delivery_status', ['agreed', 'picked_up']),
            ])
            ->latest()
            ->paginate(20);

        return view('admin.delivery-partners', compact('deliveryPartners'));
    }

    public function verifyDeliveryPartner(Request $request, User $partner): RedirectResponse
    {
        $request->validate([
            'confirm_vehicle_check' => ['required', 'accepted'],
        ]);

        abort_unless($partner->role === 'delivery_partner', 404);
        abort_if(! $partner->is_active, 409, 'Reactivate this account before approving the driver.');

        DB::transaction(function () use ($partner): void {
            $lockedPartner = User::query()->lockForUpdate()->findOrFail($partner->id);
            abort_unless($lockedPartner->role === 'delivery_partner' && $lockedPartner->is_active, 409);

            $lockedPartner->update(['is_verified' => true]);
            $this->recordActivity(
                'driver.approved',
                $lockedPartner,
                'Driver and vehicle documents were confirmed offline.'
            );
        });

        return redirect()->route('admin.delivery-partners.index')
            ->with('status', 'Delivery partner approved.');
    }

    public function listings(Request $request): View
    {
        $statuses = ['draft', 'listed', 'offers_received', 'accepted', 'picked_up', 'completed', 'cancelled'];
        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in($statuses)],
            'visibility' => ['nullable', Rule::in(['visible', 'hidden'])],
        ]);
        $query = CropListing::query()->with('farmer')->latest();

        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(function ($listings) use ($search): void {
                $listings->where('crop_name', 'like', '%'.$search.'%')
                    ->orWhere('village', 'like', '%'.$search.'%')
                    ->orWhere('district', 'like', '%'.$search.'%')
                    ->orWhereHas('farmer', fn ($farmer) => $farmer->where('name', 'like', '%'.$search.'%'));
            });
        }

        if (\in_array($request->query('status'), $statuses, true)) {
            $query->where('status', $request->query('status'));
        }

        if (\in_array($request->query('visibility'), ['visible', 'hidden'], true)) {
            $query->where('is_hidden', $request->query('visibility') === 'hidden');
        }

        return view('admin.listings', [
            'listings' => $query->paginate(20)->withQueryString(),
            'statuses' => $statuses,
            'filters' => [
                'q' => $request->query('q', ''),
                'status' => $request->query('status', ''),
                'visibility' => $request->query('visibility', ''),
            ],
        ]);
    }

    public function updateListingVisibility(Request $request, CropListing $listing): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['hide', 'restore'])],
            'moderation_note' => ['required_if:action,hide', 'nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($data, $listing): void {
            $lockedListing = CropListing::query()->lockForUpdate()->findOrFail($listing->id);

            if ($data['action'] === 'hide') {
                abort_unless(
                    \in_array($lockedListing->status, ['listed', 'offers_received'], true),
                    409,
                    'Only open listings can be hidden.'
                );
                abort_if($lockedListing->is_hidden, 409, 'This listing is already hidden.');

                $lockedListing->update([
                    'is_hidden' => true,
                    'moderation_note' => $data['moderation_note'],
                    'moderated_by' => Auth::id(),
                    'moderated_at' => now(),
                ]);
                $this->recordActivity('listing.hidden', $lockedListing, $data['moderation_note']);
            } else {
                abort_unless($lockedListing->is_hidden, 409, 'This listing is already visible.');

                $lockedListing->update([
                    'is_hidden' => false,
                    'moderated_by' => Auth::id(),
                    'moderated_at' => now(),
                ]);
                $this->recordActivity('listing.restored', $lockedListing, 'Listing restored to public visibility.');
            }
        });

        return redirect()->route('admin.listings.index')
            ->with('status', $data['action'] === 'hide' ? 'Listing hidden from the marketplace.' : 'Listing restored to the marketplace.');
    }

    public function offers(Request $request): View
    {
        $statuses = ['pending', 'accepted', 'rejected', 'expired', 'withdrawn'];
        $request->validate([
            'status' => ['nullable', Rule::in($statuses)],
        ]);
        $query = Offer::query()->with(['listing.farmer', 'buyer'])->latest();

        if (\in_array($request->query('status'), $statuses, true)) {
            $query->where('status', $request->query('status'));
        }

        return view('admin.offers', [
            'offers' => $query->paginate(20)->withQueryString(),
            'statuses' => $statuses,
            'selectedStatus' => $request->query('status', ''),
        ]);
    }

    public function transactions(Request $request): View
    {
        $statuses = ['accepted', 'pickup_scheduled', 'weighed', 'payment_pending', 'payment_completed', 'disputed', 'completed', 'cancelled'];
        $deliveryStatuses = ['not_requested', 'quoted', 'agreed', 'picked_up', 'delivered', 'paid', 'cancelled'];
        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in($statuses)],
            'delivery_status' => ['nullable', Rule::in($deliveryStatuses)],
        ]);
        $query = Transaction::query()
            ->with(['listing', 'farmer', 'buyer', 'deliveryPartner'])
            ->latest();

        if (\in_array($request->query('status'), $statuses, true)) {
            $query->where('status', $request->query('status'));
        }
        if (\in_array($request->query('delivery_status'), $deliveryStatuses, true)) {
            $query->where('delivery_status', $request->query('delivery_status'));
        }
        if ($request->filled('q')) {
            $search = trim((string) $request->query('q'));
            $query->where(function ($transactions) use ($search): void {
                $transactions->whereHas('listing', fn ($listing) => $listing->where('crop_name', 'like', '%'.$search.'%'))
                    ->orWhereHas('farmer', fn ($farmer) => $farmer->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('buyer', fn ($buyer) => $buyer->where('name', 'like', '%'.$search.'%'));
            });
        }

        return view('admin.transactions', [
            'transactions' => $query->paginate(20)->withQueryString(),
            'statuses' => $statuses,
            'deliveryStatuses' => $deliveryStatuses,
            'filters' => [
                'q' => $request->query('q', ''),
                'status' => $request->query('status', ''),
                'delivery_status' => $request->query('delivery_status', ''),
            ],
        ]);
    }

    public function cancelTransaction(Request $request, Transaction $transaction, DealLifecycleService $lifecycle): RedirectResponse
    {
        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:500'],
        ]);

        $lifecycle->cancelByAdmin($transaction, $request->user(), $data['cancellation_reason']);

        return redirect()->route('admin.transactions.index')
            ->with('status', 'Deal cancelled. The reason has been recorded in the activity log.');
    }

    public function activity(): View
    {
        return view('admin.activity', [
            'activities' => AdminActivityLog::query()->with('actor')->latest()->paginate(30),
        ]);
    }

    private function recordActivity(string $action, Model $subject, ?string $details): void
    {
        AdminActivityLog::query()->create([
            'actor_id' => Auth::id(),
            'action' => $action,
            'subject_type' => class_basename($subject),
            'subject_id' => $subject->getKey(),
            'details' => $details,
        ]);
    }
}
