<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->date('session_date');
            $table->unsignedSmallInteger('meeting_number');
            $table->string('title', 150);
            $table->timestamps();
            $table->unique(['subject_id', 'session_date', 'meeting_number'], 'attendance_meeting_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_sessions');
    }
};
