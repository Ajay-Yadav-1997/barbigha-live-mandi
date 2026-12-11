<?php

namespace App\Http\Controllers;

use App\Models\AdminActivityLog;
use App\Models\BusinessPaymentSetting;
use App\Models\ManualPaymentTransaction;
use App\Services\ManualPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AdminPaymentController extends Controller
{
    public function index(Request $request): View
    {
        $statuses = ['pending_verification', 'verified', 'rejected'];
        $request->validate([
            'status' => ['nullable', Rule::in($statuses)],
        ]);

        $query = ManualPaymentTransaction::query()
            ->with([
                'paymentRequest.payer',
                'paymentRequest.commission.transaction.listing',
                'paymentRequest.subscription',
                'submitter',
            ])
            ->latest('submitted_at');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return view('admin.payments.index', [
            'payments' => $query->paginate(25)->withQueryString(),
            'statuses' => $statuses,
            'selectedStatus' => $request->query('status', ''),
            'pendingCount' => ManualPaymentTransaction::query()
                ->where('payment_transactions.status', 'pending_verification')
                ->count(),
            'pendingAmount' => ManualPaymentTransaction::query()
                ->where('payment_transactions.status', 'pending_verification')
                ->join('payment_requests', 'payment_requests.id', '=', 'payment_transactions.payment_request_id')
                ->sum('payment_requests.amount'),
        ]);
    }

    public function show(ManualPaymentTransaction $paymentTransaction): View
    {
        $paymentTransaction->load([
            'paymentRequest.payer',
            'paymentRequest.commission.transaction.listing',
            'paymentRequest.subscription',
            'submitter',
            'verifications.admin',
        ]);

        return view('admin.payments.show', compact('paymentTransaction'));
    }

    public function proof(ManualPaymentTransaction $paymentTransaction): Response
    {
        abort_unless(Storage::disk(config('filesystems.private_upload_disk'))->exists($paymentTransaction->proof_path), 404);

        return Storage::disk(config('filesystems.private_upload_disk'))
            ->download($paymentTransaction->proof_path, 'payment-proof-'.$paymentTransaction->id);
    }

    public function verify(
        Request $request,
        ManualPaymentTransaction $paymentTransaction,
        ManualPaymentService $payments,
    ): RedirectResponse {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['verified', 'rejected'])],
            'confirm_bank_credit' => ['accepted_if:decision,verified'],
            'notes' => ['required_if:decision,rejected', 'nullable', 'string', 'max:500'],
        ]);

        $payments->verify(
            $paymentTransaction,
            $request->user(),
            $data['decision'],
            $data['notes'] ?? null,
        );
        $purpose = $paymentTransaction->paymentRequest()->value('purpose');

        return redirect()->route('admin.payments.show', $paymentTransaction)
            ->with('status', match ([$data['decision'], $purpose]) {
                ['verified', 'commission'] => 'Bank credit verified and commission marked paid.',
                ['verified', 'subscription'] => 'Bank credit verified and the subscription activated or queued.',
                default => 'Payment rejected. The payer may submit a new payment for the same request.',
            });
    }

    public function settings(): View
    {
        $settings = BusinessPaymentSetting::query()->first();

        return view('admin.payments.settings', [
            'settings' => $settings,
            'qrUrl' => $settings?->qr_image_path
                ? Storage::disk(config('filesystems.upload_disk'))->url($settings->qr_image_path)
                : null,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'upi_id' => [
                'nullable',
                'string',
                'max:255',
                'regex:/\A[A-Za-z0-9._-]{2,256}@[A-Za-z0-9.-]{2,64}\z/',
            ],
            'qr_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_qr' => ['sometimes', 'boolean'],
        ]);

        $disk = config('filesystems.upload_disk');
        $newQrPath = isset($data['qr_image'])
            ? $data['qr_image']->store('business/payment-qr', $disk)
            : null;
        abort_if(isset($data['qr_image']) && $newQrPath === false, 500, 'Business QR image could not be stored.');

        $saved = false;

        try {
            DB::transaction(function () use ($data, $newQrPath, $request): void {
                $settings = BusinessPaymentSetting::query()->firstOrNew(['id' => 1]);
                $settings->upi_id = $data['upi_id'] ?? null;
                if ($newQrPath !== null) {
                    $settings->qr_image_path = $newQrPath;
                } elseif (($data['remove_qr'] ?? false) && $settings->qr_image_path) {
                    $settings->qr_image_path = null;
                }
                $settings->updated_by_user_id = $request->user()->id;
                $settings->save();

                AdminActivityLog::query()->create([
                    'actor_id' => $request->user()->id,
                    'action' => 'payment.settings.updated',
                    'subject_type' => 'BusinessPaymentSetting',
                    'subject_id' => $settings->id,
                    'details' => 'Business UPI payment settings updated.',
                ]);
            });

            $saved = true;
        } finally {
            if (! $saved && $newQrPath) {
                Storage::disk($disk)->delete($newQrPath);
            }
        }

        return redirect()->route('admin.payments.settings')
            ->with('status', 'Business payment settings saved. Existing payment requests keep their saved UPI destination and QR.');
    }
}
