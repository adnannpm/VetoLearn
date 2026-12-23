<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 32);
            $table->unsignedBigInteger('target_id');
            $table->string('title', 150);
            $table->timestamp('event_at');
            $table->timestamp('read_at')->nullable();
            $table->unique(['student_id', 'kind', 'target_id']);
            $table->index(['student_id', 'event_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_notifications');
    }
};
