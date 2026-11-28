@extends('layouts.admin')

@section('title', 'Offer monitoring')
@section('heading', 'Offers')

@section('content')
    <p class="page-description">Review offer history and bid details. Farmers remain responsible for accepting or declining their offers.</p>
    <form class="filters" method="get" action="{{ route('admin.offers.index') }}">
        <div class="field"><label for="status">Offer status</label><select id="status" name="status"><option value="">All statuses</option>@foreach ($statuses as $status)<option value="{{ $status }}" @selected($selectedStatus === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
        <button class="button" type="submit">Apply filter</button>
    </form>
    <section class="panel-card">
        <div class="panel-head"><div><h2>Offer activity</h2><p>{{ number_format($offers->total()) }} matching offers</p></div></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Crop</th><th>Buyer</th><th>Farmer</th><th>Bid / quintal</th><th>Net offer</th><th>Status</th><th>Submitted</th></tr></thead>
                <tbody>
                @forelse ($offers as $offer)
                    <tr>
                        <td><span class="primary-cell">{{ $offer->listing->crop_name }}</span><span class="secondary-cell">Listing #{{ $offer->crop_listing_id }}</span></td>
                        <td>{{ $offer->buyer->name }}<span class="secondary-cell">{{ $offer->buyer->phone }}</span></td>
                        <td>{{ $offer->listing->farmer->name }}</td>
                        <td>₹{{ number_format((float) $offer->price_per_quintal, 2) }}</td>
                        <td class="money">₹{{ number_format((float) $offer->net_amount, 2) }}</td>
                        <td><span class="pill {{ $offer->status === 'pending' ? 'warn' : 'neutral' }}">{{ ucfirst($offer->status) }}</span></td>
                        <td>{{ $offer->created_at->format('d M Y, h:i A') }}</td>
                    </tr>
                @empty
                    <tr><td class="empty-state" colspan="7">No offers match that filter.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $offers->links() }}</div>
    </section>
@endsection
