<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessments', function (Blueprint $table): void {
            $table->string('remediation_status', 16)->nullable();
            $table->string('remediation_error')->nullable();
            $table->json('remediation_result')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assessments', fn (Blueprint $table) => $table->dropColumn(['remediation_status', 'remediation_error', 'remediation_result']));
    }
};
