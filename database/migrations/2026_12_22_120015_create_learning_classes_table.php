<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_classes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('grade_level', 40);
            $table->string('academic_year', 20);
            $table->string('semester', 20);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('join_code', 12)->nullable()->unique();
            $table->timestamps();
            $table->index(['teacher_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_classes');
    }
};
