<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_material_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('reference_material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->foreignId('material_id')->nullable()->constrained()->nullOnDelete();
            $table->string('topic', 150);
            $table->text('objectives')->nullable();
            $table->text('instructions')->nullable();
            $table->string('language', 12);
            $table->string('format', 20);
            $table->string('status', 16)->default('pending');
            $table->string('error')->nullable();
            $table->json('references')->nullable();
            $table->timestamps();
            $table->index(['teacher_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_material_drafts');
    }
};
