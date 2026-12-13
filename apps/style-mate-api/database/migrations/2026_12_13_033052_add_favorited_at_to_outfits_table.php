<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('outfits', function (Blueprint $table): void {
            $table->timestamp('favorited_at')->nullable()->after('status')->comment('顾客收藏时间；未收藏时为空');
            $table->index(['customer_id', 'favorited_at', 'created_at'], 'outfits_customer_favorites_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('outfits', function (Blueprint $table): void {
            $table->dropIndex('outfits_customer_favorites_idx');
            $table->dropColumn('favorited_at');
        });
    }
};
