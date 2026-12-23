<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_settings', function (Blueprint $table): void {
            $table->decimal('input_usd_per_million', 12, 6)->nullable();
            $table->decimal('output_usd_per_million', 12, 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_settings', fn (Blueprint $table) => $table->dropColumn(['input_usd_per_million', 'output_usd_per_million']));
    }
};
