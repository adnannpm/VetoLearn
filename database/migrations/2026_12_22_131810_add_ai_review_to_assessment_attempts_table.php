<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table): void {
            $table->string('ai_status', 16)->nullable();
            $table->string('ai_error')->nullable();
            $table->json('ai_suggestions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assessment_attempts', fn (Blueprint $table) => $table->dropColumn(['ai_status', 'ai_error', 'ai_suggestions']));
    }
};
