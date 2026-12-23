<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table): void {
            $table->string('document_status', 16)->nullable();
            $table->string('document_error')->nullable();
            $table->json('document_chunks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('materials', fn (Blueprint $table) => $table->dropColumn(['document_status', 'document_error', 'document_chunks']));
    }
};
