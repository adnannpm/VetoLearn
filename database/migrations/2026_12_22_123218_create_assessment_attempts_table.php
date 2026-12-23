<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 20)->default('in_progress');
            $table->timestamp('deadline_at');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->json('items');
            $table->json('answers');
            $table->json('item_scores')->nullable();
            $table->unsignedInteger('score')->nullable();
            $table->timestamps();
            $table->unique(['assessment_id', 'student_id', 'number']);
            $table->index(['student_id', 'released_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_attempts');
    }
};
