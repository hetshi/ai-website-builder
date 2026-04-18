<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generated_websites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');

            // User Inputs
            $table->string('business_name');
            $table->string('business_type');
            $table->text('description');

            // AI Generated Output
            $table->string('website_title');
            $table->string('tagline');
            $table->text('about_section');
            $table->json('services_list'); // array of services

            // Metadata
            $table->string('status')->default('active'); // active, archived
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generated_websites');
    }
};
