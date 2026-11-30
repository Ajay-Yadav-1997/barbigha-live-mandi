@extends('layouts.marketplace')

@section('title', 'My drivers')

@section('content')
    <div class="page-head">
        <div>
            <h1>My drivers</h1>
            <p class="muted">Add approved driver accounts to your roster so you can assign them to deliveries.</p>
        </div>
        <a class="button secondary" href="{{ route('dashboard') }}">Back to dashboard</a>
    </div>

    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif

    <section class="card">
        <h2>Add an approved driver</h2>
        <p class="small muted">The driver must register on this app, select “Delivery Driver,” and be approved by an administrator before you can add them. Drivers keep their own sign-in and can share GPS for assigned deliveries.</p>
        <form method="post" action="{{ route('driver-roster.store') }}">
            @csrf
            <div class="field">
                <label for="phone">Driver's registered phone number</label>
                <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" inputmode="tel" autocomplete="tel" required maxlength="20">
                @error('phone')
                    <span class="errors" role="alert">{{ $message }}</span>
                @enderror
            </div>
            <button class="button" type="submit">Add driver</button>
        </form>
    </section>

    <h2 style="margin-top:24px">Drivers in my roster</h2>
    <div class="stack">
        @forelse ($drivers as $driver)
            <section class="card">
                <div class="page-head">
                    <div>
                        <h3>{{ $driver->name }}</h3>
                        <p class="listing-location">{{ $driver->phone }} · {{ $driver->vehicle_type }} · {{ $driver->vehicle_registration }}</p>
                    </div>
                    <form method="post" action="{{ route('driver-roster.destroy', $driver) }}">
                        @csrf
                        @method('DELETE')
                        <button class="button danger" type="submit">Remove</button>
                    </form>
                </div>
            </section>
        @empty
            <div class="empty">No drivers in your roster yet. Add a driver after their account is approved.</div>
        @endforelse
    </div>
@endsection
