<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_references', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 20);
            $table->string('label', 40);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['kind', 'label']);
            $table->index(['kind', 'is_active', 'label']);
        });
        $at = now();
        foreach (['academic_year', 'semester', 'grade_level'] as $kind) {
            DB::table('academic_references')->insertOrIgnoreUsing(['kind', 'label', 'is_active', 'created_at', 'updated_at'],
                DB::table('learning_classes')->where($kind, '<>', '')->distinct()
                    ->selectRaw('? as kind', [$kind])->addSelect($kind)
                    ->selectRaw('? as is_active, ? as created_at, ? as updated_at', [true, $at, $at]));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_references');
    }
};
