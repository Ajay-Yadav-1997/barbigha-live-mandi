<?php

namespace App\Http\Controllers;

use App\Models\Refund;
use App\Models\RefundCase;
use App\Services\RefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminRefundController extends Controller
{
    public function index(Request $request): View
    {
        $statuses = ['pending_review', 'partially_refunded', 'refunded', 'closed'];
        $request->validate([
            'status' => ['nullable', Rule::in($statuses)],
        ]);

        $query = RefundCase::query()
            ->with([
                'commission.transaction.listing',
                'commission.payer',
                'openedBy',
                'closedBy',
                'refunds.recordedBy',
                'refunds.invoice',
                'events.actor',
            ])
            ->latest();

        if (\in_array($request->query('status'), $statuses, true)) {
            $query->where('status', $request->query('status'));
        }

        return view('admin.refunds.index', [
            'refundCases' => $query->paginate(20)->withQueryString(),
            'statuses' => $statuses,
            'selectedStatus' => $request->query('status', ''),
            'openCases' => RefundCase::query()
                ->whereIn('status', ['pending_review', 'partially_refunded'])
                ->count(),
            'totalRefunded' => Refund::query()->sum('amount'),
        ]);
    }

    public function record(
        Request $request,
        RefundCase $refundCase,
        RefundService $refunds,
    ): RedirectResponse {
        $bankReference = strtoupper((string) preg_replace(
            '/\s+/',
            '',
            (string) $request->input('bank_reference'),
        ));
        $request->merge(['bank_reference' => $bankReference]);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'bank_reference' => [
                'required',
                'string',
                'min:6',
                'max:100',
                'regex:/\A[A-Z0-9-]+\z/',
                Rule::unique('refunds', 'bank_reference'),
            ],
            'confirm_bank_debit' => ['accepted'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $refunds->recordVerifiedRefund(
            $refundCase,
            $request->user(),
            (float) $data['amount'],
            $data['bank_reference'],
            $data['notes'] ?? null,
        );

        return redirect()->route('admin.refunds.index')
            ->with('status', 'Verified refund recorded and a receipt issued.');
    }

    public function close(
        Request $request,
        RefundCase $refundCase,
        RefundService $refunds,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $refunds->closeWithoutRefund($refundCase, $request->user(), $data['reason']);

        return redirect()->route('admin.refunds.index')
            ->with('status', 'Refund review closed. No additional money was recorded as refunded.');
    }
}
