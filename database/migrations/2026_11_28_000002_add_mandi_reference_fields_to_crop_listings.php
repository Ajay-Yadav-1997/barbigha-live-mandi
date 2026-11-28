<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crop_listings', function (Blueprint $table) {
            if (!Schema::hasColumn('crop_listings', 'reference_price_per_quintal')) {
                $table->decimal('reference_price_per_quintal', 10, 2)->nullable();
            }
            if (!Schema::hasColumn('crop_listings', 'floor_price_per_quintal')) {
                $table->decimal('floor_price_per_quintal', 10, 2)->nullable();
            }
            if (!Schema::hasColumn('crop_listings', 'mandi_market')) {
                $table->string('mandi_market')->nullable();
            }
            if (!Schema::hasColumn('crop_listings', 'quality_grade')) {
                $table->string('quality_grade', 20)->default('A');
            }
        });
    }

    public function down(): void
    {
        Schema::table('crop_listings', function (Blueprint $table) {
            $columns = [
                'reference_price_per_quintal',
                'floor_price_per_quintal',
                'mandi_market',
                'quality_grade',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('crop_listings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
