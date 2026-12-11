<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('deal_code', 32)->nullable()->unique();
        });

        Schema::create('deal_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 80);
            $table->string('status_type', 30);
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['transaction_id', 'created_at']);
        });

        DB::table('transactions')
            ->select(['id', 'farmer_id', 'status', 'created_at'])
            ->orderBy('id')
            ->chunkById(100, function ($transactions): void {
                foreach ($transactions as $transaction) {
                    $createdAt = $transaction->created_at ?? now();

                    DB::table('transactions')
                        ->where('id', $transaction->id)
                        ->update(['deal_code' => 'BLM-'.Str::upper((string) Str::ulid())]);

                    DB::table('deal_events')->insert([
                        [
                            'transaction_id' => $transaction->id,
                            'actor_user_id' => $transaction->farmer_id,
                            'event_type' => 'deal_created',
                            'status_type' => 'deal',
                            'from_status' => null,
                            'to_status' => $transaction->status,
                            'metadata' => null,
                            'created_at' => $createdAt,
                            'updated_at' => $createdAt,
                        ],
                        [
                            'transaction_id' => $transaction->id,
                            'actor_user_id' => $transaction->farmer_id,
                            'event_type' => 'deal_confirmed',
                            'status_type' => 'deal',
                            'from_status' => 'created',
                            'to_status' => 'confirmed',
                            'metadata' => null,
                            'created_at' => $createdAt,
                            'updated_at' => $createdAt,
                        ],
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_events');

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['deal_code']);
            $table->dropColumn('deal_code');
        });
    }
};
