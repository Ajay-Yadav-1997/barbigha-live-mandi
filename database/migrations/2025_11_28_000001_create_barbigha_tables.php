<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extend users table
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'phone')) {
                $table->string('phone')->nullable()->unique()->after('email');
            }
            if (!Schema::hasColumn('users', 'role')) {
                $table->enum('role', ['farmer', 'buyer', 'agent', 'admin'])->default('farmer')->after('password');
            }
            if (!Schema::hasColumn('users', 'village')) {
                $table->string('village')->nullable();
            }
            if (!Schema::hasColumn('users', 'district')) {
                $table->string('district')->default('Sheikhpura');
            }
            if (!Schema::hasColumn('users', 'business_name')) {
                $table->string('business_name')->nullable();
            }
            if (!Schema::hasColumn('users', 'is_verified')) {
                $table->boolean('is_verified')->default(false);
            }
            if (!Schema::hasColumn('users', 'language')) {
                $table->string('language', 5)->default('hi');
            }
        });

        Schema::create('crop_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('farmer_id')->constrained('users')->cascadeOnDelete();
            $table->string('crop_name');
            $table->string('crop_type')->nullable();
            $table->decimal('quantity_quintal', 10, 2);
            $table->string('village');
            $table->string('district')->default('Sheikhpura');
            $table->string('photo_path')->nullable();
            $table->decimal('expected_price', 10, 2)->nullable();
            $table->decimal('reference_price_per_quintal', 10, 2)->nullable();
            $table->decimal('floor_price_per_quintal', 10, 2)->nullable();
            $table->string('mandi_market')->nullable();
            $table->string('quality_grade', 20)->default('A');
            $table->enum('status', [
                'draft', 'listed', 'offers_received', 'accepted',
                'picked_up', 'completed', 'cancelled'
            ])->default('listed');
            $table->text('notes')->nullable();
            $table->boolean('created_by_agent')->default(false);
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'crop_name']);
            $table->index('farmer_id');
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crop_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('price_per_quintal', 10, 2);
            $table->decimal('transport_cost', 10, 2)->default(0);
            $table->decimal('loading_cost', 10, 2)->default(0);
            $table->decimal('other_cost', 10, 2)->default(0);
            $table->decimal('net_amount', 12, 2);
            $table->text('message')->nullable();
            $table->enum('status', ['pending', 'accepted', 'rejected', 'expired', 'withdrawn'])->default('pending');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['crop_listing_id', 'buyer_id']);
            $table->index('status');
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crop_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('farmer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('agreed_price_per_quintal', 10, 2);
            $table->decimal('agreed_quantity', 10, 2);
            $table->decimal('actual_quantity', 10, 2)->nullable();
            $table->decimal('transport_cost', 10, 2)->default(0);
            $table->decimal('loading_cost', 10, 2)->default(0);
            $table->decimal('other_deductions', 10, 2)->default(0);
            $table->decimal('final_amount', 12, 2)->nullable();
            $table->enum('status', [
                'accepted', 'pickup_scheduled', 'weighed',
                'payment_pending', 'payment_completed', 'disputed', 'completed', 'cancelled'
            ])->default('accepted');
            $table->string('weight_receipt_path')->nullable();
            $table->text('quality_notes')->nullable();
            $table->timestamp('pickup_at')->nullable();
            $table->timestamp('payment_at')->nullable();
            $table->timestamps();
        });

        // Cache table for live rates (optional – Laravel cache works too)
        Schema::create('mandi_rates_cache', function (Blueprint $table) {
            $table->id();
            $table->string('state')->default('Bihar');
            $table->string('district')->nullable();
            $table->string('market')->nullable();
            $table->string('commodity');
            $table->string('variety')->nullable();
            $table->decimal('min_price', 10, 2)->nullable();
            $table->decimal('max_price', 10, 2)->nullable();
            $table->decimal('modal_price', 10, 2)->nullable();
            $table->date('price_date')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->index(['state', 'commodity', 'price_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mandi_rates_cache');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('offers');
        Schema::dropIfExists('crop_listings');

        Schema::table('users', function (Blueprint $table) {
            $cols = ['phone', 'role', 'village', 'district', 'business_name', 'is_verified', 'language'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};