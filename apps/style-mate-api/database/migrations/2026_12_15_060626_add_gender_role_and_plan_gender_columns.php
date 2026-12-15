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
        Schema::table('garments', function (Blueprint $table): void {
            $table->string('gender', 20)->nullable()->after('pattern');
            $table->string('top_role', 20)->nullable()->after('gender');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->string('gender', 20)->nullable()->after('nickname');
        });

        Schema::table('outfits', function (Blueprint $table): void {
            $table->string('plan_gender', 20)->nullable()->after('conditions');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('outfits', function (Blueprint $table): void {
            $table->dropColumn('plan_gender');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('gender');
        });

        Schema::table('garments', function (Blueprint $table): void {
            $table->dropColumn(['gender', 'top_role']);
        });
    }
};
