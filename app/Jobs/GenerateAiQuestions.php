<?php

namespace App\Jobs;

use App\Models\AiQuestionBatch;
use App\Models\User;
use App\Services\AiLearningEngine;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class GenerateAiQuestions implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 75;

    public function __construct(public int $batchId) {}

    public function handle(AiLearningEngine $engine): void
    {
        if (AiQuestionBatch::query()->whereKey($this->batchId)->where('status', 'pending')->update(['status' => 'processing']) !== 1) {
            return;
        }
        $batch = AiQuestionBatch::query()->findOrFail($this->batchId);
        $teacher = User::query()->findOrFail($batch->teacher_id);
        try {
            $questions = $engine->generateQuestions($teacher, $batch);
            $batch->forceFill(['status' => 'ready', 'questions' => $questions])->save();
        } catch (AuthorizationException) {
            $batch->forceFill(['status' => 'failed', 'error' => 'Mata pelajaran tidak lagi tersedia.'])->save();
        } catch (RuntimeException $error) {
            if ($error::class !== RuntimeException::class) {
                throw $error;
            }
            $batch->forceFill(['status' => 'failed', 'error' => $error->getMessage()])->save();
        }
    }

    public function failed(?Throwable $error): void
    {
        AiQuestionBatch::query()->whereKey($this->batchId)->whereIn('status', ['pending', 'processing'])
            ->update(['status' => 'failed', 'error' => 'Pembuatan soal terhenti. Coba buat ulang.']);
    }
}
