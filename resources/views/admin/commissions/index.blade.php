@extends('layouts.admin')

@section('title', 'Commissions')
@section('heading', 'Commission management')

@section('content')
    <p class="page-description">Commission is recorded separately from crop sale and delivery payments. A deal keeps the rule and amount that applied when it was accepted; if no active rule is effective then, no commission is created.</p>

    <section class="stat-grid" aria-label="Commission totals">
        <div class="stat-card">
            <div class="stat-top"><span>Generated</span><span class="stat-icon">₹</span></div>
            <strong class="stat-value">₹{{ number_format((float) $summary['generated'], 2) }}</strong>
            <div class="stat-foot">Commission amounts for the selected report range</div>
        </div>
        <div class="stat-card">
            <div class="stat-top"><span>Net collected</span><span class="stat-icon">✓</span></div>
            <strong class="stat-value">₹{{ number_format((float) $summary['collected'], 2) }}</strong>
            <div class="stat-foot">Verified commission receipts less verified refunds</div>
        </div>
        <div class="stat-card">
            <div class="stat-top"><span>Refunded</span><span class="stat-icon">↩</span></div>
            <strong class="stat-value">₹{{ number_format((float) $summary['refunded'], 2) }}</strong>
            <div class="stat-foot">Confirmed outbound bank debits</div>
        </div>
        <div class="stat-card">
            <div class="stat-top"><span>Pending</span><span class="stat-icon">◷</span></div>
            <strong class="stat-value">₹{{ number_format((float) $summary['pending'], 2) }}</strong>
            <div class="stat-foot">Generated but not yet verified as collected</div>
        </div>
        <div class="stat-card">
            <div class="stat-top"><span>Waived</span><span class="stat-icon">↘</span></div>
            <strong class="stat-value">₹{{ number_format((float) $summary['waived'], 2) }}</strong>
            <div class="stat-foot">Pending commissions automatically waived on deal cancellation</div>
        </div>
    </section>

    <section class="panel-card" style="margin-bottom:16px">
        <div class="panel-head">
            <div>
                <h2>Create a commission rule</h2>
                <p>Rules apply to deals accepted inside their effective date range. If active periods overlap, the latest effective-from date wins; ties use the newest rule. Existing deals keep their saved commission snapshot.</p>
            </div>
        </div>
        <form class="filters" method="post" action="{{ route('admin.commissions.rules.store') }}">
            @csrf
            <div class="field">
                <label for="name">Rule name</label>
                <input id="name" name="name" maxlength="120" value="{{ old('name') }}" required>
            </div>
            <div class="field">
                <label for="commission_type">Commission type</label>
                <select id="commission_type" name="commission_type" required>
                    <option value="percentage" @selected(old('commission_type', 'percentage') === 'percentage')>Percentage</option>
                    <option value="fixed" @selected(old('commission_type') === 'fixed')>Fixed amount</option>
                </select>
            </div>
            <div class="field">
                <label for="rate">Rate / fixed amount (₹)</label>
                <input id="rate" name="rate" type="number" min="0.01" step="0.01" value="{{ old('rate') }}" required>
            </div>
            <div class="field">
                <label for="payer_role">Paid by</label>
                <select id="payer_role" name="payer_role" required>
                    <option value="farmer" @selected(old('payer_role', 'farmer') === 'farmer')>Farmer</option>
                    <option value="buyer" @selected(old('payer_role') === 'buyer')>Buyer</option>
                </select>
            </div>
            <div class="field">
                <label for="calculation_base">Calculation base</label>
                <select id="calculation_base" name="calculation_base" required>
                    <option value="crop_amount" @selected(old('calculation_base', 'crop_amount') === 'crop_amount')>Crop amount (quantity × agreed rate)</option>
                    <option value="deal_net_amount" @selected(old('calculation_base') === 'deal_net_amount')>Net deal amount after offer deductions</option>
                </select>
            </div>
            <div class="field">
                <label for="effective_from">Effective from</label>
                <input id="effective_from" name="effective_from" type="date" value="{{ old('effective_from', now()->toDateString()) }}" required>
            </div>
            <div class="field">
                <label for="effective_until">Effective until (optional)</label>
                <input id="effective_until" name="effective_until" type="date" value="{{ old('effective_until') }}">
            </div>
            <label class="field" style="flex:0 0 auto;min-width:auto">
                <span>Rule status</span>
                <span><input type="checkbox" name="is_active" value="1" @checked(old('is_active', '1'))> Active</span>
            </label>
            <button class="button" type="submit">Save rule</button>
        </form>
        <p class="footnote">Crop amount excludes transport and loading. The alternate net amount uses the transaction’s final deal amount; it does not add transport or loading charges.</p>
    </section>

    <section class="panel-card" style="margin-bottom:16px">
        <div class="panel-head">
            <div><h2>Commission rules</h2><p>Disabling a rule affects future deal calculations only.</p></div>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Rule</th><th>Payer / base</th><th>Rate</th><th>Effective dates</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                @forelse ($rules as $rule)
                    <tr>
                        <td><span class="primary-cell">{{ $rule->name }}</span><span class="secondary-cell">Created by {{ $rule->creator?->name ?? 'Former admin' }}</span></td>
                        <td>{{ ucfirst($rule->payer_role) }} · {{ str_replace('_', ' ', $rule->calculation_base) }}</td>
                        <td>{{ $rule->commission_type === 'percentage' ? $rule->rate.'%' : '₹'.number_format((float) $rule->rate, 2) }}</td>
                        <td>{{ $rule->effective_from->format('d M Y') }} – {{ $rule->effective_until?->format('d M Y') ?? 'No end date' }}</td>
                        <td><span class="pill {{ $rule->is_active ? '' : 'neutral' }}">{{ $rule->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td>
                            <form method="post" action="{{ route('admin.commissions.rules.status', $rule) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $rule->is_active ? 0 : 1 }}">
                                <button class="button small {{ $rule->is_active ? 'danger' : 'secondary' }}" type="submit">{{ $rule->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td class="empty-state" colspan="6">No commission rules have been configured.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel-card">
        <div class="panel-head">
            <div><h2>Commission report</h2><p>Generated and collected totals are shown separately.</p></div>
        </div>
        <form class="filters" method="get" action="{{ route('admin.commissions.index') }}">
            <div class="field">
                <label for="from">From</label>
                <input id="from" name="from" type="date" value="{{ $filters['from'] }}">
            </div>
            <div class="field">
                <label for="until">Until</label>
                <input id="until" name="until" type="date" value="{{ $filters['until'] }}">
            </div>
            <div class="field">
                <label for="status">Payment status</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($selectedStatus === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <button class="button" type="submit">Apply filters</button>
            <a class="button secondary" href="{{ route('admin.commissions.index') }}">Clear</a>
        </form>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Deal / crop</th><th>Payer</th><th>Rule</th><th>Base</th><th>Commission</th><th>Payment status</th><th>Date</th></tr></thead>
                <tbody>
                @forelse ($commissions as $commission)
                    <tr>
                        <td>
                            <span class="primary-cell">{{ $commission->transaction->deal_code }}</span>
                            <span class="secondary-cell">{{ $commission->transaction->listing->crop_name }} · Deal {{ str_replace('_', ' ', $commission->transaction->status) }}</span>
                        </td>
                        <td>{{ $commission->payer->name }} · {{ ucfirst($commission->payer_role) }}</td>
                        <td><span class="primary-cell">{{ $commission->rule_name }}</span><span class="secondary-cell">{{ $commission->commission_type === 'percentage' ? $commission->rate_snapshot.'%' : 'Fixed ₹'.number_format((float) $commission->rate_snapshot, 2) }}</span></td>
                        <td>₹{{ number_format((float) $commission->base_amount, 2) }}<span class="secondary-cell">{{ str_replace('_', ' ', $commission->calculation_base) }}</span></td>
                        <td class="money">₹{{ number_format((float) $commission->commission_amount, 2) }}</td>
                        <td><span class="pill {{ $commission->payment_status === 'pending' ? 'warn' : ($commission->payment_status === 'refunded' ? 'danger' : 'neutral') }}">{{ ucfirst($commission->payment_status) }}</span></td>
                        <td>{{ $commission->calculated_at->format('d M Y, h:i A') }}</td>
                    </tr>
                @empty
                    <tr><td class="empty-state" colspan="7">No commission records match these filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $commissions->links() }}</div>
    </section>
@endsection
