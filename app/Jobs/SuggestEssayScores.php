<?php

namespace App\Jobs;

use App\Models\AssessmentAttempt;
use App\Models\User;
use App\Services\AiLearningEngine;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class SuggestEssayScores implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 75;

    public function __construct(public int $attemptId, public int $teacherId) {}

    public function handle(AiLearningEngine $engine): void
    {
        $query = AssessmentAttempt::query()->whereKey($this->attemptId);
        if ((clone $query)->where('ai_status', 'pending')->update(['ai_status' => 'processing']) !== 1) {
            return;
        }
        $attempt = $query->firstOrFail();
        $teacher = User::query()->findOrFail($this->teacherId);
        try {
            $suggestions = $engine->suggestEssayScores($teacher, $attempt);
            $attempt->forceFill(['ai_status' => 'ready', 'ai_suggestions' => $suggestions, 'ai_error' => null])->save();
        } catch (AuthorizationException) {
            $attempt->forceFill(['ai_status' => 'failed', 'ai_error' => 'Submission tidak lagi tersedia untuk guru ini.'])->save();
        } catch (RuntimeException $error) {
            if ($error::class !== RuntimeException::class) {
                throw $error;
            }
            $attempt->forceFill(['ai_status' => 'failed', 'ai_error' => $error->getMessage()])->save();
        }
    }

    public function failed(?Throwable $error): void
    {
        AssessmentAttempt::query()->whereKey($this->attemptId)->whereIn('ai_status', ['pending', 'processing'])
            ->update(['ai_status' => 'failed', 'ai_error' => 'Proses AI terhenti. Kirim permintaan baru.']);
    }
}
