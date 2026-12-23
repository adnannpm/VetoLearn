<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table): void {
            $table->text('feedback')->nullable();
            $table->timestamp('reviewed_at')->nullable();
        });
        Schema::create('assessment_grade_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_attempt_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 16);
            $table->json('before')->nullable();
            $table->json('after');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_grade_revisions');
        Schema::table('assessment_attempts', fn (Blueprint $table) => $table->dropColumn(['feedback', 'reviewed_at']));
    }
};
