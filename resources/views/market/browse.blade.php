@extends('layouts.marketplace')

@section('title', 'Marketplace')

@section('content')
    <div class="page-head">
        <div>
            <h1>Crop marketplace</h1>
            <p class="muted">Browse available harvests from farmers in Bihar.</p>
        </div>
        @auth
            @if (auth()->user()->role === 'farmer')
                <a class="button" href="{{ route('listings.create') }}">List your crop</a>
            @endif
        @else
            <a class="button" href="{{ route('register') }}">Join the marketplace</a>
        @endauth
    </div>

    <form class="card filters" method="get" action="{{ route('market') }}">
        <div class="field">
            <label for="crop">Crop</label>
            <input id="crop" name="crop" value="{{ $crop }}" placeholder="e.g. Wheat">
        </div>
        <div class="field">
            <label for="village">Village</label>
            <input id="village" name="village" value="{{ $village }}" placeholder="Village name">
        </div>
        <button class="button" type="submit">Search</button>
    </form>

    <div class="grid" style="margin-top:20px">
        @forelse ($listings as $listing)
            <a class="listing-card" href="{{ route('listings.show', $listing) }}">
                @if ($listing->photo_url)
                    <img class="crop-photo" src="{{ $listing->photo_url }}" alt="Photo of {{ $listing->crop_name }}" loading="lazy">
                @else
                    <div class="crop-photo-placeholder">No crop photo available</div>
                @endif
                <h3>{{ $listing->crop_name }}</h3>
                <p class="listing-location">{{ $listing->village }}, {{ $listing->district }} · {{ $listing->farmer->name }}</p>
                <div class="listing-meta">
                    <span>{{ $listing->quantity_quintal }} quintal</span>
                    <span class="price">
                        {{ $listing->floor_price_per_quintal
                            ? 'Minimum ₹'.number_format((float) $listing->floor_price_per_quintal, 2).'/qtl'
                            : ($listing->expected_price ? '₹'.number_format((float) $listing->expected_price, 2).'/qtl' : 'Price on request') }}
                    </span>
                </div>
            </a>
        @empty
            <div class="empty" style="grid-column:1/-1">No crop listings match your search yet.</div>
        @endforelse
    </div>

    <div style="margin-top:20px">{{ $listings->links() }}</div>
@endsection
