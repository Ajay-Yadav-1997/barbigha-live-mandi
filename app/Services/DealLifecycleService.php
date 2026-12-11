<?php

namespace App\Services;

use App\Models\AdminActivityLog;
use App\Models\CropListing;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DealLifecycleService
{
    public function __construct(
        private readonly DealEventService $events,
        private readonly RefundService $refunds,
    ) {}

    public function cancelByParticipant(Transaction $transaction, User $actor, string $reason): void
    {
        $this->cancel($transaction, $actor, $reason, false);
    }

    public function cancelByAdmin(Transaction $transaction, User $actor, string $reason): void
    {
        $this->cancel($transaction, $actor, $reason, true);
    }

    private function cancel(Transaction $transaction, User $actor, string $reason, bool $adminAction): void
    {
        DB::transaction(function () use ($transaction, $actor, $reason, $adminAction): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $isParticipant = ($actor->role === 'farmer' && $actor->id === $lockedTransaction->farmer_id)
                || ($actor->role === 'buyer' && $actor->id === $lockedTransaction->buyer_id);

            if ($adminAction) {
                abort_unless($actor->role === 'admin', 403);
            } else {
                abort_unless($isParticipant, 403);
            }

            abort_unless(
                ! \in_array($lockedTransaction->status, ['completed', 'cancelled'], true)
                    && ! \in_array($lockedTransaction->delivery_status, ['delivered', 'paid', 'cancelled'], true),
                409,
                'A completed or cancelled deal cannot be cancelled.'
            );

            if (! $adminAction) {
                abort_unless(
                    \in_array($lockedTransaction->delivery_status, ['not_requested', 'quoted'], true),
                    409,
                    'Only an administrator can cancel after delivery approval.'
                );
            }

            $previousDealStatus = $lockedTransaction->status;
            $previousDeliveryStatus = $lockedTransaction->delivery_status;
            $cancelledAt = now();

            $lockedTransaction->update([
                'status' => 'cancelled',
                'delivery_status' => 'cancelled',
                'cancellation_reason' => $reason,
                'cancelled_by_user_id' => $actor->id,
                'cancelled_at' => $cancelledAt,
                'delivery_tracking_stopped_at' => $lockedTransaction->delivery_tracking_started_at
                    && ! $lockedTransaction->delivery_tracking_stopped_at
                    ? $cancelledAt
                    : $lockedTransaction->delivery_tracking_stopped_at,
            ]);

            CropListing::query()
                ->lockForUpdate()
                ->findOrFail($lockedTransaction->crop_listing_id)
                ->update(['status' => 'cancelled']);

            $this->events->record(
                $lockedTransaction,
                $actor,
                'deal_cancelled',
                'deal',
                $previousDealStatus,
                'cancelled',
                ['reason' => $reason],
            );

            if ($previousDeliveryStatus !== 'cancelled') {
                $this->events->record(
                    $lockedTransaction,
                    $actor,
                    'delivery_cancelled',
                    'delivery',
                    $previousDeliveryStatus,
                    'cancelled',
                );
            }

            $commission = $lockedTransaction->commission()->lockForUpdate()->first();
            if ($commission?->payment_status === 'pending') {
                $commission->update(['payment_status' => 'waived']);
                $this->events->record(
                    $lockedTransaction,
                    $actor,
                    'commission_waived',
                    'commission',
                    'pending',
                    'waived',
                    [
                        'commission_id' => $commission->id,
                        'amount' => $commission->commission_amount,
                    ],
                );
            } elseif ($commission?->payment_status === 'paid') {
                $this->events->record(
                    $lockedTransaction,
                    $actor,
                    'commission_refund_review_required',
                    'commission',
                    'paid',
                    'paid',
                    [
                        'commission_id' => $commission->id,
                        'amount' => $commission->commission_amount,
                    ],
                );
                $this->refunds->openReviewForCancelledCommission($commission, $actor);
            }

            if ($adminAction) {
                AdminActivityLog::query()->create([
                    'actor_id' => $actor->id,
                    'action' => 'deal.cancelled',
                    'subject_type' => 'Transaction',
                    'subject_id' => $lockedTransaction->id,
                    'details' => $reason,
                ]);
            }
        });
    }
}
