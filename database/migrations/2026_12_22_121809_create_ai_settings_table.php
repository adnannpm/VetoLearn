<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('model', 100);
            $table->text('api_key')->nullable();
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('timeout_seconds')->default(20);
            $table->unsignedSmallInteger('max_output_tokens')->default(2048);
            $table->unsignedSmallInteger('daily_limit')->default(30);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_settings');
    }
};
