<?php

namespace App\Http\Controllers;

use App\Models\AdminActivityLog;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminSubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $statuses = ['pending_payment', 'active', 'expired', 'cancelled'];
        $request->validate([
            'status' => ['nullable', Rule::in($statuses)],
        ]);

        $plans = SubscriptionPlan::query()
            ->withCount('subscriptions')
            ->orderBy('target_role')
            ->orderBy('price')
            ->get();
        $query = UserSubscription::query()
            ->with(['user', 'plan', 'paymentRequest'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return view('admin.subscriptions.index', [
            'plans' => $plans,
            'subscriptions' => $query->paginate(20)->withQueryString(),
            'statuses' => $statuses,
            'selectedStatus' => $request->query('status', ''),
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $data = $this->validatePlan($request);
        $data['is_free'] = false;
        $data['is_active'] = false;
        $data['created_by_user_id'] = $request->user()->id;
        $plan = SubscriptionPlan::query()->create($data);

        $this->recordActivity($request, 'subscription_plan.created', $plan, 'Paid plan created inactive.');

        return redirect()->route('admin.subscriptions.index')
            ->with('status', 'Paid plan created. Configure its price, term and limits before activating it.');
    }

    public function updatePlan(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $data = $this->validatePlan($request, $plan);

        if ($plan->is_free) {
            $data['price'] = 0;
            $data['duration_days'] = null;
        }

        $plan->update($data);
        $this->recordActivity($request, 'subscription_plan.updated', $plan, 'Plan details and limits updated.');

        return redirect()->route('admin.subscriptions.index')
            ->with('status', 'Plan updated. Existing subscriptions retain their saved plan and limit snapshots.');
    }

    public function updatePlanStatus(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);
        $isActive = (bool) $data['is_active'];

        abort_if($plan->is_free && ! $isActive, 409, 'The free plan must remain active.');

        if ($isActive && ! $plan->is_free) {
            if ((float) $plan->price <= 0 || ! $plan->duration_days) {
                return back()->withErrors([
                    'is_active' => 'Set a positive price and duration before activating this paid plan.',
                ]);
            }
        }

        $plan->update(['is_active' => $isActive]);
        $this->recordActivity(
            $request,
            $isActive ? 'subscription_plan.activated' : 'subscription_plan.deactivated',
            $plan,
            'Plan availability changed.',
        );

        return redirect()->route('admin.subscriptions.index')
            ->with('status', $isActive ? 'Plan activated for new purchases.' : 'Plan deactivated for new purchases.');
    }

    private function validatePlan(Request $request, ?SubscriptionPlan $plan = null): array
    {
        $request->validate([
            'features_text' => ['nullable', 'string', 'max:5000'],
        ]);
        $featuresText = (string) $request->input('features_text', '');
        $features = array_values(array_filter(
            array_map('trim', preg_split('/\r\n|\r|\n/', $featuresText) ?: []),
            fn (string $feature): bool => $feature !== '',
        ));
        $request->merge(['features' => $features]);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('subscription_plans', 'name')
                    ->where(fn ($query) => $query->where('target_role', $plan?->target_role ?? $request->input('target_role')))
                    ->ignore($plan?->id),
            ],
            'target_role' => [$plan ? 'prohibited' : 'required', Rule::in(['farmer', 'buyer'])],
            'price' => [$plan?->is_free ? 'nullable' : 'required', 'numeric', 'min:'.($plan?->is_free ? '0' : '0.01')],
            'duration_days' => [$plan?->is_free ? 'nullable' : 'required', 'nullable', 'integer', 'min:1', 'max:3650'],
            'listing_limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'offer_limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'features' => ['array', 'max:20'],
            'features.*' => ['string', 'max:200'],
        ]);

        $validated['features'] = $features;

        return $validated;
    }

    private function recordActivity(Request $request, string $action, SubscriptionPlan $plan, string $details): void
    {
        AdminActivityLog::query()->create([
            'actor_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => 'SubscriptionPlan',
            'subject_id' => $plan->id,
            'details' => $details,
        ]);
    }
}
