<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->enum('commission_type', ['percentage', 'fixed']);
            $table->decimal('rate', 12, 2);
            $table->enum('payer_role', ['farmer', 'buyer']);
            $table->enum('calculation_base', ['crop_amount', 'deal_net_amount'])->default('crop_amount');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(false);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'effective_from', 'effective_until']);
        });

        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('commission_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payer_user_id')->constrained('users')->restrictOnDelete();
            $table->string('rule_name', 120);
            $table->enum('payer_role', ['farmer', 'buyer']);
            $table->enum('commission_type', ['percentage', 'fixed']);
            $table->decimal('rate_snapshot', 12, 2);
            $table->enum('calculation_base', ['crop_amount', 'deal_net_amount']);
            $table->decimal('base_amount', 12, 2);
            $table->decimal('commission_amount', 12, 2);
            $table->enum('payment_status', ['pending', 'paid', 'waived', 'refunded'])->default('pending');
            $table->timestamp('calculated_at');
            $table->timestamps();

            $table->index(['payment_status', 'calculated_at']);
            $table->index(['payer_user_id', 'calculated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commissions');
        Schema::dropIfExists('commission_rules');
    }
};
