@extends('layouts.marketplace')

@section('title', 'Delivery for '.$transaction->listing->crop_name)

@section('content')
    @php
        $statusLabels = [
            'not_requested' => 'Delivery not arranged',
            'quoted' => 'Quote awaiting farmer approval',
            'agreed' => 'Quote approved',
            'picked_up' => 'Crop picked up',
            'delivered' => 'Delivered · payment pending',
            'paid' => 'Delivered · driver paid',
            'cancelled' => 'Delivery cancelled',
        ];
    @endphp

    <div class="page-head">
        <div>
            <p class="small"><a class="price" href="{{ route('dashboard') }}">← Dashboard</a></p>
            <h1>{{ $transaction->listing->crop_name }} delivery</h1>
            <p class="muted">
                {{ $transaction->agreed_quantity }} quintal ·
                Farmer: {{ $transaction->farmer->name }} · Buyer: {{ $transaction->buyer->name }}
            </p>
            <p class="small muted">Deal ID: {{ $transaction->deal_code }}</p>
            <p class="small muted">Deal status: {{ str_replace('_', ' ', $transaction->status) }}</p>
            @if (in_array(auth()->id(), [$transaction->farmer_id, $transaction->buyer_id], true)
                && ($dealSummary = $transaction->invoices->firstWhere('document_type', 'deal_summary')))
                <p class="actions">
                    <a class="button secondary" href="{{ route('documents.show', $dealSummary) }}" target="_blank" rel="noopener">View deal summary PDF</a>
                    <a class="button secondary" href="{{ route('documents.download', $dealSummary) }}">Download deal summary PDF</a>
                </p>
            @endif
        </div>
        <span class="status">{{ $statusLabels[$transaction->delivery_status] ?? $transaction->delivery_status }}</span>
    </div>

    <section class="card" style="margin-bottom:16px">
        <h2>Deal history</h2>
        <div class="stack">
            @foreach ($transaction->events as $event)
                <div class="offer-row">
                    <div>
                        <strong>{{ ucfirst(str_replace('_', ' ', $event->event_type)) }}</strong>
                        <div class="small muted">
                            {{ $event->actor?->name ?? 'System' }} · {{ $event->created_at->format('d M Y, h:i A') }}
                        </div>
                        @if ($event->from_status || $event->to_status)
                            <div class="small muted">
                                {{ ucfirst($event->status_type) }} status:
                                {{ $event->from_status ? str_replace('_', ' ', $event->from_status).' → ' : '' }}
                                {{ str_replace('_', ' ', $event->to_status) }}
                            </div>
                        @endif
                        @if (($event->metadata['verified'] ?? null) === false)
                            <div class="small muted">Payment recorded by the buyer; not verified by the platform.</div>
                        @endif
                        @if ($event->event_type === 'deal_cancelled' && ! empty($event->metadata['reason']))
                            <div class="small muted">Reason: {{ $event->metadata['reason'] }}</div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    @if (in_array(auth()->id(), [$transaction->farmer_id, $transaction->buyer_id], true)
        && in_array($transaction->delivery_status, ['not_requested', 'quoted'], true)
        && ! in_array($transaction->status, ['completed', 'cancelled'], true))
        <section class="card" style="margin-top:16px">
            <h2>Cancel deal</h2>
            <p class="small muted">Either party can cancel before the farmer approves the delivery quote. After approval, contact an administrator.</p>
            <form method="post" action="{{ route('transactions.cancel', $transaction) }}">
                @csrf
                <div class="field">
                    <label for="cancellation_reason">Reason for cancellation</label>
                    <textarea id="cancellation_reason" name="cancellation_reason" maxlength="500" required>{{ old('cancellation_reason') }}</textarea>
                </div>
                <button class="button danger" type="submit">Cancel deal</button>
            </form>
        </section>
    @endif

    <section class="card delivery-guidance">
        <h2>Transparent delivery charge</h2>
        <p>
            The buyer pays the full approved delivery fee directly to the driver after delivery.
            It is separate from the crop price and is not deducted from the farmer's proceeds.
            The farmer must approve the quote before pickup.
        </p>
        <p class="small muted">
            Do not include this same trip's charge again as a transport deduction in the crop offer.
        </p>
        <p class="small muted">
            Fee formula: (distance × driver rate per km) + loading/handling + tolls.
            Agree on any extra charges before pickup.
        </p>
    </section>

    @if ($transaction->delivery_status !== 'not_requested')
        @php
            $pickupAddress = $transaction->listing->village.', '.$transaction->listing->district.', Bihar, India';
            $destinationAddress = $transaction->delivery_destination.', India';
            $googleMapsUrl = 'https://www.google.com/maps/dir/?api=1'
                .'&origin='.urlencode($pickupAddress)
                .'&destination='.urlencode($destinationAddress)
                .'&travelmode=driving';
        @endphp
        <section class="card" style="margin-top:16px">
            <h2>Delivery quote</h2>
            <p><strong>Driver / partner:</strong> {{ $transaction->delivery_partner_name }} · {{ $transaction->delivery_partner_phone }}</p>
            <p><strong>Vehicle:</strong> {{ $transaction->delivery_vehicle }}</p>
            <p><strong>Route:</strong> {{ $transaction->listing->village }}, {{ $transaction->listing->district }} → {{ $transaction->delivery_destination }}</p>
            <p><a class="button secondary" href="{{ $googleMapsUrl }}" target="_blank" rel="noopener">Open driving route in Google Maps</a></p>
            <p><strong>Distance:</strong> {{ number_format((float) $transaction->delivery_distance_km, 2) }} km × ₹{{ number_format((float) $transaction->delivery_rate_per_km, 2) }}/km</p>
            <p><strong>Handling:</strong> ₹{{ number_format((float) $transaction->delivery_handling_fee, 2) }} · <strong>Tolls:</strong> ₹{{ number_format((float) $transaction->delivery_toll_fee, 2) }}</p>
            <p class="price"><strong>Total delivery fee:</strong> ₹{{ number_format((float) $transaction->delivery_fee, 2) }}</p>
        </section>
    @endif

    @if (in_array($transaction->delivery_status, ['agreed', 'picked_up'], true) && $transaction->delivery_partner_id)
        @php
            $canShareLocation = auth()->user()->role === 'delivery_partner'
                && auth()->id() === $transaction->delivery_partner_id;
        @endphp
        <section
            class="card tracking-panel"
            data-delivery-tracking
            data-can-share="{{ $canShareLocation ? 'true' : 'false' }}"
            data-tracking-url="{{ route('transactions.delivery.tracking', $transaction) }}"
            data-start-url="{{ route('transactions.delivery.tracking.start', $transaction) }}"
            data-location-url="{{ route('transactions.delivery.tracking.location', $transaction) }}"
            data-stop-url="{{ route('transactions.delivery.tracking.stop', $transaction) }}"
            data-csrf-token="{{ csrf_token() }}"
            data-destination="{{ $transaction->delivery_destination }}"
        >
            <div class="tracking-header">
                <div>
                    <p class="small price">SHARED DELIVERY TRACKING</p>
                    <h2>Live driver location</h2>
                    <p class="small muted">The farmer, buyer and assigned driver can see updates for this delivery.</p>
                </div>
                <span class="status" data-tracking-status role="status">Waiting for driver location</span>
            </div>
            <div class="tracking-map" data-tracking-map aria-label="Live delivery map"></div>
            <div class="tracking-footer">
                <p class="small muted" data-location-updated>Waiting for the driver to start sharing.</p>
                <a class="button secondary" href="{{ $googleMapsUrl }}" data-live-navigation target="_blank" rel="noopener">
                    Open route in Google Maps
                </a>
            </div>
            @if ($canShareLocation)
                <div class="tracking-controls">
                    <label class="tracking-consent">
                        <input type="checkbox" data-tracking-consent>
                        <span>I agree to share my location with the farmer and buyer for this delivery.</span>
                    </label>
                    <div class="actions">
                        <button class="button" type="button" data-tracking-start>Start live sharing</button>
                        <button class="button secondary" type="button" data-tracking-stop>Stop sharing</button>
                    </div>
                </div>
                <p class="small muted">Keep this page open while sharing. Browser tracking may stop if you close the page or your device suspends it.</p>
            @endif
            <p class="small muted tracking-attribution">Map tiles © OpenStreetMap contributors. Map requests may reveal the viewed area to the tile provider.</p>
            <p class="errors tracking-error" data-tracking-error role="alert" hidden></p>
        </section>
    @endif

    @if (auth()->id() === $transaction->buyer_id && in_array($transaction->delivery_status, ['not_requested', 'quoted'], true))
        <section class="card" style="margin-top:16px">
            <h2>{{ $transaction->delivery_status === 'quoted' ? 'Update delivery quote' : 'Arrange delivery' }}</h2>
            <p class="small muted">Choose one of your approved drivers and enter the agreed charges. The system calculates the total; the farmer reviews it before pickup.</p>
            @if ($deliveryPartners->isEmpty())
                <p class="notice">Your roster has no approved drivers yet. <a class="price" href="{{ route('driver-roster.index') }}">Manage your drivers</a>. Drivers must register and be approved by an administrator first.</p>
            @endif
            <form method="post" action="{{ route('transactions.delivery.quote', $transaction) }}">
                @csrf
                <div class="field">
                    <label for="delivery_partner_id">Your approved driver</label>
                    <select id="delivery_partner_id" name="delivery_partner_id" required @disabled($deliveryPartners->isEmpty())>
                        <option value="">Select a verified driver</option>
                        @foreach ($deliveryPartners as $partner)
                            <option value="{{ $partner->id }}" @selected((string) old('delivery_partner_id', $transaction->delivery_partner_id) === (string) $partner->id)>
                                {{ $partner->name }} · {{ $partner->vehicle_type }} · {{ $partner->vehicle_registration }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="delivery_destination">Delivery village / address</label>
                    <input id="delivery_destination" name="delivery_destination" value="{{ old('delivery_destination', $transaction->delivery_destination ?: $transaction->buyer->village) }}" required maxlength="200">
                </div>
                <div class="field">
                    <label for="delivery_distance_km">Route distance (km)</label>
                    <input id="delivery_distance_km" name="delivery_distance_km" type="number" min="0.01" max="2000" step="0.01" value="{{ old('delivery_distance_km', $transaction->delivery_distance_km) }}" required>
                </div>
                <div class="field">
                    <label for="delivery_rate_per_km">Driver rate per km (₹)</label>
                    <input id="delivery_rate_per_km" name="delivery_rate_per_km" type="number" min="0.01" max="100000" step="0.01" value="{{ old('delivery_rate_per_km', $transaction->delivery_rate_per_km) }}" required>
                </div>
                <div class="field">
                    <label for="delivery_handling_fee">Loading / handling (₹)</label>
                    <input id="delivery_handling_fee" name="delivery_handling_fee" type="number" min="0" max="1000000" step="0.01" value="{{ old('delivery_handling_fee', $transaction->delivery_handling_fee ?? 0) }}">
                </div>
                <div class="field">
                    <label for="delivery_toll_fee">Tolls (₹)</label>
                    <input id="delivery_toll_fee" name="delivery_toll_fee" type="number" min="0" max="1000000" step="0.01" value="{{ old('delivery_toll_fee', $transaction->delivery_toll_fee ?? 0) }}">
                </div>
                <button class="button" type="submit" @disabled($deliveryPartners->isEmpty())>Send quote to farmer</button>
            </form>
        </section>
    @endif

    @if (auth()->id() === $transaction->farmer_id && $transaction->delivery_status === 'quoted')
        <section class="card" style="margin-top:16px">
            <h2>Approve the delivery quote</h2>
            <p>Check the driver, vehicle, destination and total fee above before approving.</p>
            <form method="post" action="{{ route('transactions.delivery.accept', $transaction) }}">
                @csrf
                <button class="button" type="submit">Approve delivery and fee</button>
            </form>
        </section>
    @endif

    @if (auth()->id() === $transaction->farmer_id && $transaction->delivery_status === 'agreed')
        <section class="card" style="margin-top:16px">
            <h2>Confirm crop pickup</h2>
            <p>Use this after the named driver has checked the crop and taken it.</p>
            <form method="post" action="{{ route('transactions.delivery.pickup', $transaction) }}">
                @csrf
                <button class="button" type="submit">Confirm driver picked up crop</button>
            </form>
        </section>
    @endif

    @if (auth()->id() === $transaction->buyer_id && $transaction->delivery_status === 'picked_up')
        <section class="card" style="margin-top:16px">
            <h2>Confirm delivery</h2>
            <p>Upload a photo showing the crop arrived, then record the driver's payment separately.</p>
            <form method="post" action="{{ route('transactions.delivery.complete', $transaction) }}" enctype="multipart/form-data">
                @csrf
                <div class="field">
                    <label for="delivery_proof">Delivery proof photo</label>
                    <input id="delivery_proof" name="delivery_proof" type="file" accept="image/*" required>
                </div>
                <button class="button" type="submit">Confirm crop received</button>
            </form>
        </section>
    @endif

    @if ($transaction->delivery_proof_path)
        <section class="card" style="margin-top:16px">
            <h2>Delivery proof</h2>
            <a class="price" href="{{ \Illuminate\Support\Facades\Storage::disk(config('filesystems.upload_disk'))->url($transaction->delivery_proof_path) }}" target="_blank" rel="noopener">View uploaded delivery photo</a>
        </section>
    @endif

    @if (auth()->id() === $transaction->buyer_id && $transaction->delivery_status === 'delivered')
        <section class="card" style="margin-top:16px">
            <h2>Record payment to driver</h2>
            <p>Pay the driver directly by cash or UPI, then record it here. This app does not transfer money.</p>
            <form method="post" action="{{ route('transactions.delivery.payment', $transaction) }}">
                @csrf
                <div class="field">
                    <label for="delivery_payment_method">Payment method</label>
                    <select id="delivery_payment_method" name="delivery_payment_method" required>
                        <option value="cash">Cash</option>
                        <option value="upi">UPI</option>
                    </select>
                </div>
                <div class="field">
                    <label for="delivery_payment_reference">UPI transaction reference (required for UPI)</label>
                    <input id="delivery_payment_reference" name="delivery_payment_reference" maxlength="100">
                </div>
                <button class="button" type="submit">I have paid the driver</button>
            </form>
        </section>
    @endif

    @if ($transaction->delivery_status === 'paid')
        <section class="card" style="margin-top:16px">
            <h2>Delivery payment recorded</h2>
            <p>₹{{ number_format((float) $transaction->delivery_fee, 2) }} paid by the buyer using {{ strtoupper($transaction->delivery_payment_method) }}.</p>
            @if ($transaction->delivery_payment_reference)
                <p><strong>UPI reference:</strong> {{ $transaction->delivery_payment_reference }}</p>
            @endif
            <p class="small muted">Recorded {{ $transaction->delivery_paid_at?->format('d M Y, h:i A') }}. The app records the payment; it does not verify or transfer it.</p>
        </section>
    @endif
@endsection

@push('styles')
    <style>
        .tracking-panel { margin-top:16px; }
        .tracking-header,.tracking-footer { display:flex; align-items:center; justify-content:space-between; gap:16px; }
        .tracking-header h2 { margin-bottom:6px; }
        .tracking-header p { margin:4px 0; }
        .tracking-map { width:100%; height:380px; margin-top:14px; overflow:hidden; border:1px solid #dfe7dc; border-radius:14px; background:#edf2e8; }
        .tracking-footer { margin-top:12px; }
        .tracking-controls { display:grid; gap:12px; margin-top:18px; padding-top:16px; border-top:1px solid #edf0e9; }
        .tracking-consent { display:flex; align-items:flex-start; gap:10px; color:var(--ink); font-size:14px; line-height:1.45; }
        .tracking-consent input { width:18px; height:18px; margin:1px 0 0; accent-color:var(--green); }
        .tracking-attribution { margin:12px 0 0; font-size:11px; }
        .tracking-error { margin:12px 0 0; }
        .tracking-error[hidden] { display:none; }
        @media(max-width:600px) {
            .tracking-header,.tracking-footer { align-items:flex-start; flex-direction:column; }
            .tracking-map { height:320px; }
            .tracking-footer .button { width:100%; }
        }
    </style>
@endpush

@push('scripts')
    @if (in_array($transaction->delivery_status, ['agreed', 'picked_up'], true) && $transaction->delivery_partner_id)
        @vite('resources/js/delivery-tracking.js')
    @endif
@endpush
