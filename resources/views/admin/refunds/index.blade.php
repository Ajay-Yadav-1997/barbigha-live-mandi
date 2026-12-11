@extends('layouts.admin')

@section('title', 'Refund review')
@section('heading', 'Commission refunds')

@section('content')
    <p class="page-description">
        Review platform commission refunds for cancelled deals. A receipt is issued only after the actual outbound bank debit is confirmed.
        Crop-sale and subscription refunds are not handled here.
    </p>

    <section class="stat-grid" aria-label="Refund statistics">
        <div class="stat-card">
            <div class="stat-top"><span>Open refund reviews</span><span class="stat-icon">◷</span></div>
            <strong class="stat-value">{{ number_format($openCases) }}</strong>
            <div class="stat-foot">Pending or partially refunded</div>
        </div>
        <div class="stat-card">
            <div class="stat-top"><span>Verified refunds</span><span class="stat-icon">₹</span></div>
            <strong class="stat-value">₹{{ number_format((float) $totalRefunded, 2) }}</strong>
            <div class="stat-foot">Actual bank debits confirmed by admins</div>
        </div>
    </section>

    <form class="filters" method="get" action="{{ route('admin.refunds.index') }}">
        <div class="field">
            <label for="status">Refund case status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected($selectedStatus === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                @endforeach
            </select>
        </div>
        <button class="button" type="submit">Filter</button>
        <a class="button secondary" href="{{ route('admin.refunds.index') }}">Clear</a>
    </form>

    <div class="stack">
        @forelse ($refundCases as $refundCase)
            @php
                $commission = $refundCase->commission;
                $deal = $commission->transaction;
                $totalRefundedForCase = (float) $refundCase->refunds->sum('amount');
                $remaining = max(0, round((float) $commission->commission_amount - $totalRefundedForCase, 2));
            @endphp
            <section class="panel-card">
                <div class="panel-head">
                    <div>
                        <h2>{{ $deal->deal_code }} · {{ $deal->listing->crop_name }}</h2>
                        <p>{{ $commission->payer->name }} ({{ ucfirst($commission->payer_role) }}) · Case #{{ $refundCase->id }}</p>
                    </div>
                    <span class="pill {{ $refundCase->status === 'refunded' ? '' : 'warn' }}">{{ str_replace('_', ' ', ucfirst($refundCase->status)) }}</span>
                </div>
                <p><strong>Original commission:</strong> ₹{{ number_format((float) $commission->commission_amount, 2) }}
                    · <strong>Refunded:</strong> ₹{{ number_format($totalRefundedForCase, 2) }}
                    · <strong>Remaining maximum:</strong> ₹{{ number_format($remaining, 2) }}</p>
                <p><strong>Cancellation reason:</strong> {{ $refundCase->reason }}</p>
                <p class="small-note">A partial refund leaves the commission marked as collected until the full commission amount is refunded. A refund requires an actual bank-debit reference and admin confirmation.</p>

                @if ($refundCase->refunds->isNotEmpty())
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>Refund</th><th>Amount</th><th>Bank reference</th><th>Recorded by</th><th>Receipt</th></tr></thead>
                            <tbody>
                            @foreach ($refundCase->refunds as $refund)
                                <tr>
                                    <td>{{ $refund->refunded_at->format('d M Y, h:i A') }}</td>
                                    <td class="money">₹{{ number_format((float) $refund->amount, 2) }}</td>
                                    <td>{{ $refund->bank_reference }}</td>
                                    <td>{{ $refund->recordedBy->name }}</td>
                                    <td>
                                        @if ($refund->invoice)
                                            <a class="panel-link" href="{{ route('documents.show', $refund->invoice) }}" target="_blank" rel="noopener">View</a>
                                            · <a class="panel-link" href="{{ route('documents.download', $refund->invoice) }}">Download</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if (in_array($refundCase->status, ['pending_review', 'partially_refunded'], true))
                    @if ($remaining > 0)
                        <form method="post" action="{{ route('admin.refunds.record', $refundCase) }}" style="margin-top:18px">
                            @csrf
                            <h3>Record verified bank refund</h3>
                            <div class="filters">
                                <div class="field">
                                    <label for="amount-{{ $refundCase->id }}">Amount (up to ₹{{ number_format($remaining, 2) }})</label>
                                    <input id="amount-{{ $refundCase->id }}" name="amount" type="number" min="0.01" max="{{ number_format($remaining, 2, '.', '') }}" step="0.01" value="{{ old('amount') }}" required>
                                </div>
                                <div class="field">
                                    <label for="bank-reference-{{ $refundCase->id }}">Bank / UPI debit reference</label>
                                    <input id="bank-reference-{{ $refundCase->id }}" name="bank_reference" minlength="6" maxlength="100" required>
                                </div>
                            </div>
                            <div class="field">
                                <label for="notes-{{ $refundCase->id }}">Admin notes (optional)</label>
                                <input id="notes-{{ $refundCase->id }}" name="notes" maxlength="500">
                            </div>
                            <label class="small-note">
                                <input type="checkbox" name="confirm_bank_debit" value="1" required>
                                I checked the business account and confirm this refund debit actually occurred.
                            </label>
                            <p><button class="button" type="submit">Record refund and issue receipt</button></p>
                        </form>
                    @endif

                    <form method="post" action="{{ route('admin.refunds.close', $refundCase) }}" style="margin-top:14px">
                        @csrf
                        <div class="field">
                            <label for="close-reason-{{ $refundCase->id }}">Close review without another refund</label>
                            <input id="close-reason-{{ $refundCase->id }}" name="reason" maxlength="500" required>
                        </div>
                        <button class="button danger" type="submit">Close case</button>
                    </form>
                @elseif ($refundCase->status === 'closed')
                    <p class="small-note">Closed by {{ $refundCase->closedBy?->name ?? 'an administrator' }}: {{ $refundCase->closed_reason }}</p>
                @endif

                <h3 style="margin-top:22px">Audit history</h3>
                @foreach ($refundCase->events as $event)
                    <p class="small-note">
                        {{ str_replace('_', ' ', ucfirst($event->event_type)) }} ·
                        {{ $event->actor?->name ?? 'System' }} · {{ $event->created_at->format('d M Y, h:i A') }}
                        @if (! empty($event->metadata['reason'])) · {{ $event->metadata['reason'] }} @endif
                    </p>
                @endforeach
            </section>
        @empty
            <div class="empty-state">No commission refund cases match this filter.</div>
        @endforelse
    </div>

    <div class="pagination">{{ $refundCases->links() }}</div>
@endsection
