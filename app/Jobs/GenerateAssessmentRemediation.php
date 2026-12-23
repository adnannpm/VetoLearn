<?php

namespace App\Jobs;

use App\Models\Assessment;
use App\Models\User;
use App\Services\AiLearningEngine;
use App\Services\AssessmentAnalytics;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class GenerateAssessmentRemediation implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 75;

    public function __construct(public int $assessmentId, public int $teacherId) {}

    public function handle(AiLearningEngine $engine, AssessmentAnalytics $analytics): void
    {
        $query = Assessment::query()->whereKey($this->assessmentId);
        if ((clone $query)->where('remediation_status', 'pending')->update(['remediation_status' => 'processing']) !== 1) {
            return;
        }
        $record = $query->firstOrFail();
        $teacher = User::query()->findOrFail($this->teacherId);
        try {
            $result = $engine->recommendRemediation($teacher, $record, $analytics);
            $record->forceFill(['remediation_status' => 'ready', 'remediation_result' => $result, 'remediation_error' => null])->save();
        } catch (AuthorizationException) {
            $record->forceFill(['remediation_status' => 'failed', 'remediation_error' => 'Asesmen tidak lagi tersedia.'])->save();
        } catch (RuntimeException $error) {
            if ($error::class !== RuntimeException::class) {
                throw $error;
            }
            $record->forceFill(['remediation_status' => 'failed', 'remediation_error' => $error->getMessage()])->save();
        }
    }

    public function failed(?Throwable $error): void
    {
        Assessment::query()->whereKey($this->assessmentId)->whereIn('remediation_status', ['pending', 'processing'])
            ->update(['remediation_status' => 'failed', 'remediation_error' => 'Proses terhenti. Kirim permintaan baru.']);
    }
}
