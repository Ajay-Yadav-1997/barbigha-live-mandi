<?php

namespace App\Services;

use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Transaction;
use LogicException;

class CommissionService
{
    public function createForTransaction(Transaction $transaction): ?Commission
    {
        $existing = $transaction->commission()->first();
        if ($existing) {
            return $existing;
        }

        $calculatedAt = $transaction->created_at ?? now();
        $dealDate = $calculatedAt->toDateString();
        $rule = CommissionRule::query()
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $dealDate)
            ->where(function ($query) use ($dealDate): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $dealDate);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if (! $rule) {
            return null;
        }

        $baseAmount = match ($rule->calculation_base) {
            'crop_amount' => round(
                (float) $transaction->agreed_price_per_quintal * (float) $transaction->agreed_quantity,
                2,
            ),
            'deal_net_amount' => $this->netDealAmount($transaction),
            default => throw new LogicException('Unsupported commission calculation base.'),
        };
        $commissionAmount = $rule->commission_type === 'percentage'
            ? round($baseAmount * (float) $rule->rate / 100, 2)
            : round((float) $rule->rate, 2);
        $payerId = $rule->payer_role === 'farmer' ? $transaction->farmer_id : $transaction->buyer_id;

        return $transaction->commission()->create([
            'commission_rule_id' => $rule->id,
            'payer_user_id' => $payerId,
            'rule_name' => $rule->name,
            'payer_role' => $rule->payer_role,
            'commission_type' => $rule->commission_type,
            'rate_snapshot' => $rule->rate,
            'calculation_base' => $rule->calculation_base,
            'base_amount' => $baseAmount,
            'commission_amount' => $commissionAmount,
            'payment_status' => 'pending',
            'calculated_at' => $calculatedAt,
        ]);
    }

    private function netDealAmount(Transaction $transaction): float
    {
        if ($transaction->final_amount === null) {
            throw new LogicException('A net-deal commission requires a final deal amount.');
        }

        return round((float) $transaction->final_amount, 2);
    }
}
