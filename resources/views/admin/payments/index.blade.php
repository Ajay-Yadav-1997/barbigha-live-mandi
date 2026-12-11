@extends('layouts.admin')

@section('title', 'Manual payments')
@section('heading', 'Manual UPI payments')

@section('content')
    <p class="page-description">Review platform commission and subscription payments. The farmer-buyer crop sale is not collected by this platform. A submitted screenshot is not proof of receipt; verify the credit in the business UPI/bank account.</p>

    <section class="stat-grid" aria-label="Payment verification totals">
        <div class="stat-card">
            <div class="stat-top"><span>Awaiting verification</span><span class="stat-icon">◷</span></div>
            <strong class="stat-value">{{ number_format($pendingCount) }}</strong>
            <div class="stat-foot">Submitted transactions, not yet marked paid</div>
        </div>
        <div class="stat-card">
            <div class="stat-top"><span>Amount awaiting verification</span><span class="stat-icon">₹</span></div>
            <strong class="stat-value">₹{{ number_format((float) $pendingAmount, 2) }}</strong>
            <div class="stat-foot">Not counted as collected revenue until verified</div>
        </div>
    </section>

    <section class="panel-card" style="margin-bottom:16px">
        <div class="panel-head">
            <div><h2>Business payment setup</h2><p>Configure the UPI ID and optional QR code shown to commission payers.</p></div>
            <a class="button secondary" href="{{ route('admin.payments.settings') }}">Manage settings</a>
        </div>
    </section>

    <section class="panel-card">
        <form class="filters" method="get" action="{{ route('admin.payments.index') }}">
            <div class="field">
                <label for="status">Submission status</label>
                <select id="status" name="status">
                    <option value="">All submissions</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($selectedStatus === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                    @endforeach
                </select>
            </div>
            <button class="button" type="submit">Filter</button>
        </form>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Payment reference / UTR</th><th>Payer / purpose</th><th>Amount</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
                <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td><span class="primary-cell">{{ $payment->paymentRequest->reference }}</span><span class="secondary-cell">UTR {{ $payment->utr_reference }}</span></td>
                        <td>
                            {{ $payment->submitter->name }}
                            @if ($payment->paymentRequest->purpose === 'commission')
                                <span class="secondary-cell">{{ $payment->paymentRequest->commission->transaction->deal_code }} · {{ $payment->paymentRequest->commission->transaction->listing->crop_name }}</span>
                            @else
                                <span class="secondary-cell">Subscription · {{ $payment->paymentRequest->subscription->plan_name_snapshot }}</span>
                            @endif
                        </td>
                        <td class="money">₹{{ number_format((float) $payment->paymentRequest->amount, 2) }}</td>
                        <td><span class="pill {{ $payment->status === 'pending_verification' ? 'warn' : ($payment->status === 'rejected' ? 'danger' : 'neutral') }}">{{ str_replace('_', ' ', ucfirst($payment->status)) }}</span></td>
                        <td>{{ $payment->submitted_at->format('d M Y, h:i A') }}</td>
                        <td><a class="button small secondary" href="{{ route('admin.payments.show', $payment) }}">Review</a></td>
                    </tr>
                @empty
                    <tr><td class="empty-state" colspan="6">No payment submissions match this filter.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $payments->links() }}</div>
    </section>
@endsection
