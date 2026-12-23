<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_api_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('login_per_minute');
            $table->unsignedSmallInteger('student_per_minute');
            $table->unsignedSmallInteger('join_per_minute');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_api_settings');
    }
};
