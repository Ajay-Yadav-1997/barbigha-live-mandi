@extends('layouts.marketplace')

@section('title', $listing->crop_name)

@section('content')
    <div class="page-head">
        <div>
            <p class="small"><a class="price" href="{{ route('market') }}">← Marketplace</a></p>
            <h1>{{ $listing->crop_name }}</h1>
            <p class="muted">{{ $listing->village }}, {{ $listing->district }} · Listed by {{ $listing->farmer->name }}</p>
        </div>
        <span class="status">{{ str_replace('_', ' ', $listing->status) }}</span>
    </div>

    <div class="grid">
        <section class="card">
            <h2>Crop details</h2>
            @if ($listing->photo_url)
                <img class="crop-photo crop-photo-detail" src="{{ $listing->photo_url }}" alt="Photo of {{ $listing->crop_name }}">
            @else
                <p class="muted">No crop photo is available for this listing.</p>
            @endif
            <p><strong>Quantity:</strong> {{ $listing->quantity_quintal }} quintal</p>
            @if ($listing->crop_type)
                <p><strong>Variety:</strong> {{ $listing->crop_type }}</p>
            @endif
            <p><strong>Quality grade:</strong> Grade {{ $listing->quality_grade ?? 'A' }}</p>
            @if ($listing->reference_price_per_quintal)
                <p><strong>Mandi reference (guide):</strong> ₹{{ number_format((float) $listing->reference_price_per_quintal, 2) }}/quintal. Farmer and buyer prices can be customized; buyer offers must meet the displayed minimum bid.</p>
            @endif
            @if ($listing->floor_price_per_quintal)
                <p><strong>Minimum valid bid:</strong> ₹{{ number_format((float) $listing->floor_price_per_quintal, 2) }}/quintal
                    @if ($listing->mandi_market) · {{ $listing->mandi_market }} @endif
                </p>
            @endif
            <p><strong>Expected price:</strong>
                {{ $listing->expected_price ? '₹'.number_format((float) $listing->expected_price, 2).' per quintal' : 'Price on request' }}
            </p>
            @if ($listing->notes)
                <p><strong>Notes:</strong> {{ $listing->notes }}</p>
            @endif
        </section>

        @if ($isOwner)
            <section class="card">
                <h2>Offers received</h2>
                @forelse ($offers as $offer)
                    <div class="offer-row">
                        <div>
                            <strong>{{ $offer->buyer->name }}</strong>
                            <div class="small muted">₹{{ number_format((float) $offer->price_per_quintal, 2) }}/quintal · Net ₹{{ number_format((float) $offer->net_amount, 2) }}</div>
                            <span class="status">{{ $offer->status }}</span>
                        </div>
                        @if ($offer->status === 'pending')
                            <div class="actions">
                                <form method="post" action="{{ route('offers.accept', $offer) }}">
                                    @csrf
                                    <button class="button" type="submit">Accept offer</button>
                                </form>
                                <form method="post" action="{{ route('offers.reject', $offer) }}">
                                    @csrf
                                    <button class="button danger" type="submit">Decline</button>
                                </form>
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="muted">No offers yet. Buyers can send offers from this page.</p>
                @endforelse
            </section>
        @elseif (auth()->check() && auth()->user()->role === 'buyer' && in_array($listing->status, ['listed', 'offers_received'], true))
            <section class="card">
                <h2>{{ $myOffer ? 'Update your offer' : 'Make an offer' }}</h2>
                <form method="post" action="{{ route('offers.store', $listing) }}">
                    @csrf
                    <div class="field">
                        <label for="price_per_quintal">Your price per quintal (₹)</label>
                        <input id="price_per_quintal" name="price_per_quintal" type="number"
                            min="{{ $listing->floor_price_per_quintal ? (float) $listing->floor_price_per_quintal : 100 }}"
                            step="0.01" value="{{ old('price_per_quintal', $myOffer?->price_per_quintal) }}" required>
                    </div>
                    <div class="field">
                        <label for="transport_cost">Transport cost (₹)</label>
                        <input id="transport_cost" name="transport_cost" type="number" min="0" step="0.01" value="{{ old('transport_cost', $myOffer?->transport_cost ?? 0) }}">
                    </div>
                    <div class="field">
                        <label for="loading_cost">Loading cost (₹)</label>
                        <input id="loading_cost" name="loading_cost" type="number" min="0" step="0.01" value="{{ old('loading_cost', $myOffer?->loading_cost ?? 0) }}">
                    </div>
                    <div class="field">
                        <label for="other_cost">Other costs (₹)</label>
                        <input id="other_cost" name="other_cost" type="number" min="0" step="0.01" value="{{ old('other_cost', $myOffer?->other_cost ?? 0) }}">
                    </div>
                    <div class="field">
                        <label for="message">Message (optional)</label>
                        <textarea id="message" name="message" maxlength="300">{{ old('message', $myOffer?->message) }}</textarea>
                    </div>
                    <button class="button" type="submit">Send offer</button>
                </form>
            </section>
        @elseif (! auth()->check() && in_array($listing->status, ['listed', 'offers_received'], true))
            <section class="card">
                <h2>Interested in this crop?</h2>
                <p>Sign in as a buyer to make an offer to the farmer.</p>
                <a class="button" href="{{ route('login') }}">Sign in to offer</a>
                <a class="button secondary" href="{{ route('register') }}">Create account</a>
            </section>
        @endif
    </div>
@endsection
