@extends('layouts.marketplace')

@section('title', 'My dashboard')

@section('content')
    <div class="page-head">
        <div>
            <h1>Hello, {{ auth()->user()->name }}</h1>
            <p class="muted">Your {{ auth()->user()->role }} dashboard</p>
        </div>
        @if (auth()->user()->role === 'farmer')
            <div class="actions">
                <a class="button secondary" href="{{ route('subscriptions.index') }}">Manage plan</a>
                <a class="button" href="{{ route('listings.create') }}">List a crop</a>
            </div>
        @elseif (auth()->user()->role === 'buyer')
            <div class="actions">
                <a class="button secondary" href="{{ route('driver-roster.index') }}">Manage my drivers</a>
                <a class="button secondary" href="{{ route('subscriptions.index') }}">Manage plan</a>
                <a class="button" href="{{ route('market') }}">Browse crops</a>
            </div>
        @else
            <a class="button" href="{{ route('market') }}">Browse crops</a>
        @endif
    </div>

    @if ($commissions->isNotEmpty())
        <h2>Platform service charges</h2>
        <div class="stack" style="margin-bottom:24px">
            @foreach ($commissions as $commission)
                <section class="card">
                    <div class="page-head">
                        <div>
                            <h3>{{ $commission->transaction->listing->crop_name }} · Deal {{ $commission->transaction->deal_code }}</h3>
                            <p class="small muted">
                                Platform commission: ₹{{ number_format((float) $commission->commission_amount, 2) }}
                                · {{ ucfirst($commission->payment_status) }}
                            </p>
                        </div>
                        @if ($commission->payment_status === 'pending')
                            <a class="button" href="{{ route('payments.commissions.show', $commission) }}">View UPI payment</a>
                        @endif
                    </div>
                    @if ($commission->paymentRequest)
                        <p class="small muted">
                            Payment reference: {{ $commission->paymentRequest->reference }}
                            · {{ ucfirst($commission->paymentRequest->status) }}
                        </p>
                    @endif
                </section>
            @endforeach
        </div>
    @endif

    @if ($transactions->isNotEmpty())
        <h2>Accepted deals & delivery</h2>
        <div class="stack" style="margin-bottom:24px">
            @foreach ($transactions as $transaction)
                <section class="card">
                    <div class="page-head">
                        <div>
                            <h3>{{ $transaction->listing->crop_name }} · {{ $transaction->agreed_quantity }} quintal</h3>
                            <p class="small muted">Deal ID: {{ $transaction->deal_code }}</p>
                            <p class="listing-location">
                                {{ auth()->user()->role === 'farmer' ? 'Buyer' : 'Farmer' }}:
                                {{ auth()->user()->role === 'farmer' ? $transaction->buyer->name : $transaction->farmer->name }}
                            </p>
                        </div>
                        <div class="actions">
                            <span class="status">Deal: {{ str_replace('_', ' ', $transaction->status) }}</span>
                            <span class="status">Delivery: {{ str_replace('_', ' ', $transaction->delivery_status) }}</span>
                        </div>
                    </div>
                    <a class="button secondary" href="{{ route('transactions.delivery', $transaction) }}">View deal & delivery</a>
                </section>
            @endforeach
        </div>
    @endif

    @if (auth()->user()->role === 'farmer')
        <h2>My crop listings</h2>
        <div class="stack">
            @forelse ($listings as $listing)
                <section class="card">
                    <div class="page-head">
                        <div>
                            <h3><a href="{{ route('listings.show', $listing) }}">{{ $listing->crop_name }}</a></h3>
                            <p class="listing-location">{{ $listing->quantity_quintal }} quintal · {{ $listing->village }}, {{ $listing->district }}</p>
                        </div>
                        <div class="actions">
                            <span class="status">{{ str_replace('_', ' ', $listing->status) }}</span>
                            @if (in_array($listing->status, ['listed', 'offers_received'], true))
                                <form method="post" action="{{ route('listings.cancel', $listing) }}">
                                    @csrf
                                    <button class="button danger" type="submit">Cancel listing</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    @forelse ($listing->pendingOffers as $offer)
                        <div class="offer-row">
                            <div>
                                <strong>{{ $offer->buyer->name }}</strong>
                                <div class="small muted">₹{{ number_format((float) $offer->price_per_quintal, 2) }}/quintal · Net ₹{{ number_format((float) $offer->net_amount, 2) }}</div>
                                @if ($offer->message)
                                    <div class="small">{{ $offer->message }}</div>
                                @endif
                            </div>
                            <div class="actions">
                                <form method="post" action="{{ route('offers.accept', $offer) }}">
                                    @csrf
                                    <button class="button" type="submit">Accept</button>
                                </form>
                                <form method="post" action="{{ route('offers.reject', $offer) }}">
                                    @csrf
                                    <button class="button danger" type="submit">Decline</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <p class="small muted">No pending offers for this listing.</p>
                    @endforelse
                </section>
            @empty
                <div class="empty">You have not listed any crops yet. <a class="price" href="{{ route('listings.create') }}">Create your first listing.</a></div>
            @endforelse
        </div>
    @else
        <h2>My offers</h2>
        <div class="grid">
            @forelse ($offers as $offer)
                <a class="listing-card" href="{{ route('listings.show', $offer->listing) }}">
                    <div class="page-head">
                        <h3>{{ $offer->listing->crop_name }}</h3>
                        <span class="status">{{ $offer->status }}</span>
                    </div>
                    <p class="listing-location">Farmer: {{ $offer->listing->farmer->name }} · {{ $offer->listing->village }}</p>
                    <div class="listing-meta">
                        <span>₹{{ number_format((float) $offer->price_per_quintal, 2) }}/quintal</span>
                        <span class="price">Net ₹{{ number_format((float) $offer->net_amount, 2) }}</span>
                    </div>
                </a>
            @empty
                <div class="empty" style="grid-column:1/-1">You have not sent any offers yet. <a class="price" href="{{ route('market') }}">Browse available crops.</a></div>
            @endforelse
        </div>
    @endif
@endsection
