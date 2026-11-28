@extends('layouts.marketplace')

@section('title', 'Create account')

@section('content')
    <section class="card form-card">
        <h1>बरबीघा मंडी से जुड़ें</h1>
        <p>किसान, खरीदार या डिलीवरी ड्राइवर के रूप में अपना खाता बनाएँ।</p>
        <form method="post" action="{{ route('register.store') }}">
            @csrf
            <div class="field">
                <label for="name">पूरा नाम</label>
                <input id="name" name="name" value="{{ old('name') }}" autocomplete="name" required>
            </div>
            <div class="field">
                <label for="phone">फ़ोन नंबर</label>
                <input id="phone" name="phone" type="tel" inputmode="numeric" pattern="[0-9]{10,15}" value="{{ old('phone') }}" autocomplete="tel" required>
            </div>
            <div class="field">
                <label for="email">ईमेल (वैकल्पिक)</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email">
            </div>
            <div class="field">
                <label for="role">मैं हूँ</label>
                <select id="role" name="role" required>
                    <option value="">खाता प्रकार चुनें</option>
                    <option value="farmer" @selected(old('role') === 'farmer')>किसान</option>
                    <option value="buyer" @selected(old('role') === 'buyer')>खरीदार</option>
                    <option value="delivery_partner" @selected(old('role') === 'delivery_partner')>डिलीवरी ड्राइवर</option>
                </select>
            </div>
            <div class="field">
                <label for="vehicle_type">वाहन का प्रकार (ड्राइवर के लिए)</label>
                <input id="vehicle_type" name="vehicle_type" value="{{ old('vehicle_type') }}" maxlength="100">
            </div>
            <div class="field">
                <label for="vehicle_registration">वाहन नंबर (ड्राइवर के लिए)</label>
                <input id="vehicle_registration" name="vehicle_registration" value="{{ old('vehicle_registration') }}" maxlength="30">
            </div>
            <div class="field">
                <label for="village">गाँव (वैकल्पिक)</label>
                <input id="village" name="village" value="{{ old('village') }}" autocomplete="address-level2">
            </div>
            <div class="field">
                <label for="district">ज़िला</label>
                <input id="district" name="district" value="{{ old('district', 'Sheikhpura') }}" autocomplete="address-level1">
            </div>
            <div class="field">
                <label for="password">पासवर्ड (कम-से-कम 8 अक्षर)</label>
                <div class="password-input">
                    <input id="password" name="password" type="password" autocomplete="new-password" required>
                    <button class="password-toggle" type="button" data-password-toggle
                        aria-controls="password" aria-label="Show password" aria-pressed="false">दिखाएँ</button>
                </div>
            </div>
            <div class="field">
                <label for="password_confirmation">पासवर्ड दोबारा लिखें</label>
                <div class="password-input">
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                    <button class="password-toggle" type="button" data-password-toggle
                        aria-controls="password_confirmation" aria-label="Show password" aria-pressed="false">दिखाएँ</button>
                </div>
            </div>
            <button class="button" type="submit">खाता बनाएँ</button>
        </form>
        <p class="small">पहले से खाता है? <a class="price" href="{{ route('login') }}">लॉगिन करें</a></p>
    </section>
@endsection
