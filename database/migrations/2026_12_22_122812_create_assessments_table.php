<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->string('type', 16);
            $table->text('instructions')->nullable();
            $table->string('status', 16)->default('draft');
            $table->timestamp('opens_at');
            $table->timestamp('closes_at');
            $table->timestamp('published_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('max_attempts');
            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_options')->default(false);
            $table->json('question_ids');
            $table->json('question_snapshot')->nullable();
            $table->timestamps();
            $table->index(['subject_id', 'status', 'opens_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessments');
    }
};
