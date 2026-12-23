<?php

namespace App\Jobs;

use App\Models\AiMaterialDraft;
use App\Models\Material;
use App\Models\User;
use App\Services\AiLearningEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class GenerateAiMaterialDraft implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 75;

    public function __construct(public int $runId) {}

    public function handle(AiLearningEngine $engine): void
    {
        if (AiMaterialDraft::query()->whereKey($this->runId)->where('status', 'pending')->update(['status' => 'processing']) !== 1) {
            return;
        }
        $run = AiMaterialDraft::query()->findOrFail($this->runId);
        $teacher = User::query()->findOrFail($run->teacher_id);
        try {
            $result = $engine->generateMaterial($teacher, $run);
            DB::transaction(function () use ($engine, $teacher, $run, $result): void {
                $engine->materialSubject($teacher, $run);
                $material = new Material([
                    'title' => $result['title'],
                    'topic' => $run->topic,
                    'learning_objectives' => $run->objectives,
                    'body' => '<p>'.nl2br(e($result['body'])).'</p>',
                    'status' => 'draft',
                ]);
                $material->subject()->associate($run->subject_id);
                $material->save();
                $run->forceFill(['status' => 'ready', 'material_id' => $material->id, 'references' => $result['references']])->save();
            });
        } catch (RuntimeException $error) {
            if ($error::class !== RuntimeException::class) {
                throw $error;
            }
            $run->forceFill(['status' => 'failed', 'error' => $error->getMessage()])->save();
        }
    }

    public function failed(?Throwable $error): void
    {
        AiMaterialDraft::query()->whereKey($this->runId)->whereIn('status', ['pending', 'processing'])
            ->update(['status' => 'failed', 'error' => 'Pembuatan draf terhenti. Buat permintaan baru.']);
    }
}
