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
        Schema::create('ai_model_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_task_id')->constrained()->restrictOnDelete();
            $table->foreignId('ai_task_attempt_id')->constrained('ai_task_attempts')->restrictOnDelete();
            $table->string('invocation_id', 100);
            $table->string('operation', 50);
            $table->string('status', 20)->default('processing');
            $table->string('provider', 100)->nullable();
            $table->string('model', 150)->nullable();
            $table->longText('final_prompt')->nullable();
            $table->unsignedInteger('prompt_length')->nullable();
            $table->json('image_references')->nullable();
            $table->unsignedInteger('processed_image_count')->nullable();
            $table->unsignedBigInteger('processed_input_bytes')->nullable();
            $table->json('processed_dimensions')->nullable();
            $table->string('input_mode', 20)->nullable();
            $table->json('inference_parameters')->nullable();
            $table->boolean('proxy_used')->default(false);
            $table->timestamp('sent_at');
            $table->timestamp('completed_at')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('trace_id', 255)->nullable();
            $table->json('response_result')->nullable();
            $table->unsignedBigInteger('input_tokens')->nullable();
            $table->unsignedBigInteger('output_tokens')->nullable();
            $table->decimal('cost_amount', 14, 6)->nullable();
            $table->char('cost_currency', 3)->nullable();
            $table->unsignedInteger('first_byte_ms')->nullable();
            $table->unsignedInteger('total_ms')->nullable();
            $table->unsignedInteger('connect_ms')->nullable();
            $table->unsignedInteger('tls_ms')->nullable();
            $table->string('error_code', 100)->nullable();
            $table->timestamps();

            $table->index(['ai_task_id', 'sent_at'], 'ai_model_call_task_sent_idx');
            $table->index(['status', 'sent_at'], 'ai_model_call_status_sent_idx');
            $table->index(['provider', 'model', 'sent_at'], 'ai_model_call_provider_model_idx');
            $table->index(['operation', 'status', 'sent_at'], 'ai_model_call_operation_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_model_calls');
    }
};
