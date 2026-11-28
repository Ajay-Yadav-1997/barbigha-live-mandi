@extends('layouts.marketplace')

@section('title', 'Sign in')

@section('content')
    <section class="card form-card">
        <h1>लॉगिन करें</h1>
        <p>अपनी फसल और खरीदारों के ऑफर देखने के लिए लॉगिन करें।</p>
        <form method="post" action="{{ route('login.store') }}">
            @csrf
            <div class="field">
                <label for="login">फ़ोन नंबर या ईमेल</label>
                <input id="login" name="login" type="text" value="{{ old('login') }}" autocomplete="username" inputmode="tel" placeholder="9876543210" required autofocus>
            </div>
            <div class="field">
                <label for="password">पासवर्ड</label>
                <div class="password-input">
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                    <button class="password-toggle" type="button" data-password-toggle
                        aria-controls="password" aria-label="Show password" aria-pressed="false">दिखाएँ</button>
                </div>
            </div>
            <div class="field">
                <label><input name="remember" type="checkbox" value="1"> लॉगिन याद रखें</label>
            </div>
            <button class="button" type="submit">लॉगिन करें</button>
        </form>
        <p class="small">नए किसान या खरीदार हैं? <a class="price" href="{{ route('register') }}">खाता बनाएँ</a></p>
    </section>
@endsection
