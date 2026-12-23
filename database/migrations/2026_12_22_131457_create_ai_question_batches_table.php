<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_question_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_id')->nullable()->constrained()->nullOnDelete();
            $table->string('topic', 150);
            $table->text('objectives')->nullable();
            $table->text('instructions')->nullable();
            $table->string('language', 12);
            $table->string('type', 20);
            $table->string('difficulty', 12);
            $table->string('bloom', 2);
            $table->unsignedSmallInteger('quantity');
            $table->string('status', 16)->default('pending');
            $table->json('questions')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();
            $table->index(['teacher_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_question_batches');
    }
};
