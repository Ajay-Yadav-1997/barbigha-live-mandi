<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('document_number', 50)->unique();
            $table->enum('document_type', [
                'deal_summary',
                'commission_receipt',
                'subscription_receipt',
                'payment_receipt',
            ]);
            $table->string('document_key', 100)->unique();
            $table->foreignId('transaction_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payment_transaction_id')->nullable()
                ->constrained('payment_transactions')->restrictOnDelete();
            $table->foreignId('user_subscription_id')->nullable()
                ->constrained('user_subscriptions')->restrictOnDelete();
            $table->foreignId('issued_to_user_id')->nullable()
                ->constrained('users')->restrictOnDelete();
            $table->json('snapshot');
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->index(['document_type', 'issued_at']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description', 180);
            $table->decimal('quantity', 12, 2)->nullable();
            $table->string('unit', 40)->nullable();
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->index('invoice_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
    }
};
