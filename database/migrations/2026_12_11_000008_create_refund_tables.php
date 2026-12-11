<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commission_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('opened_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->enum('status', ['pending_review', 'partially_refunded', 'refunded', 'closed'])
                ->default('pending_review');
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->text('closed_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_case_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('bank_reference', 100)->unique();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('refunded_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['refund_case_id', 'refunded_at']);
        });

        Schema::create('refund_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('refunds')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 50);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['refund_case_id', 'created_at']);
        });

        DB::table('commissions as c')
            ->join('transactions as t', 't.id', '=', 'c.transaction_id')
            ->where('c.payment_status', 'paid')
            ->where('t.status', 'cancelled')
            ->select([
                'c.id as commission_id',
                't.cancellation_reason',
                't.cancelled_by_user_id',
            ])
            ->orderBy('c.id')
            ->chunkById(100, function ($commissions): void {
                foreach ($commissions as $commission) {
                    $now = now();
                    $reason = $commission->cancellation_reason
                        ?: 'Deal cancelled; admin review required for the collected platform commission.';
                    $caseId = DB::table('refund_cases')->insertGetId([
                        'commission_id' => $commission->commission_id,
                        'opened_by_user_id' => $commission->cancelled_by_user_id,
                        'reason' => $reason,
                        'status' => 'pending_review',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    DB::table('refund_events')->insert([
                        'refund_case_id' => $caseId,
                        'actor_user_id' => $commission->cancelled_by_user_id,
                        'event_type' => 'case_opened',
                        'to_status' => 'pending_review',
                        'metadata' => json_encode(['reason' => $reason], JSON_THROW_ON_ERROR),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }, 'c.id', 'commission_id');
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_events');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('refund_cases');
    }
};
