<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_api_metrics', function (Blueprint $table): void {
            $table->date('day');
            $table->string('route', 80);
            $table->unsignedSmallInteger('status');
            $table->unsignedBigInteger('requests');
            $table->primary(['day', 'route', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_api_metrics');
    }
};
