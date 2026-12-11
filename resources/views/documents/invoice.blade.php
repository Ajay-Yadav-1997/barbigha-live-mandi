<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->snapshot['title'] }} - {{ $invoice->document_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #193329; font-size: 12px; }
        h1 { margin: 0 0 5px; font-size: 22px; }
        h2 { margin: 22px 0 8px; font-size: 15px; }
        .muted { color: #64746b; }
        .number { color: #1d5b3b; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 9px; border-bottom: 1px solid #e3e8dc; text-align: left; }
        th { background: #f3f6ef; }
        .amount { text-align: right; white-space: nowrap; }
        .total { font-weight: bold; }
        .notice { margin-top: 26px; padding: 10px; background: #f3f6ef; }
    </style>
</head>
<body>
    <h1>{{ $invoice->snapshot['title'] }}</h1>
    <div class="number">Document No: {{ $invoice->document_number }}</div>
    <div class="muted">Issued: {{ $invoice->issued_at->format('d M Y, h:i A') }}</div>

    @if (! empty($invoice->snapshot['deal_code']))
        <p><strong>Deal ID:</strong> {{ $invoice->snapshot['deal_code'] }}</p>
    @endif
    @if (! empty($invoice->snapshot['deal_date']))
        <p><strong>Deal date:</strong> {{ $invoice->snapshot['deal_date'] }}</p>
    @endif
    @if (! empty($invoice->snapshot['payment_reference']))
        <p><strong>Payment reference:</strong> {{ $invoice->snapshot['payment_reference'] }}
            · <strong>UTR:</strong> {{ $invoice->snapshot['utr_reference'] }}</p>
    @endif
    @if (! empty($invoice->snapshot['bank_reference']))
        <p><strong>Refund bank reference:</strong> {{ $invoice->snapshot['bank_reference'] }}</p>
    @endif
    @if (! empty($invoice->snapshot['payment_date']))
        <p><strong>Payment verified:</strong> {{ $invoice->snapshot['payment_date'] }}</p>
    @endif

    @if (! empty($invoice->snapshot['farmer']) || ! empty($invoice->snapshot['buyer']))
        <h2>Parties</h2>
        <table>
            <thead><tr><th>Farmer</th><th>Buyer</th></tr></thead>
            <tbody><tr>
                <td>{{ $invoice->snapshot['farmer']['name'] ?? '—' }}<br>
                    {{ $invoice->snapshot['farmer']['phone'] ?? '' }}<br>
                    {{ $invoice->snapshot['farmer']['village'] ?? '' }} {{ $invoice->snapshot['farmer']['district'] ?? '' }}</td>
                <td>{{ $invoice->snapshot['buyer']['name'] ?? '—' }}<br>
                    {{ $invoice->snapshot['buyer']['phone'] ?? '' }}<br>
                    {{ $invoice->snapshot['buyer']['village'] ?? '' }} {{ $invoice->snapshot['buyer']['district'] ?? '' }}</td>
            </tr></tbody>
        </table>
    @elseif (! empty($invoice->snapshot['payer']))
        <p><strong>Paid by:</strong> {{ $invoice->snapshot['payer']['name'] ?? '—' }}
            {{ $invoice->snapshot['payer']['phone'] ?? '' }}</p>
    @endif

    @if (! empty($invoice->snapshot['crop_name']))
        <p><strong>Crop:</strong> {{ $invoice->snapshot['crop_name'] }}</p>
    @endif
    @if (! empty($invoice->snapshot['plan_name']))
        <p><strong>Plan:</strong> {{ $invoice->snapshot['plan_name'] }}</p>
        <p><strong>Activation:</strong> {{ $invoice->snapshot['activation_status'] ?? 'pending' }}
            @if (! empty($invoice->snapshot['activation_date']))
                · {{ $invoice->snapshot['activation_date'] }} to {{ $invoice->snapshot['expiry_date'] }}
            @endif
        </p>
    @endif

    <table>
        <thead><tr><th>Description</th><th>Quantity</th><th>Rate</th><th class="amount">Amount (INR)</th></tr></thead>
        <tbody>
            @foreach ($invoice->items as $item)
                <tr>
                    <td>{{ $item->description }}</td>
                    <td>{{ $item->quantity === null ? '—' : number_format((float) $item->quantity, 2).' '.($item->unit ?? '') }}</td>
                    <td>{{ $item->unit_price === null ? '—' : '₹'.number_format((float) $item->unit_price, 2) }}</td>
                    <td class="amount">₹{{ number_format((float) $item->amount, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (isset($invoice->snapshot['final_amount']))
        <p class="amount">Crop subtotal: ₹{{ number_format((float) $invoice->snapshot['crop_subtotal'], 2) }}</p>
        <p class="amount total">Final agreed amount: ₹{{ number_format((float) $invoice->snapshot['final_amount'], 2) }}</p>
    @elseif (isset($invoice->snapshot['amount']))
        <p class="amount total">Total: ₹{{ number_format((float) $invoice->snapshot['amount'], 2) }}</p>
    @endif
    @if (! empty($invoice->snapshot['purpose']))
        <p><strong>Purpose:</strong> {{ $invoice->snapshot['purpose'] }}</p>
    @endif
    @if (! empty($invoice->snapshot['commission_amount']))
        @if (isset($invoice->snapshot['rate']))
            <p><strong>Commission rate:</strong> {{ $invoice->snapshot['rate'] }}
                {{ $invoice->snapshot['commission_type'] === 'percentage' ? '%' : 'INR (fixed)' }}</p>
        @endif
        <p><strong>Original commission:</strong> ₹{{ number_format((float) $invoice->snapshot['commission_amount'], 2) }}</p>
    @endif
    @if (! empty($invoice->snapshot['refund_admin']))
        <p><strong>Refund verified by:</strong> {{ $invoice->snapshot['refund_admin'] }}</p>
    @endif
    @if (! empty($invoice->snapshot['payment_terms']))
        <p class="notice">{{ $invoice->snapshot['payment_terms'] }}</p>
    @endif
    @if (! empty($invoice->snapshot['tax_note']))
        <p class="notice">{{ $invoice->snapshot['tax_note'] }}</p>
    @endif
    @if (! empty($invoice->snapshot['verification_status']))
        <p class="notice">{{ $invoice->snapshot['verification_status'] }}</p>
    @endif
</body>
</html>
