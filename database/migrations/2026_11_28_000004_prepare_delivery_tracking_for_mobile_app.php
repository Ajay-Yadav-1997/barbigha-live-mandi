<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['farmer', 'buyer', 'agent', 'admin', 'delivery_partner'])
                ->default('farmer')
                ->change();
            $table->string('vehicle_type')->nullable();
            $table->string('vehicle_registration')->nullable();
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('delivery_partner_id')
                ->nullable()
                ->after('buyer_id')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('delivery_tracking_consent_at')->nullable();
            $table->timestamp('delivery_tracking_started_at')->nullable();
            $table->timestamp('delivery_tracking_stopped_at')->nullable();
        });

        Schema::create('delivery_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delivery_partner_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_m', 8, 2)->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->index(['transaction_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_locations');

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['delivery_partner_id']);
            $table->dropColumn([
                'delivery_partner_id',
                'delivery_tracking_consent_at',
                'delivery_tracking_started_at',
                'delivery_tracking_stopped_at',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['vehicle_type', 'vehicle_registration']);
            $table->enum('role', ['farmer', 'buyer', 'agent', 'admin'])->default('farmer')->change();
        });
    }
};
