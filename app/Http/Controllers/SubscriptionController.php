<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use App\Services\ManualPaymentService;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(Request $request, SubscriptionService $subscriptions): View
    {
        $user = $request->user();
        abort_unless(\in_array($user->role, ['farmer', 'buyer'], true), 403);

        return view('market.subscriptions.index', [
            'limits' => $subscriptions->limitsFor($user),
            'currentSubscription' => $subscriptions->currentSubscription($user),
            'freePlan' => SubscriptionPlan::query()
                ->where('target_role', $user->role)
                ->where('is_free', true)
                ->where('is_active', true)
                ->firstOrFail(),
            'plans' => SubscriptionPlan::query()
                ->where('target_role', $user->role)
                ->where('is_active', true)
                ->where('is_free', false)
                ->orderBy('price')
                ->get(),
            'subscriptions' => UserSubscription::query()
                ->with(['plan', 'paymentRequest.transactions'])
                ->where('user_id', $user->id)
                ->latest()
                ->paginate(10),
        ]);
    }

    public function purchase(
        Request $request,
        SubscriptionPlan $plan,
        SubscriptionService $subscriptions,
        ManualPaymentService $payments,
    ): RedirectResponse {
        $userSubscription = DB::transaction(function () use ($request, $plan, $subscriptions, $payments): UserSubscription {
            $userSubscription = $subscriptions->createPendingPurchase($plan, $request->user());
            $payments->createSubscriptionRequest($userSubscription, $request->user());

            return $userSubscription;
        });

        return redirect()->route('payments.subscriptions.show', $userSubscription)
            ->with('status', 'Payment request is ready. Your plan stays inactive until an admin verifies the actual UPI credit.');
    }
}
