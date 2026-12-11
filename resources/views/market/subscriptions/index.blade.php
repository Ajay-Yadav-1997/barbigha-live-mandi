@extends('layouts.marketplace')

@section('title', 'Plans and subscriptions')

@section('content')
    <div class="page-head">
        <div>
            <h1>Plans and subscriptions</h1>
            <p class="muted">Your current access limits and payment-verified subscription history.</p>
        </div>
        <a class="button secondary" href="{{ route('dashboard') }}">Back to dashboard</a>
    </div>

    <section class="card" style="margin-bottom:20px">
        <h2>Current plan: {{ $limits['plan_name'] }}</h2>
        @if ($currentSubscription)
            <p>Active until {{ $currentSubscription->expires_at->format('d M Y, h:i A') }}.</p>
            @if ($currentSubscription->expires_at->lte(now()->addDays(7)))
                <p class="small muted">This plan expires within 7 days. Choose a plan below to renew or change plans; verified paid time starts after the current period.</p>
            @endif
            @if ($currentSubscription->features_snapshot)
                <ul>
                    @foreach ($currentSubscription->features_snapshot as $feature)
                        <li>{{ $feature }}</li>
                    @endforeach
                </ul>
            @endif
        @else
            <p>You are using {{ $freePlan->name }}. Premium access begins only after an administrator verifies the actual payment.</p>
            @if ($freePlan->features)
                <ul>
                    @foreach ($freePlan->features as $feature)
                        <li>{{ $feature }}</li>
                    @endforeach
                </ul>
            @endif
        @endif
        <p class="small muted">
            Limits:
            @if (auth()->user()->role === 'farmer')
                {{ $limits['listing_limit'] === null ? 'Unlimited active listings' : $limits['listing_limit'].' active listings' }}
            @else
                {{ $limits['offer_limit'] === null ? 'Unlimited pending offers' : $limits['offer_limit'].' pending offers' }}
            @endif
        </p>
    </section>

    @if ($plans->isNotEmpty())
        <h2>Available plans</h2>
        <div class="grid" style="margin-bottom:22px">
            @foreach ($plans as $plan)
                <section class="card">
                    <h3>{{ $plan->name }}</h3>
                    <p class="price">₹{{ number_format((float) $plan->price, 2) }} · {{ $plan->duration_days }} days</p>
                    @if ($plan->features)
                        <ul>
                            @foreach ($plan->features as $feature)
                                <li>{{ $feature }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <p class="small muted">
                        @if ($plan->target_role === 'farmer')
                            {{ $plan->listing_limit === null ? 'Unlimited active listings' : $plan->listing_limit.' active listings' }}
                        @else
                            {{ $plan->offer_limit === null ? 'Unlimited pending offers' : $plan->offer_limit.' pending offers' }}
                        @endif
                    </p>
                    <form method="post" action="{{ route('subscriptions.purchase', $plan) }}">
                        @csrf
                        <button class="button" type="submit">Continue to UPI payment</button>
                    </form>
                </section>
            @endforeach
        </div>
        <p class="small muted">If you change plans while a paid period is active, your verified new plan is queued to start when the current paid period ends. No prorated refund is applied.</p>
    @else
        <section class="card">
            <h2>Premium plans are being configured</h2>
            <p class="muted">Your free plan remains available. An administrator will publish paid plans after setting their price, duration and limits.</p>
        </section>
    @endif

    <h2>Subscription history</h2>
    <div class="stack">
        @forelse ($subscriptions as $subscription)
            <section class="card">
                <div class="page-head">
                    <div>
                        <h3>{{ $subscription->plan_name_snapshot }}</h3>
                        <p class="small muted">
                            ₹{{ number_format((float) $subscription->price_paid, 2) }} · {{ $subscription->duration_days }} days · {{ str_replace('_', ' ', ucfirst($subscription->status)) }}
                        </p>
                        @if ($subscription->starts_at)
                            <p class="small muted">{{ $subscription->starts_at->format('d M Y') }} – {{ $subscription->expires_at->format('d M Y') }}</p>
                        @endif
                        @if ($subscription->paymentRequest)
                            <p class="small muted">Payment reference: {{ $subscription->paymentRequest->reference }} · {{ ucfirst($subscription->paymentRequest->status) }}</p>
                        @endif
                    </div>
                    @if ($subscription->status === 'pending_payment' && $subscription->paymentRequest)
                        <a class="button secondary" href="{{ route('payments.subscriptions.show', $subscription) }}">View payment</a>
                    @endif
                </div>
            </section>
        @empty
            <p class="muted">No paid subscriptions yet. Your current free access is shown above.</p>
        @endforelse
    </div>
    <div class="pagination">{{ $subscriptions->links() }}</div>
@endsection
