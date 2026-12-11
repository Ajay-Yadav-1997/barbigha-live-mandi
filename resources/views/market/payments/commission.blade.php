@extends('layouts.marketplace')

@section('title', 'Commission payment')

@section('content')
    <div class="page-head">
        <div>
            <p class="small"><a class="price" href="{{ route('dashboard') }}">← Dashboard</a></p>
            <h1>Platform commission payment</h1>
            <p class="muted">{{ $commission->transaction->listing->crop_name }} · Deal ID: {{ $commission->transaction->deal_code }}</p>
        </div>
        <span class="status">{{ ucfirst($commission->payment_status) }}</span>
    </div>

    <section class="card">
        <h2>Amount and purpose</h2>
        <p><strong>Amount:</strong> ₹{{ number_format((float) $commission->commission_amount, 2) }}</p>
        <p><strong>Paid by:</strong> {{ ucfirst($commission->payer_role) }}</p>
        <p><strong>Purpose:</strong> Bihar Live Mandi platform commission for this deal.</p>
        <p class="small muted">This is a platform service charge only. Do not send the farmer-buyer crop sale amount to this UPI ID.</p>
    </section>

    @if ($commission->refundCase)
        @php
            $refundCase = $commission->refundCase;
            $totalRefunded = (float) $refundCase->refunds->sum('amount');
            $refundRemaining = max(0, round((float) $commission->commission_amount - $totalRefunded, 2));
        @endphp
        <section class="card" style="margin-top:16px">
            <h2>Cancelled-deal refund review</h2>
            <p><strong>Status:</strong> {{ str_replace('_', ' ', ucfirst($refundCase->status)) }}</p>
            <p><strong>Original commission:</strong> ₹{{ number_format((float) $commission->commission_amount, 2) }}
                · <strong>Refunded:</strong> ₹{{ number_format($totalRefunded, 2) }}
                · <strong>Remaining:</strong> ₹{{ number_format($refundRemaining, 2) }}</p>
            <p class="small muted">The admin may approve a partial or full refund. It is marked refunded only after the admin confirms the actual outbound bank debit.</p>
            @if ($refundCase->status === 'closed')
                <p><strong>Review closed:</strong> {{ $refundCase->closed_reason }}</p>
            @endif
            @foreach ($refundCase->refunds as $refund)
                <div class="offer-row">
                    <div>
                        <strong>₹{{ number_format((float) $refund->amount, 2) }} · {{ $refund->bank_reference }}</strong>
                        <div class="small muted">{{ $refund->refunded_at->format('d M Y, h:i A') }}</div>
                    </div>
                    @if ($refund->invoice)
                        <div class="actions">
                            <a class="button secondary" href="{{ route('documents.show', $refund->invoice) }}" target="_blank" rel="noopener">View refund receipt</a>
                            <a class="button secondary" href="{{ route('documents.download', $refund->invoice) }}">Download</a>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    @if ($paymentRequest)
        @foreach ($paymentRequest->transactions as $submission)
            @foreach ($submission->invoices as $document)
                <p class="actions">
                    <a class="button secondary" href="{{ route('documents.show', $document) }}" target="_blank" rel="noopener">View {{ str_replace('_', ' ', $document->document_type) }}</a>
                    <a class="button secondary" href="{{ route('documents.download', $document) }}">Download PDF</a>
                </p>
            @endforeach
        @endforeach
        <section class="card" style="margin-top:16px">
            <h2>Manual UPI payment</h2>
            <p><strong>Payment reference:</strong> {{ $paymentRequest->reference }}</p>
            <p><strong>Request status:</strong> {{ str_replace('_', ' ', ucfirst($paymentRequest->status)) }}</p>
            @if ($commission->payment_status === 'waived' && ! $pendingSubmission)
                <p class="small muted">This commission was waived when the deal was cancelled. Do not send a payment against this request.</p>
            @else
                <p><strong>Business UPI ID:</strong> <span class="price">{{ $paymentRequest->upi_id_snapshot }}</span></p>
                @if ($qrUrl)
                    <p><img src="{{ $qrUrl }}" alt="Business UPI QR code" style="width:min(260px,100%);height:auto;border:1px solid #e3e8dc;border-radius:12px;padding:8px"></p>
                @endif
                <p class="small muted">Pay exactly the amount shown above and include the payment reference if your UPI app allows a note.</p>
                <p class="small muted"><strong>Important:</strong> Uploading a screenshot or entering a UTR does not mark this payment as paid. It stays pending until an administrator confirms the actual credit in the business account.</p>
            @endif
        </section>

        @if ($pendingSubmission)
            <section class="card" style="margin-top:16px">
                <h2>Verification pending</h2>
                <p>Your UTR <strong>{{ $pendingSubmission->utr_reference }}</strong> was submitted on {{ $pendingSubmission->submitted_at->format('d M Y, h:i A') }}. Do not submit the same payment again.</p>
                <span class="status">Pending verification</span>
            </section>
        @elseif ($commission->payment_status === 'pending' && $paymentRequest->status === 'pending')
            <section class="card" style="margin-top:16px">
                <h2>Submit payment details</h2>
                <form method="post" action="{{ route('payments.requests.transactions.store', $paymentRequest) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="field">
                        <label for="utr_reference">UPI transaction reference / UTR</label>
                        <input id="utr_reference" name="utr_reference" value="{{ old('utr_reference') }}" minlength="6" maxlength="50" autocomplete="off" required>
                    </div>
                    <div class="field">
                        <label for="proof">Payment proof image (JPG, PNG or WebP; up to 5 MB)</label>
                        <input id="proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp" required>
                    </div>
                    <button class="button" type="submit">Submit for verification</button>
                </form>
            </section>
        @endif

        @if ($paymentRequest->transactions->isNotEmpty())
            <section class="card" style="margin-top:16px">
                <h2>Payment submission history</h2>
                @foreach ($paymentRequest->transactions as $submission)
                    <div class="offer-row">
                        <div>
                            <strong>{{ $submission->utr_reference }}</strong>
                            <div class="small muted">{{ $submission->submitted_at->format('d M Y, h:i A') }}</div>
                        </div>
                        <span class="status">{{ str_replace('_', ' ', ucfirst($submission->status)) }}</span>
                    </div>
                    @foreach ($submission->verifications as $verification)
                        <p class="small muted">
                            {{ ucfirst($verification->decision) }} by {{ $verification->admin->name }} · {{ $verification->reviewed_at->format('d M Y, h:i A') }}
                            @if ($verification->notes) · {{ $verification->notes }} @endif
                        </p>
                    @endforeach
                @endforeach
            </section>
        @endif
    @else
        <section class="card" style="margin-top:16px">
            @if ($commission->payment_status === 'pending' && $upiId)
                <h2>Create a payment request</h2>
                <p>The amount and business UPI destination will be saved with a unique reference. They cannot be changed by the browser.</p>
                <form method="post" action="{{ route('payments.commissions.request', $commission) }}">
                    @csrf
                    <button class="button" type="submit">Show UPI details and request</button>
                </form>
            @elseif ($commission->payment_status === 'pending')
                <h2>UPI payment is not set up yet</h2>
                <p>An administrator must configure the verified business UPI ID before a payment request can be created.</p>
            @else
                <h2>Payment unavailable</h2>
                <p>This commission is {{ $commission->payment_status }} and cannot start a new payment request.</p>
            @endif
        </section>
    @endif
@endsection
