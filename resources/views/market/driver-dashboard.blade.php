@extends('layouts.marketplace')

@section('title', 'Driver dashboard')

@section('content')
    <div class="page-head">
        <div>
            <h1>Driver dashboard</h1>
            <p class="muted">Your assigned crop deliveries.</p>
        </div>
        <span class="status">{{ auth()->user()->is_verified ? 'Approved' : 'Approval pending' }}</span>
    </div>

    @unless (auth()->user()->is_verified)
        <section class="card">
            <h2>Account awaiting approval</h2>
            <p>An administrator must verify your identity and vehicle documents before you can receive delivery assignments or use the tracking API.</p>
        </section>
    @else
        <section class="stack">
            @forelse ($deliveries as $transaction)
                <article class="card">
                    <h2>{{ $transaction->listing->crop_name }} · {{ $transaction->agreed_quantity }} quintal</h2>
                    <p>Pickup: {{ $transaction->listing->village }}, {{ $transaction->listing->district }}</p>
                    <p>Destination: {{ $transaction->delivery_destination }}</p>
                    <p>Farmer: {{ $transaction->farmer->name }} · Buyer: {{ $transaction->buyer->name }}</p>
                    <p>Delivery fee: ₹{{ number_format((float) $transaction->delivery_fee, 2) }}</p>
                    <a class="button secondary" href="{{ route('transactions.delivery', $transaction) }}">View delivery</a>
                </article>
            @empty
                <div class="empty">No active deliveries are assigned to you.</div>
            @endforelse
        </section>
    @endunless
@endsection
