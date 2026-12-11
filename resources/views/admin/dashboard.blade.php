@extends('layouts.admin')

@section('title', 'Admin overview')
@section('heading', 'Good day, '.auth()->user()->name)

@section('content')
    <p class="page-description">A live snapshot of marketplace activity, accounts, delivery, and recorded payments.</p>
    <p class="page-description"><a class="panel-link" href="{{ route('admin.reports.revenue') }}">Open date-filtered revenue reports →</a></p>

    <section class="stat-grid" aria-label="Marketplace statistics">
        <a class="stat-card" href="{{ route('admin.users.index') }}">
            <div class="stat-top"><span>Total accounts</span><span class="stat-icon">♙</span></div>
            <strong class="stat-value">{{ number_format($stats['users']) }}</strong>
            <div class="stat-foot">{{ number_format($stats['active_users']) }} active · {{ number_format($stats['suspended_users']) }} suspended</div>
        </a>
        <a class="stat-card" href="{{ route('admin.listings.index') }}">
            <div class="stat-top"><span>Open crop listings</span><span class="stat-icon">▤</span></div>
            <strong class="stat-value">{{ number_format($stats['active_listings']) }}</strong>
            <div class="stat-foot">{{ number_format($stats['hidden_listings']) }} hidden by moderation</div>
        </a>
        <a class="stat-card" href="{{ route('admin.offers.index', ['status' => 'pending']) }}">
            <div class="stat-top"><span>Offers awaiting farmer</span><span class="stat-icon">⇄</span></div>
            <strong class="stat-value">{{ number_format($stats['pending_offers']) }}</strong>
            <div class="stat-foot">Pending offers across all listings</div>
        </a>
        <a class="stat-card" href="{{ route('admin.transactions.index') }}">
            <div class="stat-top"><span>Crop transactions</span><span class="stat-icon">▣</span></div>
            <strong class="stat-value">{{ number_format($stats['transactions']) }}</strong>
            <div class="stat-foot">Accepted deals and transaction history</div>
        </a>
        <a class="stat-card" href="{{ route('admin.commissions.index') }}">
            <div class="stat-top"><span>Commission generated</span><span class="stat-icon">₹</span></div>
            <strong class="stat-value">₹{{ number_format((float) $stats['commission_generated'], 2) }}</strong>
            <div class="stat-foot">₹{{ number_format((float) $stats['commission_collected'], 2) }} net collected after refunds · ₹{{ number_format((float) $stats['commission_pending'], 2) }} pending</div>
        </a>
        <a class="stat-card" href="{{ route('admin.payments.index', ['status' => 'pending_verification']) }}">
            <div class="stat-top"><span>Payments awaiting verification</span><span class="stat-icon">◷</span></div>
            <strong class="stat-value">{{ number_format($stats['pending_payment_verifications']) }}</strong>
            <div class="stat-foot">₹{{ number_format((float) $stats['pending_payment_amount'], 2) }} not yet counted as collected</div>
        </a>
        <a class="stat-card" href="{{ route('admin.refunds.index') }}">
            <div class="stat-top"><span>Verified commission refunds</span><span class="stat-icon">↩</span></div>
            <strong class="stat-value">₹{{ number_format((float) $stats['verified_refunds'], 2) }}</strong>
            <div class="stat-foot">{{ number_format($stats['pending_refund_cases']) }} cases awaiting review</div>
        </a>
        <a class="stat-card" href="{{ route('admin.subscriptions.index') }}">
            <div class="stat-top"><span>Subscription revenue collected</span><span class="stat-icon">₹</span></div>
            <strong class="stat-value">₹{{ number_format((float) $stats['subscription_revenue'], 2) }}</strong>
            <div class="stat-foot">Only admin-verified subscription payments</div>
        </a>
        <a class="stat-card" href="{{ route('admin.subscriptions.index') }}">
            <div class="stat-top"><span>Active subscriptions</span><span class="stat-icon">★</span></div>
            <strong class="stat-value">{{ number_format($stats['active_subscriptions']) }}</strong>
            <div class="stat-foot">{{ number_format($stats['pending_subscriptions']) }} pending payment · {{ number_format($stats['expired_subscriptions']) }} expired</div>
        </a>
        <a class="stat-card" href="{{ route('admin.delivery-partners.index') }}">
            <div class="stat-top"><span>Drivers needing approval</span><span class="stat-icon">↗</span></div>
            <strong class="stat-value">{{ number_format($stats['pending_drivers']) }}</strong>
            <div class="stat-foot">Review identity and vehicle details offline</div>
        </a>
        <a class="stat-card" href="{{ route('admin.transactions.index', ['delivery_status' => 'picked_up']) }}">
            <div class="stat-top"><span>Active deliveries</span><span class="stat-icon">⌖</span></div>
            <strong class="stat-value">{{ number_format($stats['active_deliveries']) }}</strong>
            <div class="stat-foot">Approved or picked-up delivery jobs</div>
        </a>
    </section>

    <section class="panel-card" style="margin-bottom:16px">
        <div class="panel-head">
            <div>
                <h2>Recorded driver payments</h2>
                <p>Manual cash/UPI records only; the platform does not move or verify funds.</p>
            </div>
            <span class="money">₹{{ number_format((float) $stats['recorded_driver_payments'], 2) }}</span>
        </div>
    </section>

    <div class="content-grid">
        <section class="panel-card">
            <div class="panel-head">
                <div><h2>Recent transactions</h2><p>Latest accepted marketplace deals</p></div>
                <a class="panel-link" href="{{ route('admin.transactions.index') }}">All transactions →</a>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Crop / ID</th><th>Farmer & buyer</th><th>Amount</th><th>Delivery</th></tr></thead>
                    <tbody>
                    @forelse ($recentTransactions as $transaction)
                        <tr>
                            <td><span class="primary-cell">{{ $transaction->listing->crop_name }}</span><span class="secondary-cell">{{ $transaction->deal_code }} · {{ $transaction->created_at->format('d M Y') }}</span></td>
                            <td><span class="primary-cell">{{ $transaction->farmer->name }}</span><span class="secondary-cell">Buyer: {{ $transaction->buyer->name }}</span></td>
                            <td class="money">₹{{ number_format((float) $transaction->final_amount, 2) }}</td>
                            <td><span class="pill {{ $transaction->delivery_status === 'paid' ? '' : 'neutral' }}">{{ str_replace('_', ' ', $transaction->delivery_status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td class="empty-state" colspan="4">No transactions yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel-card">
            <div class="panel-head">
                <div><h2>Admin activity</h2><p>Recent account and listing actions</p></div>
                <a class="panel-link" href="{{ route('admin.activity.index') }}">View log →</a>
            </div>
            <div class="activity-list">
                @forelse ($recentActivity as $activity)
                    <div class="activity-item">
                        <span class="activity-dot"></span>
                        <div class="activity-copy">{{ str_replace(['.', '_'], [' · ', ' '], $activity->action) }}
                            <small>{{ $activity->actor?->name ?? 'Former admin' }} · {{ $activity->created_at->diffForHumans() }}</small>
                            @if ($activity->details)<small>{{ $activity->details }}</small>@endif
                        </div>
                    </div>
                @empty
                    <p class="small-note">Admin changes will appear here.</p>
                @endforelse
            </div>
        </section>
    </div>
    <p class="footnote">Administrative actions are logged. Keep payment records read-only and verify driver identity documents in person.</p>
@endsection
