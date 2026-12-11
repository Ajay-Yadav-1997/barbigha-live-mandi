<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_payment_settings', function (Blueprint $table) {
            $table->id();
            $table->string('upi_id', 255)->nullable()->unique();
            $table->string('qr_image_path')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('commission_id')->unique()->constrained('commissions')->restrictOnDelete();
            $table->enum('purpose', ['commission']);
            $table->decimal('amount', 12, 2);
            $table->string('upi_id_snapshot', 255);
            $table->string('qr_image_path_snapshot')->nullable();
            $table->enum('status', ['pending', 'verified', 'cancelled'])->default('pending');
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_request_id')->constrained('payment_requests')->restrictOnDelete();
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('utr_reference', 50)->unique();
            $table->string('proof_path');
            $table->enum('status', ['pending_verification', 'verified', 'rejected'])->default('pending_verification');
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->index(['payment_request_id', 'status']);
        });

        Schema::create('payment_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_transaction_id')->constrained('payment_transactions')->restrictOnDelete();
            $table->foreignId('admin_user_id')->constrained('users')->restrictOnDelete();
            $table->enum('decision', ['verified', 'rejected']);
            $table->text('notes')->nullable();
            $table->timestamp('reviewed_at');
            $table->timestamps();

            $table->index(['admin_user_id', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_verifications');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('payment_requests');
        Schema::dropIfExists('business_payment_settings');
    }
};
