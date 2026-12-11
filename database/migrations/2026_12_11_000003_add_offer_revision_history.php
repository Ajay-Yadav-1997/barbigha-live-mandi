<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->foreignId('pending_recipient_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('offer_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision_number');
            $table->foreignId('proposer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('price_per_quintal', 10, 2);
            $table->decimal('transport_cost', 10, 2)->default(0);
            $table->decimal('loading_cost', 10, 2)->default(0);
            $table->decimal('other_cost', 10, 2)->default(0);
            $table->decimal('net_amount', 12, 2);
            $table->text('message')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['offer_id', 'revision_number']);
            $table->index(['offer_id', 'status']);
        });

        DB::table('offers')
            ->select([
                'id',
                'crop_listing_id',
                'buyer_id',
                'price_per_quintal',
                'transport_cost',
                'loading_cost',
                'other_cost',
                'net_amount',
                'message',
                'status',
                'updated_at',
            ])
            ->orderBy('id')
            ->chunkById(100, function ($offers): void {
                foreach ($offers as $offer) {
                    $farmerId = DB::table('crop_listings')
                        ->where('id', $offer->crop_listing_id)
                        ->value('farmer_id');
                    $isPending = $offer->status === 'pending';

                    DB::table('offers')
                        ->where('id', $offer->id)
                        ->update(['pending_recipient_id' => $isPending ? $farmerId : null]);

                    DB::table('offer_revisions')->insert([
                        'offer_id' => $offer->id,
                        'revision_number' => 1,
                        'proposer_id' => $offer->buyer_id,
                        'recipient_id' => $farmerId,
                        'price_per_quintal' => $offer->price_per_quintal,
                        'transport_cost' => $offer->transport_cost,
                        'loading_cost' => $offer->loading_cost,
                        'other_cost' => $offer->other_cost,
                        'net_amount' => $offer->net_amount,
                        'message' => $offer->message,
                        'status' => $offer->status,
                        'responded_at' => $isPending ? null : $offer->updated_at,
                        'created_at' => $offer->updated_at,
                        'updated_at' => $offer->updated_at,
                    ]);
                }
            });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('offer_revision_id')->nullable()->after('offer_id')
                ->constrained('offer_revisions')->nullOnDelete();
            $table->foreignId('accepted_by_user_id')->nullable()->after('offer_revision_id')
                ->constrained('users')->nullOnDelete();
        });

        DB::table('transactions')
            ->select(['id', 'offer_id', 'farmer_id'])
            ->orderBy('id')
            ->chunkById(100, function ($transactions): void {
                foreach ($transactions as $transaction) {
                    $acceptedRevisionId = DB::table('offer_revisions')
                        ->where('offer_id', $transaction->offer_id)
                        ->where('status', 'accepted')
                        ->orderByDesc('revision_number')
                        ->value('id');

                    DB::table('transactions')
                        ->where('id', $transaction->id)
                        ->update([
                            'offer_revision_id' => $acceptedRevisionId,
                            'accepted_by_user_id' => $transaction->farmer_id,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['offer_revision_id']);
            $table->dropForeign(['accepted_by_user_id']);
            $table->dropColumn(['offer_revision_id', 'accepted_by_user_id']);
        });

        Schema::dropIfExists('offer_revisions');

        Schema::table('offers', function (Blueprint $table) {
            $table->dropForeign(['pending_recipient_id']);
            $table->dropColumn('pending_recipient_id');
        });
    }
};
