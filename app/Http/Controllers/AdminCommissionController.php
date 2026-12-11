<?php

namespace App\Http\Controllers;

use App\Models\AdminActivityLog;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Refund;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminCommissionController extends Controller
{
    public function index(Request $request): View
    {
        $statuses = ['pending', 'paid', 'waived', 'refunded'];
        $request->validate([
            'status' => ['nullable', Rule::in($statuses)],
            'from' => ['nullable', 'date'],
            'until' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = Commission::query()->with(['transaction.listing', 'payer'])->latest('calculated_at');

        if (\in_array($request->query('status'), $statuses, true)) {
            $query->where('payment_status', $request->query('status'));
        }
        if ($request->filled('from')) {
            $query->whereDate('calculated_at', '>=', $request->query('from'));
        }
        if ($request->filled('until')) {
            $query->whereDate('calculated_at', '<=', $request->query('until'));
        }

        $matchingCommissionIds = (clone $query)->reorder()->select('commissions.id');
        $refunded = Refund::query()
            ->whereHas('refundCase', fn ($refundCases) => $refundCases->whereIn('commission_id', $matchingCommissionIds))
            ->sum('amount');
        $grossCollected = (clone $query)
            ->whereIn('payment_status', ['paid', 'refunded'])
            ->sum('commission_amount');
        $summary = [
            'generated' => (clone $query)->sum('commission_amount'),
            'collected' => max(0, (float) $grossCollected - (float) $refunded),
            'refunded' => $refunded,
            'pending' => (clone $query)->where('payment_status', 'pending')->sum('commission_amount'),
            'waived' => (clone $query)->where('payment_status', 'waived')->sum('commission_amount'),
        ];

        return view('admin.commissions.index', [
            'commissions' => $query->paginate(25)->withQueryString(),
            'rules' => CommissionRule::query()->with('creator')->orderByDesc('effective_from')->orderByDesc('id')->get(),
            'statuses' => $statuses,
            'selectedStatus' => $request->query('status', ''),
            'filters' => [
                'from' => $request->query('from', ''),
                'until' => $request->query('until', ''),
            ],
            'summary' => $summary,
        ]);
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $rateRules = $request->input('commission_type') === 'percentage'
            ? ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:100']
            : ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'commission_type' => ['required', Rule::in(['percentage', 'fixed'])],
            'rate' => $rateRules,
            'payer_role' => ['required', Rule::in(['farmer', 'buyer'])],
            'calculation_base' => ['required', Rule::in(['crop_amount', 'deal_net_amount'])],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($data, $request): void {
            $rule = CommissionRule::query()->create([
                ...$data,
                'is_active' => $data['is_active'] ?? true,
                'created_by_user_id' => $request->user()->id,
            ]);

            AdminActivityLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'commission.rule.created',
                'subject_type' => 'CommissionRule',
                'subject_id' => $rule->id,
                'details' => $rule->name.' — '.$rule->commission_type.' '.$rule->rate
                    .' for '.$rule->payer_role.' on '.$rule->calculation_base,
            ]);
        });

        return redirect()->route('admin.commissions.index')->with('status', 'Commission rule created.');
    }

    public function updateRuleStatus(Request $request, CommissionRule $commissionRule): RedirectResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($commissionRule, $data, $request): void {
            $rule = CommissionRule::query()->lockForUpdate()->findOrFail($commissionRule->id);
            $rule->update(['is_active' => (bool) $data['is_active']]);

            AdminActivityLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => $rule->is_active ? 'commission.rule.activated' : 'commission.rule.deactivated',
                'subject_type' => 'CommissionRule',
                'subject_id' => $rule->id,
                'details' => $rule->name,
            ]);
        });

        return redirect()->route('admin.commissions.index')->with('status', 'Commission rule status updated.');
    }
}
