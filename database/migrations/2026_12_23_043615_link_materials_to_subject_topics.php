<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subject_topics', function (Blueprint $table): void {
            $table->unique(['subject_id', 'id']);
        });
        Schema::table('materials', function (Blueprint $table): void {
            $table->foreignId('subject_topic_id')->nullable();
            $table->index(['subject_id', 'subject_topic_id']);
            $table->foreign(['subject_id', 'subject_topic_id'])->references(['subject_id', 'id'])->on('subject_topics')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table): void {
            $table->dropForeign(['subject_id', 'subject_topic_id']);
            $table->dropIndex(['subject_id', 'subject_topic_id']);
            $table->dropColumn('subject_topic_id');
        });
        Schema::table('subject_topics', function (Blueprint $table): void {
            $table->dropUnique(['subject_id', 'id']);
        });
    }
};
