<?php

namespace App\Services;

use App\Models\AdminActivityLog;
use App\Models\Commission;
use App\Models\Refund;
use App\Models\RefundCase;
use App\Models\RefundEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RefundService
{
    public function __construct(private readonly InvoiceService $invoices) {}

    public function openReviewForCancelledCommission(Commission $commission, User $actor): RefundCase
    {
        return DB::transaction(function () use ($commission, $actor): RefundCase {
            $lockedCommission = Commission::query()->lockForUpdate()->findOrFail($commission->id);
            abort_unless($lockedCommission->payment_status === 'paid', 409, 'Only collected commissions can be reviewed for refund.');

            $deal = $lockedCommission->transaction()->firstOrFail();
            abort_unless($deal->status === 'cancelled', 409, 'A commission refund review requires a cancelled deal.');

            $existing = RefundCase::query()
                ->where('commission_id', $lockedCommission->id)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return $existing;
            }

            $reason = $deal->cancellation_reason ?: 'Deal cancelled; admin review required for the collected platform commission.';
            $refundCase = RefundCase::query()->create([
                'commission_id' => $lockedCommission->id,
                'opened_by_user_id' => $actor->id,
                'reason' => $reason,
                'status' => 'pending_review',
            ]);
            $refundCase->events()->create([
                'actor_user_id' => $actor->id,
                'event_type' => 'case_opened',
                'to_status' => 'pending_review',
                'metadata' => ['reason' => $reason],
            ]);

            return $refundCase;
        });
    }

    public function recordVerifiedRefund(
        RefundCase $refundCase,
        User $admin,
        float $amount,
        string $bankReference,
        ?string $notes,
    ): Refund {
        abort_unless($admin->role === 'admin', 403);

        return DB::transaction(function () use ($refundCase, $admin, $amount, $bankReference, $notes): Refund {
            $lockedCase = RefundCase::query()->lockForUpdate()->findOrFail($refundCase->id);
            abort_unless(
                \in_array($lockedCase->status, ['pending_review', 'partially_refunded'], true),
                409,
                'This refund case is no longer open.',
            );
            $commission = Commission::query()->lockForUpdate()->findOrFail($lockedCase->commission_id);
            abort_unless($commission->payment_status === 'paid', 409, 'Only collected commissions can be refunded.');

            $previousStatus = $lockedCase->status;
            $alreadyRefunded = (float) $lockedCase->refunds()->sum('amount');
            $remaining = round((float) $commission->commission_amount - $alreadyRefunded, 2);
            $amount = round($amount, 2);
            if ($amount <= 0 || $amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'Refund must be greater than zero and cannot exceed the remaining collected commission of ₹'
                        .number_format($remaining, 2).'.',
                ]);
            }

            $refundedAt = now();
            $refund = $lockedCase->refunds()->create([
                'amount' => $amount,
                'bank_reference' => $bankReference,
                'recorded_by_user_id' => $admin->id,
                'refunded_at' => $refundedAt,
                'notes' => $notes,
            ]);
            $totalRefunded = round($alreadyRefunded + $amount, 2);
            $isFullyRefunded = $totalRefunded >= (float) $commission->commission_amount;
            $newStatus = $isFullyRefunded ? 'refunded' : 'partially_refunded';

            $lockedCase->update(['status' => $newStatus]);
            if ($isFullyRefunded) {
                $commission->update(['payment_status' => 'refunded']);
            }

            $lockedCase->events()->create([
                'refund_id' => $refund->id,
                'actor_user_id' => $admin->id,
                'event_type' => 'refund_recorded',
                'from_status' => $previousStatus,
                'to_status' => $newStatus,
                'metadata' => [
                    'amount' => $amount,
                    'total_refunded' => $totalRefunded,
                    'remaining' => round((float) $commission->commission_amount - $totalRefunded, 2),
                    'bank_reference' => $bankReference,
                ],
            ]);
            $this->invoices->issueRefundReceipt($refund);

            AdminActivityLog::query()->create([
                'actor_id' => $admin->id,
                'action' => 'refund.recorded',
                'subject_type' => 'Refund',
                'subject_id' => $refund->id,
                'details' => 'Verified actual bank debit of ₹'.number_format($amount, 2)
                    .' for deal '.$commission->transaction()->value('deal_code').'.',
            ]);

            return $refund;
        });
    }

    public function closeWithoutRefund(RefundCase $refundCase, User $admin, string $reason): RefundCase
    {
        abort_unless($admin->role === 'admin', 403);

        return DB::transaction(function () use ($refundCase, $admin, $reason): RefundCase {
            $lockedCase = RefundCase::query()->lockForUpdate()->findOrFail($refundCase->id);
            abort_unless(
                \in_array($lockedCase->status, ['pending_review', 'partially_refunded'], true),
                409,
                'This refund case is no longer open.',
            );
            $previousStatus = $lockedCase->status;
            $totalRefunded = (float) $lockedCase->refunds()->sum('amount');

            $lockedCase->update([
                'status' => 'closed',
                'closed_by_user_id' => $admin->id,
                'closed_at' => now(),
                'closed_reason' => $reason,
            ]);
            RefundEvent::query()->create([
                'refund_case_id' => $lockedCase->id,
                'actor_user_id' => $admin->id,
                'event_type' => 'case_closed',
                'from_status' => $previousStatus,
                'to_status' => 'closed',
                'metadata' => [
                    'reason' => $reason,
                    'previously_refunded' => $totalRefunded,
                ],
            ]);
            AdminActivityLog::query()->create([
                'actor_id' => $admin->id,
                'action' => 'refund.case_closed',
                'subject_type' => 'RefundCase',
                'subject_id' => $lockedCase->id,
                'details' => $reason,
            ]);

            return $lockedCase->fresh();
        });
    }
}
