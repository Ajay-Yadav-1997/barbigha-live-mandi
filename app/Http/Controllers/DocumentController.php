<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

class DocumentController extends Controller
{
    public function show(Invoice $invoice): Response
    {
        return $this->render($invoice, false);
    }

    public function download(Invoice $invoice): Response
    {
        return $this->render($invoice, true);
    }

    private function render(Invoice $invoice, bool $download): Response
    {
        $user = request()->user();
        $invoice->load(['items', 'transaction', 'paymentTransaction.paymentRequest', 'subscription']);

        $canView = $user->role === 'admin'
            || ($invoice->issued_to_user_id !== null
                ? $invoice->issued_to_user_id === $user->id
                : ($invoice->transaction
                    && \in_array($user->id, [$invoice->transaction->farmer_id, $invoice->transaction->buyer_id], true)));
        abort_unless($canView, 403);

        $pdf = Pdf::loadView('documents.invoice', ['invoice' => $invoice])
            ->setPaper('a4')
            ->setOptions([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
            ]);

        $filename = $invoice->document_number.'.pdf';

        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }
}
