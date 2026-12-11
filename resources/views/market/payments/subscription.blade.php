@extends('layouts.marketplace')

@section('title', 'Subscription payment')

@section('content')
    <div class="page-head">
        <div>
            <h1>Subscription payment</h1>
            <p class="muted">{{ $subscription->plan_name_snapshot }} · {{ $subscription->duration_days }} days</p>
        </div>
        <span class="status">{{ str_replace('_', ' ', ucfirst($subscription->status)) }}</span>
    </div>

    <section class="card">
        <h2>Payment request {{ $paymentRequest->reference }}</h2>
        <p><strong>Amount:</strong> ₹{{ number_format((float) $paymentRequest->amount, 2) }}</p>
        <p><strong>Purpose:</strong> {{ $subscription->plan_name_snapshot }} subscription</p>
        <p><strong>Business UPI ID:</strong> <code>{{ $upiId }}</code></p>
        @if ($qrUrl)
            <img src="{{ $qrUrl }}" alt="Business UPI QR code" style="width:min(280px,100%);height:auto">
        @endif
        <p class="small muted">Enter the UTR after paying the exact amount. Uploaded proof is not treated as payment confirmation. Your plan stays inactive until an admin checks the actual account credit.</p>
    </section>

    @if ($pendingSubmission)
        <section class="card" style="margin-top:16px">
            <h2>Verification pending</h2>
            <p>Your UTR {{ $pendingSubmission->utr_reference }} is awaiting admin verification.</p>
        </section>
    @elseif ($paymentRequest->status === 'pending' && $subscription->status === 'pending_payment')
        <section class="card form-card" style="margin-top:16px">
            <h2>Submit payment reference</h2>
            <form method="post" action="{{ route('payments.subscriptions.transactions.store', $subscription) }}" enctype="multipart/form-data">
                @csrf
                <div class="field">
                    <label for="utr_reference">UTR / transaction reference</label>
                    <input id="utr_reference" name="utr_reference" value="{{ old('utr_reference') }}" required minlength="6" maxlength="50">
                </div>
                <div class="field">
                    <label for="proof">Payment proof image</label>
                    <input id="proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp" required>
                </div>
                <button class="button" type="submit">Submit for verification</button>
            </form>
        </section>
    @elseif ($paymentRequest->status === 'verified')
        <section class="card" style="margin-top:16px">
            <h2>Payment verified</h2>
            <p>The plan is {{ $subscription->status }}.
                @if ($subscription->starts_at)
                    Access starts {{ $subscription->starts_at->format('d M Y, h:i A') }} and ends {{ $subscription->expires_at->format('d M Y, h:i A') }}.
                @else
                    Your verified plan is queued to start after the current paid period.
                @endif
            </p>
        </section>
    @endif

    @foreach ($paymentRequest->transactions as $transaction)
        @foreach ($transaction->invoices as $document)
            <p class="actions">
                <a class="button secondary" href="{{ route('documents.show', $document) }}" target="_blank" rel="noopener">View {{ str_replace('_', ' ', $document->document_type) }}</a>
                <a class="button secondary" href="{{ route('documents.download', $document) }}">Download PDF</a>
            </p>
        @endforeach
    @endforeach

    <section class="card" style="margin-top:16px">
        <h2>Payment history</h2>
        @forelse ($paymentRequest->transactions as $transaction)
            <p>{{ $transaction->utr_reference }} · {{ str_replace('_', ' ', ucfirst($transaction->status)) }} · {{ $transaction->submitted_at->format('d M Y, h:i A') }}</p>
            @foreach ($transaction->verifications as $verification)
                <p class="small muted">{{ ucfirst($verification->decision) }} · {{ $verification->reviewed_at->format('d M Y, h:i A') }}{{ $verification->notes ? ' · '.$verification->notes : '' }}</p>
            @endforeach
        @empty
            <p class="muted">No payment submission has been made yet.</p>
        @endforelse
    </section>
@endsection
