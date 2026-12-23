<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GradebookExport
{
    public function download(User $teacher, Assessment $assessment): StreamedResponse
    {
        Gate::forUser($teacher)->authorize('manage', $assessment);

        return $this->stream(AssessmentAttempt::query()->where('assessment_id', $assessment->id), 'nilai-asesmen-'.$assessment->id.'.csv', false);
    }

    public function downloadSubject(User $teacher, Subject $subject): StreamedResponse
    {
        Gate::forUser($teacher)->authorize('update', $subject);

        return $this->stream(AssessmentAttempt::query()->with('assessment:id,title')
            ->whereHas('assessment', fn (Builder $assessments) => $assessments->where('subject_id', $subject->id)),
            'nilai-mapel-'.$subject->id.'.csv', true);
    }

    /** @param Builder<AssessmentAttempt> $attempts */
    private function stream(Builder $attempts, string $filename, bool $includeAssessment): StreamedResponse
    {
        return response()->streamDownload(function () use ($attempts, $includeAssessment): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                throw new RuntimeException('Tidak dapat membuka keluaran CSV.');
            }

            try {
                fputcsv($stream, [...($includeAssessment ? ['ID asesmen', 'Asesmen'] : []), 'ID siswa', 'Nama', 'Percobaan', 'Skor', 'Skor maksimum', 'Waktu rilis'], escape: '');
                $attempts->with('student:id,name')->where('status', 'released')->whereNotNull('released_at');
                foreach ($attempts->lazyById(250) as $attempt) {
                    $assessment = $includeAssessment ? [$attempt->assessment_id, $this->safeCell($attempt->assessment->title ?? '')] : [];
                    fputcsv($stream, [...$assessment, $attempt->student_id, $this->safeCell($attempt->student->name ?? ''), $attempt->number, $attempt->score,
                        array_sum(array_column($attempt->items, 'weight')), $attempt->released_at?->toIso8601String()], escape: '');
                }
            } finally {
                fclose($stream);
            }
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function safeCell(string $value): string
    {
        return preg_match('/^[\s]*[=+@-]|^[\t\r\n]/u', $value) ? "'".$value : $value;
    }
}
