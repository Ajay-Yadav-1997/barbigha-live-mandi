<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subscription_plans')) {
            Schema::create('subscription_plans', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('target_role', 20);
                $table->decimal('price', 12, 2)->default(0);
                $table->unsignedSmallInteger('duration_days')->nullable();
                $table->json('features')->nullable();
                $table->unsignedInteger('listing_limit')->nullable();
                $table->unsignedInteger('offer_limit')->nullable();
                $table->boolean('is_free')->default(false);
                $table->boolean('is_active')->default(false);
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['target_role', 'name']);
                $table->index(['target_role', 'is_active']);
            });
        }

        if (! Schema::hasTable('user_subscriptions')) {
            Schema::create('user_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
                $table->foreignId('renewed_from_subscription_id')->nullable()
                    ->constrained('user_subscriptions')->nullOnDelete();
                $table->string('plan_name_snapshot', 120);
                $table->decimal('price_paid', 12, 2);
                $table->unsignedSmallInteger('duration_days');
                $table->json('features_snapshot')->nullable();
                $table->unsignedInteger('listing_limit_snapshot')->nullable();
                $table->unsignedInteger('offer_limit_snapshot')->nullable();
                $table->enum('status', ['pending_payment', 'active', 'expired', 'cancelled'])
                    ->default('pending_payment');
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('activated_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'status', 'starts_at', 'expires_at']);
            });
        }

        Schema::table('payment_requests', function (Blueprint $table) {
            $table->dropForeign(['commission_id']);
            $table->dropUnique('payment_requests_commission_id_unique');
            $table->unsignedBigInteger('commission_id')->nullable()->change();
            $table->string('purpose', 30)->default('commission')->change();
            $table->foreignId('subscription_id')->nullable()->unique()
                ->constrained('user_subscriptions')->restrictOnDelete();
            $table->unique('commission_id');
            $table->foreign('commission_id')->references('id')->on('commissions')->restrictOnDelete();
        });

        $now = now();
        $plans = [];
        foreach ([
            ['Farmer Free', 'farmer', true, true, null, ['Basic marketplace access']],
            ['Farmer Premium', 'farmer', false, false, 30, []],
            ['Buyer Free', 'buyer', true, true, null, ['Basic marketplace access']],
            ['Buyer Premium', 'buyer', false, false, 30, []],
        ] as [$name, $role, $isFree, $isActive, $durationDays, $features]) {
            $plans[] = [
                'name' => $name,
                'target_role' => $role,
                'price' => 0,
                'duration_days' => $durationDays,
                'features' => json_encode($features, JSON_THROW_ON_ERROR),
                'listing_limit' => null,
                'offer_limit' => null,
                'is_free' => $isFree,
                'is_active' => $isActive,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('subscription_plans')->insertOrIgnore($plans);
    }

    public function down(): void
    {
        if (DB::table('user_subscriptions')->exists()) {
            throw new RuntimeException('Cannot roll back subscription tables while subscription history exists.');
        }

        Schema::table('payment_requests', function (Blueprint $table) {
            $table->dropForeign(['subscription_id']);
            $table->dropUnique('payment_requests_subscription_id_unique');
            $table->dropColumn('subscription_id');
            $table->dropUnique('payment_requests_commission_id_unique');
            $table->dropForeign(['commission_id']);
            $table->enum('purpose', ['commission'])->default('commission')->change();
            $table->unsignedBigInteger('commission_id')->nullable(false)->change();
            $table->unique('commission_id');
            $table->foreign('commission_id')->references('id')->on('commissions')->restrictOnDelete();
        });

        Schema::dropIfExists('user_subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};
