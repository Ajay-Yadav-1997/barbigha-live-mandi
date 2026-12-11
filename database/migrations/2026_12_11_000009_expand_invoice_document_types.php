<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('document_type', 40)->change();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('invoices')->where('document_type', 'refund_receipt')->exists()) {
            throw new \RuntimeException('Cannot remove refund receipt document type while refund receipts exist.');
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->enum('document_type', [
                'deal_summary',
                'commission_receipt',
                'subscription_receipt',
                'payment_receipt',
            ])->change();
        });
    }
};
