<?php

namespace App\Http\Controllers;

use App\Models\BusinessPaymentSetting;
use App\Models\Commission;
use App\Models\ManualPaymentRequest;
use App\Models\UserSubscription;
use App\Services\ManualPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

class ManualPaymentController extends Controller
{
    public function showSubscription(Request $request, UserSubscription $subscription): View
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);

        $subscription->load([
            'paymentRequest.transactions.verifications.admin',
            'paymentRequest.transactions.invoices',
        ]);
        $paymentRequest = $subscription->paymentRequest;
        abort_unless($paymentRequest, 404);
        $qrUrl = $paymentRequest->qr_image_path_snapshot
            ? Storage::disk(config('filesystems.upload_disk'))->url($paymentRequest->qr_image_path_snapshot)
            : null;

        return view('market.payments.subscription', [
            'subscription' => $subscription,
            'paymentRequest' => $paymentRequest,
            'upiId' => $paymentRequest->upi_id_snapshot,
            'qrUrl' => $qrUrl,
            'pendingSubmission' => $paymentRequest->transactions
                ->firstWhere('status', 'pending_verification'),
        ]);
    }

    public function showCommission(Request $request, Commission $commission): View
    {
        abort_unless($commission->payer_user_id === $request->user()->id, 403);

        $commission->load([
            'transaction.listing',
            'refundCase.openedBy',
            'refundCase.closedBy',
            'refundCase.refunds.recordedBy',
            'refundCase.refunds.invoice',
            'refundCase.events.actor',
            'paymentRequest.transactions.verifications.admin',
            'paymentRequest.transactions.invoices',
        ]);
        $paymentRequest = $commission->paymentRequest;
        $settings = $paymentRequest ? null : BusinessPaymentSetting::query()->first();
        $upiId = $paymentRequest?->upi_id_snapshot ?? $settings?->upi_id;
        $qrPath = $paymentRequest?->qr_image_path_snapshot ?? $settings?->qr_image_path;
        $qrUrl = $qrPath
            ? Storage::disk(config('filesystems.upload_disk'))->url($qrPath)
            : null;

        return view('market.payments.commission', [
            'commission' => $commission,
            'paymentRequest' => $paymentRequest,
            'upiId' => $upiId,
            'qrUrl' => $qrUrl,
            'pendingSubmission' => $paymentRequest?->transactions
                ->firstWhere('status', 'pending_verification'),
        ]);
    }

    public function createCommissionRequest(
        Request $request,
        Commission $commission,
        ManualPaymentService $payments,
    ): RedirectResponse {
        $paymentRequest = $payments->createCommissionRequest($commission, $request->user());

        return redirect()->route('payments.commissions.show', $commission)
            ->with('status', 'Payment request '.$paymentRequest->reference.' is ready.');
    }

    public function submitTransaction(
        Request $request,
        ManualPaymentRequest $paymentRequest,
        ManualPaymentService $payments,
    ): RedirectResponse {
        $data = $this->validatedSubmission($request);

        $transaction = $payments->submitCommissionPayment(
            $paymentRequest,
            $request->user(),
            $data['utr_reference'],
            $data['proof'],
        );

        return redirect()->route('payments.commissions.show', $paymentRequest->commission_id)
            ->with('status', 'Payment submitted for verification. It will remain pending until an administrator confirms the actual bank credit.');
    }

    public function submitSubscriptionTransaction(
        Request $request,
        UserSubscription $subscription,
        ManualPaymentService $payments,
    ): RedirectResponse {
        abort_unless($subscription->user_id === $request->user()->id, 403);
        $paymentRequest = $subscription->paymentRequest()->firstOrFail();
        $data = $this->validatedSubmission($request);

        $payments->submitSubscriptionPayment(
            $paymentRequest,
            $request->user(),
            $data['utr_reference'],
            $data['proof'],
        );

        return redirect()->route('payments.subscriptions.show', $subscription)
            ->with('status', 'Payment submitted for verification. Your subscription will activate only after an administrator confirms the actual bank credit.');
    }

    private function validatedSubmission(Request $request): array
    {
        $utrReference = strtoupper((string) preg_replace('/\s+/', '', (string) $request->input('utr_reference')));
        $request->merge(['utr_reference' => $utrReference]);

        return $request->validate([
            'utr_reference' => [
                'required',
                'string',
                'min:6',
                'max:50',
                'regex:/\A[A-Z0-9]+\z/',
                Rule::unique('payment_transactions', 'utr_reference'),
            ],
            'proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
    }
}
