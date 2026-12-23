<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 16);
            $table->timestamps();
            $table->unique(['attendance_session_id', 'student_id'], 'attendance_student_session_unique');
            $table->index(['student_id', 'attendance_session_id']);
        });
        Schema::create('attendance_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('previous_status', 16)->nullable();
            $table->string('status', 16);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_revisions');
        Schema::dropIfExists('attendance_records');
    }
};
