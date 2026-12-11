<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\DealLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function cancel(Request $request, Transaction $transaction, DealLifecycleService $lifecycle): JsonResponse
    {
        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:500'],
        ]);

        $lifecycle->cancelByParticipant($transaction, $request->user(), $data['cancellation_reason']);

        return response()->json([
            'message' => 'Deal cancelled.',
            'deal_code' => $transaction->deal_code,
            'status' => 'cancelled',
        ]);
    }
}
