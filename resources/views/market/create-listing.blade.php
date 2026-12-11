@extends('layouts.marketplace')

@section('title', 'List a crop')

@section('content')
    <section class="card form-card">
        <h1>List your crop</h1>
        <p>Share your harvest with buyers looking for local produce.</p>
        <form method="post" action="{{ route('listings.store') }}" enctype="multipart/form-data"
            data-district="{{ auth()->user()->district ?: 'Sheikhpura' }}">
            @csrf
            <div class="field">
                <label for="crop_name">Crop name</label>
                <input id="crop_name" name="crop_name" value="{{ old('crop_name') }}" required maxlength="100">
            </div>
            <div class="field">
                <label for="crop_type">Variety (optional)</label>
                <input id="crop_type" name="crop_type" value="{{ old('crop_type') }}" maxlength="50">
            </div>
            <div class="field">
                <label for="quantity_quintal">Quantity (quintals)</label>
                <input id="quantity_quintal" name="quantity_quintal" type="number" min="0.5" max="500" step="0.01" value="{{ old('quantity_quintal') }}" required>
            </div>
            <div class="field">
                <label for="village">Village</label>
                <input id="village" name="village" value="{{ old('village', auth()->user()->village) }}" required maxlength="100">
            </div>
            <div class="field">
                <label for="expected_price">Expected price per quintal (optional)</label>
                <input id="expected_price" name="expected_price" type="number" min="0" step="0.01" value="{{ old('expected_price') }}">
                <span id="mandi-reference-hint" class="small muted" aria-live="polite">
                    Enter a crop name to check its Bihar mandi reference. Your asking price stays editable.
                </span>
                <button id="use-mandi-reference" class="button secondary" type="button" hidden>Use suggested mandi price</button>
            </div>
            <div class="field">
                <label for="quality_grade">Standardized quality grade</label>
                <select id="quality_grade" name="quality_grade">
                    <option value="A" @selected(old('quality_grade', 'A') === 'A')>Grade A - premium</option>
                    <option value="B" @selected(old('quality_grade') === 'B')>Grade B - standard</option>
                    <option value="C" @selected(old('quality_grade') === 'C')>Grade C - lower grade</option>
                </select>
            </div>
            <div class="field">
                <label for="notes">Notes (optional)</label>
                <textarea id="notes" name="notes" maxlength="500">{{ old('notes') }}</textarea>
            </div>
            <div class="field">
                <label for="photo">Crop photo (required)</label>
                <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required>
                <span class="small muted">Upload a clear, recent photo of the crop being listed (maximum 4 MB).</span>
            </div>
            <button class="button" type="submit">Publish listing</button>
            <a class="button secondary" href="{{ route('dashboard') }}">Cancel</a>
        </form>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/listing-price.js') }}" defer></script>
@endpush
