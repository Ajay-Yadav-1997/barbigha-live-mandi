<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\ManualPaymentTransaction;
use App\Models\Refund;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class InvoiceService
{
    public function issueDealSummary(Transaction $transaction): Invoice
    {
        $key = 'deal_summary:'.$transaction->id;
        $existing = Invoice::query()->where('document_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        $transaction->loadMissing(['listing', 'farmer', 'buyer']);
        $quantity = (float) $transaction->agreed_quantity;
        $rate = (float) $transaction->agreed_price_per_quintal;
        $subtotal = round($quantity * $rate, 2);
        $issuedAt = now();

        return $this->create(
            $key,
            'deal_summary',
            [
                'title' => 'Deal Summary / Sale Record',
                'deal_code' => $transaction->deal_code,
                'deal_date' => $transaction->created_at?->toDateString() ?? $issuedAt->toDateString(),
                'farmer' => $this->partySnapshot($transaction->farmer),
                'buyer' => $this->partySnapshot($transaction->buyer),
                'crop_name' => $transaction->listing->crop_name,
                'crop_subtotal' => $subtotal,
                'payment_terms' => 'Payment terms are agreed directly between the farmer and buyer; they are not recorded by the platform.',
                'final_amount' => (float) $transaction->final_amount,
                'tax_note' => 'This deal summary is not a GST Tax Invoice.',
            ],
            [
                [
                    'description' => $transaction->listing->crop_name.' crop value',
                    'quantity' => $quantity,
                    'unit' => 'quintal',
                    'unit_price' => $rate,
                    'amount' => $subtotal,
                ],
                $this->chargeItem('Loading charges', $transaction->loading_cost),
                $this->chargeItem('Transport charges / deductions', $transaction->transport_cost),
                $this->chargeItem('Other agreed deductions', $transaction->other_deductions),
            ],
            $transaction->id,
            null,
            null,
            null,
            $issuedAt,
        );
    }

    public function issueVerifiedPaymentDocuments(ManualPaymentTransaction $payment): void
    {
        $payment->loadMissing([
            'paymentRequest.payer',
            'paymentRequest.commission.transaction.listing',
            'paymentRequest.commission.transaction.farmer',
            'paymentRequest.commission.transaction.buyer',
            'paymentRequest.subscription',
            'verifications',
        ]);
        abort_unless($payment->status === 'verified', 409, 'Documents can only be issued for verified payments.');

        $request = $payment->paymentRequest;
        $verification = $payment->verifications->firstWhere('decision', 'verified');
        abort_unless($verification, 409, 'The payment has no successful verification record.');

        $commonSnapshot = [
            'payment_reference' => $request->reference,
            'utr_reference' => $payment->utr_reference,
            'amount' => (float) $request->amount,
            'payment_date' => $verification->reviewed_at->toDateTimeString(),
            'verification_status' => 'Verified against business account credit',
            'payer' => $this->partySnapshot($request->payer),
        ];

        if ($request->purpose === 'commission') {
            $commission = $request->commission;
            $deal = $commission->transaction;
            $this->create(
                'commission_receipt:'.$payment->id,
                'commission_receipt',
                [
                    'title' => 'Platform Commission Receipt',
                    ...$commonSnapshot,
                    'deal_code' => $deal->deal_code,
                    'crop_name' => $deal->listing->crop_name,
                    'commission_type' => $commission->commission_type,
                    'rate' => (float) $commission->rate_snapshot,
                    'payer_role' => $commission->payer_role,
                    'commission_amount' => (float) $commission->commission_amount,
                ],
                [[
                    'description' => 'Platform commission for deal '.$deal->deal_code,
                    'amount' => (float) $commission->commission_amount,
                ]],
                $deal->id,
                $payment->id,
                null,
                $request->user_id,
            );
        } elseif ($request->purpose === 'subscription') {
            $subscription = $request->subscription;
            $this->create(
                'subscription_receipt:'.$payment->id,
                'subscription_receipt',
                [
                    'title' => 'Subscription Receipt',
                    ...$commonSnapshot,
                    'plan_name' => $subscription->plan_name_snapshot,
                    'activation_status' => $subscription->status,
                    'activation_date' => $subscription->starts_at?->toDateTimeString(),
                    'expiry_date' => $subscription->expires_at?->toDateTimeString(),
                ],
                [[
                    'description' => $subscription->plan_name_snapshot.' subscription',
                    'quantity' => $subscription->duration_days,
                    'unit' => 'days',
                    'amount' => (float) $request->amount,
                ]],
                null,
                $payment->id,
                $subscription->id,
                $request->user_id,
            );
        } else {
            abort(409, 'Unsupported verified payment purpose.');
        }

        $this->create(
            'payment_receipt:'.$payment->id,
            'payment_receipt',
            [
                'title' => 'Platform Payment Receipt',
                ...$commonSnapshot,
                'purpose' => $request->purpose === 'commission'
                    ? 'Platform commission'
                    : 'Subscription payment',
            ],
            [[
                'description' => $request->purpose === 'commission'
                    ? 'Platform commission payment'
                    : 'Subscription payment',
                'amount' => (float) $request->amount,
            ]],
            $request->commission?->transaction_id,
            $payment->id,
            $request->subscription_id,
            $request->user_id,
        );
    }

    public function issueRefundReceipt(Refund $refund): Invoice
    {
        $refund->loadMissing([
            'refundCase.commission.transaction.listing',
            'refundCase.commission.payer',
            'recordedBy',
            'invoice',
        ]);
        $refundCase = $refund->refundCase;
        $commission = $refundCase->commission;
        $deal = $commission->transaction;

        return $this->create(
            'refund_receipt:'.$refund->id,
            'refund_receipt',
            [
                'title' => 'Platform Commission Refund Receipt',
                'deal_code' => $deal->deal_code,
                'crop_name' => $deal->listing->crop_name,
                'payer' => $this->partySnapshot($commission->payer),
                'commission_amount' => (float) $commission->commission_amount,
                'amount' => (float) $refund->amount,
                'bank_reference' => $refund->bank_reference,
                'payment_date' => $refund->refunded_at->toDateTimeString(),
                'refund_admin' => $refund->recordedBy->name,
                'verification_status' => 'Admin confirmed the actual outbound bank debit',
            ],
            [[
                'description' => 'Verified platform commission refund for deal '.$deal->deal_code,
                'amount' => (float) $refund->amount,
            ]],
            $deal->id,
            null,
            null,
            $commission->payer_user_id,
            $refund->refunded_at,
            $refund->id,
        );
    }

    private function create(
        string $key,
        string $type,
        array $snapshot,
        array $items,
        ?int $transactionId,
        ?int $paymentTransactionId,
        ?int $subscriptionId,
        ?int $issuedToUserId,
        ?Carbon $issuedAt = null,
        ?int $refundId = null,
    ): Invoice {
        $existing = Invoice::query()->where('document_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        $issuedAt ??= now();
        $prefix = match ($type) {
            'deal_summary' => 'BLM-DS',
            'commission_receipt' => 'BLM-CR',
            'subscription_receipt' => 'BLM-SR',
            'payment_receipt' => 'BLM-PR',
            'refund_receipt' => 'BLM-RR',
            default => throw new \LogicException('Unsupported document type.'),
        };
        $invoice = Invoice::query()->create([
            'document_number' => $prefix.'-'.$issuedAt->format('Ymd').'-'.Str::upper((string) Str::ulid()),
            'document_type' => $type,
            'document_key' => $key,
            'transaction_id' => $transactionId,
            'payment_transaction_id' => $paymentTransactionId,
            'user_subscription_id' => $subscriptionId,
            'refund_id' => $refundId,
            'issued_to_user_id' => $issuedToUserId,
            'snapshot' => $snapshot,
            'issued_at' => $issuedAt,
        ]);
        $invoice->items()->createMany($items);

        return $invoice;
    }

    private function partySnapshot(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return [
            'name' => $user->name,
            'phone' => $user->phone,
            'village' => $user->village,
            'district' => $user->district,
        ];
    }

    private function chargeItem(string $description, mixed $amount): array
    {
        return [
            'description' => $description,
            'amount' => -abs((float) $amount),
        ];
    }
}
