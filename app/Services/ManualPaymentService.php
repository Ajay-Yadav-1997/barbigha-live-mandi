<?php

namespace App\Services;

use App\Models\AdminActivityLog;
use App\Models\BusinessPaymentSetting;
use App\Models\Commission;
use App\Models\ManualPaymentRequest;
use App\Models\ManualPaymentTransaction;
use App\Models\PaymentVerification;
use App\Models\UserSubscription;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ManualPaymentService
{
    public function __construct(
        private readonly DealEventService $events,
        private readonly SubscriptionService $subscriptions,
        private readonly InvoiceService $invoices,
        private readonly RefundService $refunds,
    ) {}

    public function createCommissionRequest(Commission $commission, User $payer): ManualPaymentRequest
    {
        return DB::transaction(function () use ($commission, $payer): ManualPaymentRequest {
            $lockedCommission = Commission::query()->lockForUpdate()->findOrFail($commission->id);

            abort_unless($lockedCommission->payer_user_id === $payer->id, 403);
            abort_unless($lockedCommission->payment_status === 'pending', 409, 'This commission is not payable.');
            abort_if((float) $lockedCommission->commission_amount <= 0, 409, 'This commission has no payable amount.');

            $existing = ManualPaymentRequest::query()
                ->where('commission_id', $lockedCommission->id)
                ->first();

            if ($existing) {
                abort_unless($existing->status === 'pending', 409, 'This payment request is no longer active.');

                return $existing;
            }

            $settings = BusinessPaymentSetting::query()->first();
            abort_if(blank($settings?->upi_id), 409, 'Business UPI payment details are not configured yet.');

            return ManualPaymentRequest::query()->create([
                'reference' => 'BLM-PAY-'.Str::upper((string) Str::ulid()),
                'user_id' => $payer->id,
                'commission_id' => $lockedCommission->id,
                'purpose' => 'commission',
                'amount' => $lockedCommission->commission_amount,
                'upi_id_snapshot' => $settings->upi_id,
                'qr_image_path_snapshot' => $settings->qr_image_path,
                'status' => 'pending',
            ]);
        });
    }

    public function createSubscriptionRequest(
        UserSubscription $subscription,
        User $payer,
    ): ManualPaymentRequest {
        return DB::transaction(function () use ($subscription, $payer): ManualPaymentRequest {
            $lockedSubscription = UserSubscription::query()->lockForUpdate()->findOrFail($subscription->id);

            abort_unless($lockedSubscription->user_id === $payer->id, 403);
            abort_unless($lockedSubscription->status === 'pending_payment', 409, 'This subscription is not awaiting payment.');

            $existing = ManualPaymentRequest::query()
                ->where('subscription_id', $lockedSubscription->id)
                ->first();

            if ($existing) {
                abort_unless($existing->status === 'pending', 409, 'This subscription payment request is no longer active.');

                return $existing;
            }

            $settings = BusinessPaymentSetting::query()->first();
            abort_if(blank($settings?->upi_id), 409, 'Business UPI payment details are not configured yet.');

            return ManualPaymentRequest::query()->create([
                'reference' => 'BLM-PAY-'.Str::upper((string) Str::ulid()),
                'user_id' => $payer->id,
                'subscription_id' => $lockedSubscription->id,
                'purpose' => 'subscription',
                'amount' => $lockedSubscription->price_paid,
                'upi_id_snapshot' => $settings->upi_id,
                'qr_image_path_snapshot' => $settings->qr_image_path,
                'status' => 'pending',
            ]);
        });
    }

    public function submitCommissionPayment(
        ManualPaymentRequest $paymentRequest,
        User $payer,
        string $utrReference,
        UploadedFile $proof,
    ): ManualPaymentTransaction {
        return $this->submitPayment($paymentRequest, $payer, $utrReference, $proof, 'commission');
    }

    public function submitSubscriptionPayment(
        ManualPaymentRequest $paymentRequest,
        User $payer,
        string $utrReference,
        UploadedFile $proof,
    ): ManualPaymentTransaction {
        return $this->submitPayment($paymentRequest, $payer, $utrReference, $proof, 'subscription');
    }

    private function submitPayment(
        ManualPaymentRequest $paymentRequest,
        User $payer,
        string $utrReference,
        UploadedFile $proof,
        string $expectedPurpose,
    ): ManualPaymentTransaction {
        $disk = config('filesystems.private_upload_disk');
        $proofPath = $proof->store('payment-proofs', $disk);
        abort_if($proofPath === false, 500, 'Payment proof could not be stored.');

        $saved = false;

        try {
            $paymentTransaction = DB::transaction(function () use (
                $paymentRequest,
                $payer,
                $utrReference,
                $proofPath,
                $expectedPurpose,
            ): ManualPaymentTransaction {
                $lockedRequest = ManualPaymentRequest::query()->lockForUpdate()->findOrFail($paymentRequest->id);
                abort_unless($lockedRequest->user_id === $payer->id, 403);
                abort_unless(
                    $lockedRequest->status === 'pending' && $lockedRequest->purpose === $expectedPurpose,
                    409,
                    'This payment request is not active.',
                );

                if ($expectedPurpose === 'commission') {
                    abort_unless($lockedRequest->commission_id !== null && $lockedRequest->subscription_id === null, 409);
                    $commission = Commission::query()->lockForUpdate()->findOrFail($lockedRequest->commission_id);
                    abort_unless($commission->payment_status === 'pending', 409, 'This commission is not payable.');
                } else {
                    abort_unless($lockedRequest->subscription_id !== null && $lockedRequest->commission_id === null, 409);
                    $subscription = UserSubscription::query()->lockForUpdate()->findOrFail($lockedRequest->subscription_id);
                    abort_unless($subscription->status === 'pending_payment', 409, 'This subscription is not awaiting payment.');
                }

                $hasPendingSubmission = ManualPaymentTransaction::query()
                    ->where('payment_request_id', $lockedRequest->id)
                    ->where('status', 'pending_verification')
                    ->exists();
                abort_if($hasPendingSubmission, 409, 'A payment for this request is already awaiting verification.');

                return ManualPaymentTransaction::query()->create([
                    'payment_request_id' => $lockedRequest->id,
                    'submitted_by_user_id' => $payer->id,
                    'utr_reference' => $utrReference,
                    'proof_path' => $proofPath,
                    'status' => 'pending_verification',
                    'submitted_at' => now(),
                ]);
            });

            $saved = true;

            return $paymentTransaction;
        } finally {
            if (! $saved) {
                Storage::disk($disk)->delete($proofPath);
            }
        }
    }

    public function verify(
        ManualPaymentTransaction $paymentTransaction,
        User $admin,
        string $decision,
        ?string $notes,
    ): ManualPaymentTransaction {
        abort_unless($admin->role === 'admin', 403);

        return DB::transaction(function () use ($paymentTransaction, $admin, $decision, $notes): ManualPaymentTransaction {
            $lockedPayment = ManualPaymentTransaction::query()
                ->lockForUpdate()
                ->findOrFail($paymentTransaction->id);
            abort_unless($lockedPayment->status === 'pending_verification', 409, 'This payment has already been reviewed.');

            $lockedRequest = ManualPaymentRequest::query()
                ->lockForUpdate()
                ->findOrFail($lockedPayment->payment_request_id);
            $commission = null;
            $subscription = null;
            $previousCommissionStatus = null;

            if ($lockedRequest->purpose === 'commission') {
                abort_unless($lockedRequest->commission_id !== null && $lockedRequest->subscription_id === null, 409);
                $commission = Commission::query()->lockForUpdate()->findOrFail($lockedRequest->commission_id);
                $previousCommissionStatus = $commission->payment_status;
            } elseif ($lockedRequest->purpose === 'subscription') {
                abort_unless($lockedRequest->subscription_id !== null && $lockedRequest->commission_id === null, 409);
                $subscription = UserSubscription::query()->lockForUpdate()->findOrFail($lockedRequest->subscription_id);
            } else {
                abort(409, 'This payment request has an unsupported purpose.');
            }

            $reviewedAt = now();

            if ($decision === 'verified') {
                abort_unless($lockedRequest->status === 'pending', 409, 'This payment request is not active.');
                if ($lockedRequest->purpose === 'commission') {
                    abort_unless(
                        \in_array($previousCommissionStatus, ['pending', 'waived'], true),
                        409,
                        'This commission cannot accept another payment.',
                    );
                } else {
                    abort_unless($subscription?->status === 'pending_payment', 409, 'This subscription is not awaiting payment.');
                }
            }

            $lockedPayment->update([
                'status' => $decision,
            ]);
            PaymentVerification::query()->create([
                'payment_transaction_id' => $lockedPayment->id,
                'admin_user_id' => $admin->id,
                'decision' => $decision,
                'notes' => $notes,
                'reviewed_at' => $reviewedAt,
            ]);

            if ($decision === 'verified') {
                $lockedRequest->update(['status' => 'verified']);
                if ($lockedRequest->purpose === 'commission') {
                    $commission->update(['payment_status' => 'paid']);
                    $deal = Transaction::query()->findOrFail($commission->transaction_id);
                    $wasWaived = $previousCommissionStatus === 'waived';
                    $this->events->record(
                        $deal,
                        $admin,
                        $wasWaived ? 'commission_payment_verified_after_cancellation' : 'commission_payment_verified',
                        'commission',
                        $previousCommissionStatus,
                        'paid',
                        [
                            'commission_id' => $commission->id,
                            'amount' => $commission->commission_amount,
                            'payment_reference' => $lockedRequest->reference,
                        ],
                    );

                    if ($wasWaived) {
                        $this->events->record(
                            $deal,
                            $admin,
                            'commission_refund_review_required',
                            'commission',
                            'paid',
                            'paid',
                            [
                                'commission_id' => $commission->id,
                                'amount' => $commission->commission_amount,
                                'payment_reference' => $lockedRequest->reference,
                            ],
                        );
                        $this->refunds->openReviewForCancelledCommission($commission, $admin);
                    }
                } else {
                    $this->subscriptions->activateVerifiedSubscription($subscription);
                    $subscription->refresh();
                }
                $this->invoices->issueVerifiedPaymentDocuments($lockedPayment);
            }

            AdminActivityLog::query()->create([
                'actor_id' => $admin->id,
                'action' => 'payment.'.$decision,
                'subject_type' => 'ManualPaymentTransaction',
                'subject_id' => $lockedPayment->id,
                'details' => $decision === 'verified'
                    ? 'Bank credit confirmed for '.$lockedRequest->reference.'.'
                    : 'Payment rejected for '.$lockedRequest->reference.($notes ? ': '.$notes : '.'),
            ]);

            return $lockedPayment->fresh();
        });
    }
}
