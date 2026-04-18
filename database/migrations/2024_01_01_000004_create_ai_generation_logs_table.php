<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Feature implemented: "Store prompt + response history" and "Limit AI generations per user (5/day)"
     * This table serves BOTH purposes:
     *   1. Full audit trail of every AI prompt sent and response received
     *   2. Counting daily generations per user for the rate-limit check
     */
    public function up(): void
    {
        Schema::create('ai_generation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('generated_website_id')->nullable()->constrained()->onDelete('set null');

            // Prompt History
            $table->text('prompt');           // the full prompt sent to Claude
            $table->text('raw_response');     // raw JSON string returned by Claude
            $table->string('model_used')->default('claude-sonnet-4-20250514');

            // Rate Limit Support
            $table->date('generation_date'); // indexed for fast daily-count queries

            // Status tracking
            $table->string('status')->default('success'); // success | failed
            $table->text('error_message')->nullable();

            $table->timestamps();

            // Index for fast daily count lookup
            $table->index(['user_id', 'generation_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_generation_logs');
    }
};
