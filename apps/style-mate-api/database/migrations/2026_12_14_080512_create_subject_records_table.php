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
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('image_ref', 2048);
            $table->enum('status', ['pending', 'processing', 'succeeded', 'failed'])->default('pending');
            $table->string('pose', 240)->nullable();
            $table->string('framing', 240)->nullable();
            $table->string('background', 240)->nullable();
            $table->json('current_clothing')->nullable();
            $table->foreignId('subject_analysis_task_id')->nullable()->constrained('ai_tasks')->restrictOnDelete();
            $table->timestamps();

            $table->index(['customer_id', 'status', 'created_at'], 'subjects_customer_status_created_idx');
            $table->index(['store_id', 'status', 'created_at'], 'subjects_store_status_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};
