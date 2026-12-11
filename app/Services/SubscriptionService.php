<?php

namespace App\Services;

use App\Models\CropListing;
use App\Models\Offer;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public function currentSubscription(User $user): ?UserSubscription
    {
        return UserSubscription::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where('expires_at', '>', now())
            ->orderByDesc('starts_at')
            ->first();
    }

    public function limitsFor(User $user): array
    {
        abort_unless(\in_array($user->role, ['farmer', 'buyer'], true), 403);

        $subscription = $this->currentSubscription($user);

        if ($subscription) {
            return [
                'plan_name' => $subscription->plan_name_snapshot,
                'listing_limit' => $subscription->listing_limit_snapshot,
                'offer_limit' => $subscription->offer_limit_snapshot,
                'expires_at' => $subscription->expires_at,
            ];
        }

        $freePlan = SubscriptionPlan::query()
            ->where('target_role', $user->role)
            ->where('is_free', true)
            ->where('is_active', true)
            ->firstOrFail();

        return [
            'plan_name' => $freePlan->name,
            'listing_limit' => $freePlan->listing_limit,
            'offer_limit' => $freePlan->offer_limit,
            'expires_at' => null,
        ];
    }

    public function assertCanCreateListing(User $farmer): void
    {
        $limits = $this->limitsFor($farmer);
        $limit = $limits['listing_limit'];

        if ($limit === null) {
            return;
        }

        $activeListings = CropListing::query()
            ->where('farmer_id', $farmer->id)
            ->whereIn('status', ['listed', 'offers_received'])
            ->count();

        if ($activeListings >= $limit) {
            throw ValidationException::withMessages([
                'listing_limit' => 'Your '.$limits['plan_name'].' plan allows up to '.$limit.' active crop listings. Upgrade your plan or close an existing listing.',
            ]);
        }
    }

    public function assertCanCreateOffer(User $buyer, bool $createsPendingOffer): void
    {
        if (! $createsPendingOffer) {
            return;
        }

        $limits = $this->limitsFor($buyer);
        $limit = $limits['offer_limit'];

        if ($limit === null) {
            return;
        }

        $pendingOffers = Offer::query()
            ->where('buyer_id', $buyer->id)
            ->where('status', 'pending')
            ->count();

        if ($pendingOffers >= $limit) {
            throw ValidationException::withMessages([
                'offer_limit' => 'Your '.$limits['plan_name'].' plan allows up to '.$limit.' pending offers. Resolve an existing offer or upgrade your plan.',
            ]);
        }
    }

    public function createPendingPurchase(SubscriptionPlan $plan, User $user): UserSubscription
    {
        $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
        $lockedPlan = SubscriptionPlan::query()->lockForUpdate()->findOrFail($plan->id);

        abort_unless(\in_array($lockedUser->role, ['farmer', 'buyer'], true), 403);
        abort_unless($lockedPlan->target_role === $lockedUser->role, 403, 'This plan is not available for your account role.');
        abort_unless($lockedPlan->is_active && ! $lockedPlan->is_free, 409, 'This subscription plan is not available for purchase.');
        abort_if((float) $lockedPlan->price <= 0 || ! $lockedPlan->duration_days, 409, 'The administrator has not configured this paid plan yet.');

        $existing = UserSubscription::query()
            ->where('user_id', $user->id)
            ->where('status', 'pending_payment')
            ->lockForUpdate()
            ->first();

        if ($existing) {
            abort_unless($existing->subscription_plan_id === $lockedPlan->id, 409, 'Complete or resolve your existing subscription payment first.');

            return $existing;
        }

        $previousSubscription = UserSubscription::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->orderByDesc('expires_at')
            ->lockForUpdate()
            ->first();

        return UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $lockedPlan->id,
            'renewed_from_subscription_id' => $previousSubscription?->id,
            'plan_name_snapshot' => $lockedPlan->name,
            'price_paid' => $lockedPlan->price,
            'duration_days' => $lockedPlan->duration_days,
            'features_snapshot' => $lockedPlan->features ?? [],
            'listing_limit_snapshot' => $lockedPlan->listing_limit,
            'offer_limit_snapshot' => $lockedPlan->offer_limit,
            'status' => 'pending_payment',
        ]);
    }

    public function activateVerifiedSubscription(UserSubscription $subscription): void
    {
        abort_unless($subscription->status === 'pending_payment', 409, 'This subscription is not awaiting payment.');

        User::query()->lockForUpdate()->findOrFail($subscription->user_id);
        $previousSubscription = UserSubscription::query()
            ->where('user_id', $subscription->user_id)
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->orderByDesc('expires_at')
            ->lockForUpdate()
            ->first();
        $startsAt = $previousSubscription?->expires_at?->copy() ?? now();
        $expiresAt = $startsAt->copy()->addDays($subscription->duration_days);

        $subscription->update([
            'renewed_from_subscription_id' => $previousSubscription?->id,
            'status' => 'active',
            'starts_at' => $startsAt,
            'expires_at' => $expiresAt,
            'activated_at' => now(),
        ]);
    }

    public function expireDue(): int
    {
        return DB::table('user_subscriptions')
            ->where('status', 'active')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }
}
