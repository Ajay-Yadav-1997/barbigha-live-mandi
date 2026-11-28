<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('delivery_status')->default('not_requested');
            $table->string('delivery_partner_name')->nullable();
            $table->string('delivery_partner_phone', 20)->nullable();
            $table->string('delivery_vehicle')->nullable();
            $table->string('delivery_destination')->nullable();
            $table->decimal('delivery_distance_km', 10, 2)->nullable();
            $table->decimal('delivery_rate_per_km', 10, 2)->nullable();
            $table->decimal('delivery_handling_fee', 12, 2)->default(0);
            $table->decimal('delivery_toll_fee', 12, 2)->default(0);
            $table->decimal('delivery_fee', 12, 2)->nullable();
            $table->string('delivery_proof_path')->nullable();
            $table->string('delivery_payment_method', 10)->nullable();
            $table->string('delivery_payment_reference')->nullable();
            $table->timestamp('delivery_quoted_at')->nullable();
            $table->timestamp('delivery_picked_up_at')->nullable();
            $table->timestamp('delivery_delivered_at')->nullable();
            $table->timestamp('delivery_paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn([
                'delivery_status',
                'delivery_partner_name',
                'delivery_partner_phone',
                'delivery_vehicle',
                'delivery_destination',
                'delivery_distance_km',
                'delivery_rate_per_km',
                'delivery_handling_fee',
                'delivery_toll_fee',
                'delivery_fee',
                'delivery_proof_path',
                'delivery_payment_method',
                'delivery_payment_reference',
                'delivery_quoted_at',
                'delivery_picked_up_at',
                'delivery_delivered_at',
                'delivery_paid_at',
            ]);
        });
    }
};
