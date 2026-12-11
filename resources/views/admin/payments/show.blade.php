@extends('layouts.admin')

@section('title', 'Review payment')
@section('heading', 'Verify UPI payment')

@section('content')
    @php
        $paymentRequest = $paymentTransaction->paymentRequest;
        $commission = $paymentRequest->commission;
        $subscription = $paymentRequest->subscription;
        $deal = $commission?->transaction;
    @endphp
    <p class="page-description">Verify the UTR against an actual credit in the business account. Never approve based only on the uploaded image.</p>

    <section class="panel-card" style="margin-bottom:16px">
        <div class="panel-head">
            <div><h2>Payment request</h2><p>{{ $paymentRequest->reference }}</p></div>
            <span class="pill {{ $paymentTransaction->status === 'pending_verification' ? 'warn' : ($paymentTransaction->status === 'rejected' ? 'danger' : 'neutral') }}">{{ str_replace('_', ' ', ucfirst($paymentTransaction->status)) }}</span>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <tbody>
                    <tr><th>Amount / purpose</th><td class="money">₹{{ number_format((float) $paymentRequest->amount, 2) }} · {{ ucfirst($paymentRequest->purpose) }}</td></tr>
                    <tr><th>Submitted by</th><td>{{ $paymentTransaction->submitter->name }} · {{ $paymentTransaction->submitter->phone }}</td></tr>
                    <tr><th>UTR</th><td>{{ $paymentTransaction->utr_reference }}</td></tr>
                    <tr><th>Business UPI destination</th><td>{{ $paymentRequest->upi_id_snapshot }}</td></tr>
                    @if ($commission)
                        <tr><th>Deal</th><td>{{ $deal->deal_code }} · {{ $deal->listing->crop_name }} · Deal status {{ str_replace('_', ' ', $deal->status) }}</td></tr>
                        <tr><th>Payer / commission status</th><td>{{ ucfirst($commission->payer_role) }} · {{ ucfirst($commission->payment_status) }}</td></tr>
                    @else
                        <tr><th>Subscription</th><td>{{ $subscription->plan_name_snapshot }} · {{ $subscription->duration_days }} days · {{ ucfirst($subscription->status) }}</td></tr>
                        <tr><th>Activation window</th><td>{{ $subscription->starts_at?->format('d M Y, h:i A') ?? 'Starts after verification' }} – {{ $subscription->expires_at?->format('d M Y, h:i A') ?? 'Not activated' }}</td></tr>
                    @endif
                    <tr><th>Submitted</th><td>{{ $paymentTransaction->submitted_at->format('d M Y, h:i A') }}</td></tr>
                </tbody>
            </table>
        </div>
        @if ($deal?->status === 'cancelled')
            <p class="footnote">This deal was cancelled. If you confirm a real credit, the commission will be recorded as collected and flagged for refund review; do not infer a refund without confirming it separately.</p>
        @endif
        <p><a class="button secondary" href="{{ route('admin.payments.proof', $paymentTransaction) }}">View uploaded proof (private)</a></p>
    </section>

    @if ($paymentTransaction->status === 'pending_verification')
        <section class="panel-card">
            <div class="content-grid">
                <form method="post" action="{{ route('admin.payments.verify', $paymentTransaction) }}">
                    @csrf
                    <input type="hidden" name="decision" value="verified">
                    <div class="field">
                        <label><input type="checkbox" name="confirm_bank_credit" value="1" required> I checked the actual business UPI/bank account and confirmed this amount was credited</label>
                    </div>
                    <div class="field">
                        <label for="verified_notes">Verification note (optional)</label>
                        <input id="verified_notes" name="notes" maxlength="500">
                    </div>
                    <button class="button" type="submit">Confirm actual credit</button>
                </form>
                <form method="post" action="{{ route('admin.payments.verify', $paymentTransaction) }}">
                    @csrf
                    <input type="hidden" name="decision" value="rejected">
                    <div class="field">
                        <label for="rejection_notes">Reason for rejection</label>
                        <input id="rejection_notes" name="notes" maxlength="500" required>
                    </div>
                    <button class="button danger" type="submit">Reject submission</button>
                </form>
            </div>
        </section>
    @endif

    <section class="panel-card" style="margin-top:16px">
        <div class="panel-head"><div><h2>Verification history</h2><p>Every admin decision is stored separately from the submitted transaction.</p></div></div>
        @forelse ($paymentTransaction->verifications as $verification)
            <div class="activity-item">
                <span class="activity-dot"></span>
                <div class="activity-copy">
                    {{ ucfirst($verification->decision) }} by {{ $verification->admin->name }}
                    <small>{{ $verification->reviewed_at->format('d M Y, h:i A') }}{{ $verification->notes ? ' · '.$verification->notes : '' }}</small>
                </div>
            </div>
        @empty
            <p class="empty-state">No review decision has been recorded.</p>
        @endforelse
    </section>
@endsection
