<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->json('snapshot');
            $table->timestamp('created_at');
            $table->index(['material_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_revisions');
    }
};
