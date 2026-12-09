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
        Schema::create('managers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('nickname')->nullable();
            $table->string('mobile')->unique();
            $table->timestamp('last_login_at')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('super_admin');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('nickname')->nullable();
            $table->string('mobile')->unique();
            $table->timestamp('last_login_at')->nullable();
            $table->string('mini_appid')->nullable();
            $table->string('mini_openid')->nullable();
            $table->string('serv_appid')->nullable();
            $table->string('serv_openid')->nullable();
            $table->string('unionid')->nullable();
            $table->enum('role', ['store_manager', 'employee']);
            $table->enum('status', ['active', 'disabled'])->default('active');
            $table->unique(['mini_appid', 'mini_openid']);
            $table->unique(['serv_appid', 'serv_openid']);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('nickname')->nullable();
            $table->string('mobile')->unique();
            $table->timestamp('last_login_at')->nullable();
            $table->string('mini_appid')->nullable();
            $table->string('mini_openid')->nullable();
            $table->string('serv_appid')->nullable();
            $table->string('serv_openid')->nullable();
            $table->string('unionid')->nullable();
            $table->enum('status', ['active', 'disabled'])->default('active');
            $table->unique(['mini_appid', 'mini_openid']);
            $table->unique(['serv_appid', 'serv_openid']);
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('managers');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
