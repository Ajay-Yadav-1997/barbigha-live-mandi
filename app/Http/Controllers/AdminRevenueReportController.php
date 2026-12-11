<?php

namespace App\Http\Controllers;

use App\Models\Commission;
use App\Models\ManualPaymentTransaction;
use App\Models\PaymentVerification;
use App\Models\Refund;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminRevenueReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'period' => ['nullable', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
        ]);

        $startDate = $filters['start_date'] ?? (
            isset($filters['end_date'])
                ? CarbonImmutable::parse($filters['end_date'])->startOfMonth()->toDateString()
                : now()->startOfMonth()->toDateString()
        );
        $endDate = $filters['end_date'] ?? (
            isset($filters['start_date'])
                ? CarbonImmutable::parse($filters['start_date'])->endOfMonth()->toDateString()
                : now()->endOfMonth()->toDateString()
        );
        $start = CarbonImmutable::parse($startDate)->startOfDay();
        $end = CarbonImmutable::parse($endDate)->endOfDay();
        $period = $filters['period'] ?? 'daily';

        $series = $this->makeSeries($start, $end, $period);
        $this->addCommissionTotals($series, $start, $end, $period);
        $this->addPaymentTotals($series, $start, $end, $period);
        $this->addRefundTotals($series, $start, $end, $period);
        $this->addPendingVerificationTotals($series, $start, $end, $period);

        foreach ($series as &$row) {
            $row['net_commission_collected'] = round($row['commission_collected'] - $row['refunds'], 2);
            $row['total_platform_net'] = round($row['net_commission_collected'] + $row['subscription_revenue'], 2);
        }
        unset($row);

        $totals = [];
        foreach (array_keys(reset($series)) as $field) {
            if ($field !== 'label' && $field !== 'key') {
                $totals[$field] = round(array_sum(array_column($series, $field)), 2);
            }
        }

        return view('admin.reports.index', [
            'series' => array_values($series),
            'totals' => $totals,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'period' => $period,
        ]);
    }

    private function makeSeries(CarbonImmutable $start, CarbonImmutable $end, string $period): array
    {
        $cursor = $this->periodStart($start, $period);
        $lastPeriod = $this->periodStart($end, $period);
        $series = [];

        while ($cursor <= $lastPeriod) {
            $key = $this->periodKey($cursor, $period);
            $series[$key] = [
                'key' => $key,
                'label' => $this->periodLabel($cursor, $period),
                'commission_generated' => 0.0,
                'commission_pending' => 0.0,
                'commission_collected' => 0.0,
                'refunds' => 0.0,
                'net_commission_collected' => 0.0,
                'subscription_revenue' => 0.0,
                'total_platform_net' => 0.0,
                'pending_verification' => 0.0,
            ];
            $cursor = match ($period) {
                'daily' => $cursor->addDay(),
                'weekly' => $cursor->addWeek(),
                'monthly' => $cursor->addMonth(),
                'yearly' => $cursor->addYear(),
            };
        }

        return $series;
    }

    private function addCommissionTotals(array &$series, CarbonImmutable $start, CarbonImmutable $end, string $period): void
    {
        $commissions = Commission::query()
            ->whereBetween('calculated_at', [$start, $end])
            ->get(['calculated_at', 'commission_amount', 'payment_status']);

        foreach ($commissions as $commission) {
            $key = $this->periodKey(CarbonImmutable::parse($commission->calculated_at), $period);
            $series[$key]['commission_generated'] += (float) $commission->commission_amount;
            if ($commission->payment_status === 'pending') {
                $series[$key]['commission_pending'] += (float) $commission->commission_amount;
            }
        }
    }

    private function addPaymentTotals(array &$series, CarbonImmutable $start, CarbonImmutable $end, string $period): void
    {
        $payments = PaymentVerification::query()
            ->join('payment_transactions', 'payment_transactions.id', '=', 'payment_verifications.payment_transaction_id')
            ->join('payment_requests', 'payment_requests.id', '=', 'payment_transactions.payment_request_id')
            ->where('payment_verifications.decision', 'verified')
            ->where('payment_transactions.status', 'verified')
            ->whereBetween('payment_verifications.reviewed_at', [$start, $end])
            ->get([
                'payment_verifications.reviewed_at',
                'payment_requests.purpose',
                'payment_requests.amount',
            ]);

        foreach ($payments as $payment) {
            $key = $this->periodKey(CarbonImmutable::parse($payment->reviewed_at), $period);
            if ($payment->purpose === 'commission') {
                $series[$key]['commission_collected'] += (float) $payment->amount;
            } elseif ($payment->purpose === 'subscription') {
                $series[$key]['subscription_revenue'] += (float) $payment->amount;
            }
        }
    }

    private function addRefundTotals(array &$series, CarbonImmutable $start, CarbonImmutable $end, string $period): void
    {
        $refunds = Refund::query()
            ->whereBetween('refunded_at', [$start, $end])
            ->get(['refunded_at', 'amount']);

        foreach ($refunds as $refund) {
            $key = $this->periodKey(CarbonImmutable::parse($refund->refunded_at), $period);
            $series[$key]['refunds'] += (float) $refund->amount;
        }
    }

    private function addPendingVerificationTotals(array &$series, CarbonImmutable $start, CarbonImmutable $end, string $period): void
    {
        $payments = ManualPaymentTransaction::query()
            ->join('payment_requests', 'payment_requests.id', '=', 'payment_transactions.payment_request_id')
            ->where('payment_transactions.status', 'pending_verification')
            ->whereBetween('payment_transactions.submitted_at', [$start, $end])
            ->get([
                'payment_transactions.submitted_at',
                'payment_requests.amount',
            ]);

        foreach ($payments as $payment) {
            $key = $this->periodKey(CarbonImmutable::parse($payment->submitted_at), $period);
            $series[$key]['pending_verification'] += (float) $payment->amount;
        }
    }

    private function periodStart(CarbonImmutable $date, string $period): CarbonImmutable
    {
        return match ($period) {
            'daily' => $date->startOfDay(),
            'weekly' => $date->startOfWeek(),
            'monthly' => $date->startOfMonth(),
            'yearly' => $date->startOfYear(),
        };
    }

    private function periodKey(CarbonImmutable $date, string $period): string
    {
        return match ($period) {
            'daily' => $date->format('Y-m-d'),
            'weekly' => $date->format('o-W'),
            'monthly' => $date->format('Y-m'),
            'yearly' => $date->format('Y'),
        };
    }

    private function periodLabel(CarbonImmutable $date, string $period): string
    {
        return match ($period) {
            'daily' => $date->format('d M Y'),
            'weekly' => $date->format('d M').' - '.$date->endOfWeek()->format('d M Y'),
            'monthly' => $date->format('F Y'),
            'yearly' => $date->format('Y'),
        };
    }
}
