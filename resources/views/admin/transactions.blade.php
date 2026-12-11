@extends('layouts.admin')

@section('title', 'Transactions and deliveries')
@section('heading', 'Transactions & delivery')

@section('content')
    <p class="page-description">Monitor crop deal progress and recorded driver payments. Payment records are informational, not verified transfers.</p>
    <form class="filters" method="get" action="{{ route('admin.transactions.index') }}">
        <div class="field"><label for="q">Search crop, farmer, or buyer</label><input id="q" name="q" value="{{ $filters['q'] }}" placeholder="Search transactions"></div>
        <div class="field"><label for="status">Crop deal status</label><select id="status" name="status"><option value="">All</option>@foreach ($statuses as $status)<option value="{{ $status }}" @selected($filters['status'] === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>@endforeach</select></div>
        <div class="field"><label for="delivery_status">Delivery status</label><select id="delivery_status" name="delivery_status"><option value="">All</option>@foreach ($deliveryStatuses as $status)<option value="{{ $status }}" @selected($filters['delivery_status'] === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>@endforeach</select></div>
        <button class="button" type="submit">Apply filters</button>
    </form>
    <section class="panel-card">
        <div class="panel-head"><div><h2>Marketplace transactions</h2><p>{{ number_format($transactions->total()) }} matching records</p></div></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Deal</th><th>Farmer / buyer</th><th>Crop amount</th><th>Driver / fee</th><th>Delivery / payment record</th><th>Action</th></tr></thead>
                <tbody>
                @forelse ($transactions as $transaction)
                    <tr>
                        <td><span class="primary-cell">{{ $transaction->deal_code }} · {{ $transaction->listing->crop_name }}</span><span class="secondary-cell">{{ str_replace('_', ' ', $transaction->status) }} · {{ $transaction->created_at->format('d M Y') }}</span></td>
                        <td><span class="primary-cell">{{ $transaction->farmer->name }}</span><span class="secondary-cell">Buyer: {{ $transaction->buyer->name }}</span></td>
                        <td class="money">₹{{ number_format((float) $transaction->final_amount, 2) }}</td>
                        <td>{{ $transaction->deliveryPartner?->name ?? 'Not assigned' }}<span class="secondary-cell">{{ $transaction->delivery_fee !== null ? 'Fee ₹'.number_format((float) $transaction->delivery_fee, 2) : 'No quote' }}</span></td>
                        <td>
                            <span class="pill {{ $transaction->delivery_status === 'paid' ? '' : 'neutral' }}">{{ str_replace('_', ' ', $transaction->delivery_status) }}</span>
                            @if ($transaction->delivery_payment_method)
                                <span class="secondary-cell">{{ strtoupper($transaction->delivery_payment_method) }} · {{ $transaction->delivery_payment_reference ?: 'No reference recorded' }}</span>
                            @endif
                            @if ($transaction->delivery_proof_path)
                                <span class="secondary-cell"><a class="panel-link" href="{{ \Illuminate\Support\Facades\Storage::disk(config('filesystems.upload_disk'))->url($transaction->delivery_proof_path) }}" target="_blank" rel="noopener">View delivery proof ↗</a></span>
                            @endif
                        </td>
                        <td>
                            @if (! in_array($transaction->status, ['completed', 'cancelled'], true)
                                && ! in_array($transaction->delivery_status, ['delivered', 'paid', 'cancelled'], true))
                                <form method="post" action="{{ route('admin.transactions.cancel', $transaction) }}">
                                    @csrf
                                    <label for="cancellation_reason_{{ $transaction->id }}">Cancellation reason</label>
                                    <input id="cancellation_reason_{{ $transaction->id }}" name="cancellation_reason" maxlength="500" placeholder="Reason" required>
                                    <button class="button danger" type="submit">Cancel deal</button>
                                </form>
                            @else
                                <span class="secondary-cell">No action available</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="empty-state" colspan="6">No transactions match those filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $transactions->links() }}</div>
    </section>
@endsection
