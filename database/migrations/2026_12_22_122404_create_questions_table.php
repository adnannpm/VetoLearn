<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->string('topic', 150)->nullable();
            $table->text('prompt');
            $table->string('type', 20);
            $table->string('difficulty', 12);
            $table->unsignedSmallInteger('weight');
            $table->json('options')->nullable();
            $table->string('answer_key', 255)->nullable();
            $table->text('rubric')->nullable();
            $table->text('explanation')->nullable();
            $table->timestamps();
            $table->index(['subject_id', 'type', 'difficulty']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
