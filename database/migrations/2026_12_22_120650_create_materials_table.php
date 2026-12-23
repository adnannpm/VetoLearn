<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('topic', 150)->nullable();
            $table->text('learning_objectives')->nullable();
            $table->longText('body')->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->string('attachment_path')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->string('status', 16)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['subject_id', 'status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materials');
    }
};
