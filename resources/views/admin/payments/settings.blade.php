@extends('layouts.admin')

@section('title', 'Payment settings')
@section('heading', 'Business UPI settings')

@section('content')
    <p class="page-description">Set only a business UPI ID whose ownership has been checked offline. Existing payment requests keep the UPI ID and QR image saved when they were created.</p>

    <section class="panel-card">
        <form method="post" action="{{ route('admin.payments.settings.update') }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <div class="field">
                <label for="upi_id">Verified business UPI ID</label>
                <input id="upi_id" name="upi_id" type="text" maxlength="255" value="{{ old('upi_id', $settings?->upi_id) }}" placeholder="business@bank" autocomplete="off">
            </div>
            <div class="field">
                <label for="qr_image">UPI QR image (optional; JPG, PNG or WebP, up to 5 MB)</label>
                <input id="qr_image" name="qr_image" type="file" accept="image/jpeg,image/png,image/webp">
            </div>
            @if ($qrUrl)
                <p><img src="{{ $qrUrl }}" alt="Current business UPI QR code" style="width:min(260px,100%);height:auto;border:1px solid #e4ebe6;border-radius:12px;padding:8px"></p>
                <label class="small-note"><input type="checkbox" name="remove_qr" value="1"> Remove QR from future payment requests</label>
            @endif
            <p class="footnote">Changing this setting affects new requests only. A QR image already referenced by an existing payment request is retained for that request.</p>
            <button class="button" type="submit">Save payment settings</button>
            <a class="button secondary" href="{{ route('admin.payments.index') }}">Back to payments</a>
        </form>
    </section>
@endsection
