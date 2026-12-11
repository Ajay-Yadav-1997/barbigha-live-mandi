@extends('layouts.admin')

@section('title', 'Subscriptions')
@section('heading', 'Subscription plans')

@section('content')
    <p class="page-description">Configure farmer and buyer plans. Paid plans must have a positive price and duration before activation. Existing subscriptions retain their saved plan, amount, duration and limits.</p>

    <section class="panel-card" style="margin-bottom:18px">
        <div class="panel-head"><div><h2>Create a paid plan</h2><p>New plans are created inactive until you verify their price and limits.</p></div></div>
        <form method="post" action="{{ route('admin.subscriptions.plans.store') }}">
            @csrf
            <div class="filters">
                <div class="field">
                    <label for="new-name">Plan name</label>
                    <input id="new-name" name="name" value="{{ old('name') }}" required maxlength="120">
                </div>
                <div class="field">
                    <label for="new-role">For role</label>
                    <select id="new-role" name="target_role" required>
                        <option value="farmer">Farmer</option>
                        <option value="buyer">Buyer</option>
                    </select>
                </div>
                <div class="field">
                    <label for="new-price">Price (₹)</label>
                    <input id="new-price" name="price" type="number" min="0.01" step="0.01" required>
                </div>
                <div class="field">
                    <label for="new-duration">Duration (days)</label>
                    <input id="new-duration" name="duration_days" type="number" min="1" max="3650" required>
                </div>
                <div class="field">
                    <label for="new-listings">Active listing limit (farmers)</label>
                    <input id="new-listings" name="listing_limit" type="number" min="1" placeholder="Unlimited">
                </div>
                <div class="field">
                    <label for="new-offers">Pending offer limit (buyers)</label>
                    <input id="new-offers" name="offer_limit" type="number" min="1" placeholder="Unlimited">
                </div>
                <div class="field" style="flex-basis:100%">
                    <label for="new-features">Features (one per line)</label>
                    <textarea id="new-features" name="features_text" rows="3"></textarea>
                </div>
                <button class="button" type="submit">Create inactive plan</button>
            </div>
        </form>
    </section>

    <section class="panel-card" style="margin-bottom:18px">
        <div class="panel-head"><div><h2>Plan settings</h2><p>Blank limits mean unlimited. Free plans stay available and preserve current access unless you configure a cap.</p></div></div>
        <div class="stack">
            @foreach ($plans as $plan)
                <section class="panel-card">
                    <div class="panel-head">
                        <div>
                            <h3>{{ $plan->name }} · {{ ucfirst($plan->target_role) }}</h3>
                            <p>{{ $plan->is_free ? 'Free plan' : '₹'.number_format((float) $plan->price, 2).' · '.($plan->duration_days ?? 'Not set').' days' }} · {{ $plan->subscriptions_count }} subscription records</p>
                        </div>
                        <span class="pill {{ $plan->is_active ? '' : 'neutral' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span>
                    </div>
                    <form method="post" action="{{ route('admin.subscriptions.plans.update', $plan) }}">
                        @csrf
                        @method('PATCH')
                        <div class="filters">
                            <div class="field">
                                <label for="name-{{ $plan->id }}">Plan name</label>
                                <input id="name-{{ $plan->id }}" name="name" value="{{ $plan->name }}" required maxlength="120">
                            </div>
                            @unless ($plan->is_free)
                                <div class="field">
                                    <label for="price-{{ $plan->id }}">Price (₹)</label>
                                    <input id="price-{{ $plan->id }}" name="price" type="number" min="0" step="0.01" value="{{ $plan->price }}" required>
                                </div>
                                <div class="field">
                                    <label for="duration-{{ $plan->id }}">Duration (days)</label>
                                    <input id="duration-{{ $plan->id }}" name="duration_days" type="number" min="1" max="3650" value="{{ $plan->duration_days }}" required>
                                </div>
                            @endunless
                            <div class="field">
                                <label for="listings-{{ $plan->id }}">Active listing limit</label>
                                <input id="listings-{{ $plan->id }}" name="listing_limit" type="number" min="1" value="{{ $plan->listing_limit }}" placeholder="Unlimited">
                            </div>
                            <div class="field">
                                <label for="offers-{{ $plan->id }}">Pending offer limit</label>
                                <input id="offers-{{ $plan->id }}" name="offer_limit" type="number" min="1" value="{{ $plan->offer_limit }}" placeholder="Unlimited">
                            </div>
                            <div class="field" style="flex-basis:100%">
                                <label for="features-{{ $plan->id }}">Features (one per line)</label>
                                <textarea id="features-{{ $plan->id }}" name="features_text" rows="3">{{ implode("\n", $plan->features ?? []) }}</textarea>
                            </div>
                            <button class="button" type="submit">Save plan</button>
                        </div>
                    </form>
                    @if (! $plan->is_free)
                        <form class="action-form" method="post" action="{{ route('admin.subscriptions.plans.status', $plan) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $plan->is_active ? 0 : 1 }}">
                            <button class="button {{ $plan->is_active ? 'danger' : 'secondary' }}" type="submit">
                                {{ $plan->is_active ? 'Deactivate plan' : 'Activate plan' }}
                            </button>
                        </form>
                    @endif
                </section>
            @endforeach
        </div>
    </section>

    <section class="panel-card">
        <div class="panel-head"><div><h2>Subscription history</h2><p>Payment does not activate a plan until admin verification confirms actual credit.</p></div></div>
        <form class="filters" method="get" action="{{ route('admin.subscriptions.index') }}">
            <div class="field">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($selectedStatus === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                    @endforeach
                </select>
            </div>
            <button class="button" type="submit">Filter</button>
        </form>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>User</th><th>Plan</th><th>Amount</th><th>Status</th><th>Term</th><th>Payment reference</th></tr></thead>
                <tbody>
                @forelse ($subscriptions as $subscription)
                    <tr>
                        <td>{{ $subscription->user->name }}<span class="secondary-cell">{{ $subscription->user->role }} · {{ $subscription->user->phone }}</span></td>
                        <td>{{ $subscription->plan_name_snapshot }}</td>
                        <td class="money">₹{{ number_format((float) $subscription->price_paid, 2) }}</td>
                        <td><span class="pill {{ $subscription->status === 'pending_payment' ? 'warn' : 'neutral' }}">{{ str_replace('_', ' ', ucfirst($subscription->status)) }}</span></td>
                        <td>{{ $subscription->starts_at?->format('d M Y') ?? 'Awaiting payment' }}{{ $subscription->expires_at ? ' – '.$subscription->expires_at->format('d M Y') : '' }}</td>
                        <td>{{ $subscription->paymentRequest?->reference ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td class="empty-state" colspan="6">No subscription records match this filter.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $subscriptions->links() }}</div>
    </section>
@endsection
