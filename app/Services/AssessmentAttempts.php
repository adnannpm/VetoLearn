<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssessmentAttempts
{
    /** @return array{0: AssessmentAttempt, 1: bool} */
    public function start(User $student, int $assessmentId): array
    {
        return DB::transaction(function () use ($student, $assessmentId): array {
            $assessment = $this->studentAssessments($student)->whereKey($assessmentId)->lockForUpdate()->firstOrFail();
            $now = now();
            abort_unless($assessment->status === 'published' && $assessment->opens_at->lte($now) && $assessment->closes_at->gt($now), 404);
            $last = $this->owned($student)->where('assessment_id', $assessmentId)->orderByDesc('number')->lockForUpdate()->first();
            if ($last?->status === 'in_progress' && $last->deadline_at->gt($now)) {
                return [$last, false];
            }
            $number = ($last->number ?? 0) + 1;
            if ($last?->status === 'in_progress') {
                $this->finalize($last);
            }
            if ($last !== null && $number > $assessment->max_attempts) {
                return [$last, false];
            }
            $items = $assessment->question_snapshot;
            abort_if(empty($items), 409, 'Snapshot soal tidak tersedia.');
            if ($assessment->shuffle_questions) {
                shuffle($items);
            }
            if ($assessment->shuffle_options) {
                foreach ($items as &$item) {
                    if (is_array($item['options'])) {
                        shuffle($item['options']);
                    }
                }
                unset($item);
            }
            $deadline = $now->copy()->addMinutes($assessment->duration_minutes);
            $attempt = new AssessmentAttempt;
            $attempt->forceFill([
                'assessment_id' => $assessment->id, 'student_id' => $student->id, 'number' => $number, 'status' => 'in_progress',
                'deadline_at' => $deadline->min($assessment->closes_at), 'items' => $items, 'answers' => [],
            ])->save();

            return [$attempt, true];
        }, attempts: 3);
    }

    public function show(User $student, int $id): AssessmentAttempt
    {
        return $this->owned($student)->findOrFail($id);
    }

    /** @return Builder<AssessmentAttempt> */
    public function released(User $student): Builder
    {
        return $this->owned($student)->where('status', 'released')->whereNotNull('released_at');
    }

    /** @param list<array{question_id: int, answer: string|null}> $answers */
    public function save(User $student, int $id, array $answers): AssessmentAttempt
    {
        return $this->mutate($student, $id, function (AssessmentAttempt $attempt, Assessment $assessment) use ($answers): void {
            abort_unless($attempt->status === 'in_progress' && $assessment->status === 'published'
                && $attempt->deadline_at->gt(now()) && $assessment->closes_at->gt(now()), 409, 'Jawaban tidak lagi dapat diubah.');
            $items = array_column($attempt->items, null, 'id');
            $saved = [];
            foreach ($answers as $index => $entry) {
                $item = $items[$entry['question_id']] ?? null;
                $answer = $entry['answer'];
                if ($item === null || ($answer !== null && ! $this->validAnswer($item, $answer))) {
                    throw ValidationException::withMessages(['answers.'.$index.'.answer' => 'Jawaban tidak sesuai dengan soal.']);
                }
                if ($answer !== null) {
                    $saved[$entry['question_id']] = $answer;
                }
            }
            $attempt->forceFill(['answers' => $saved])->save();
        });
    }

    public function submit(User $student, int $id): AssessmentAttempt
    {
        return $this->mutate($student, $id, function (AssessmentAttempt $attempt): void {
            if ($attempt->status === 'in_progress') {
                $this->finalize($attempt);
            }
        });
    }

    /** @param array<string,mixed> $item */
    private function validAnswer(array $item, string $answer): bool
    {
        return match ($item['type']) {
            'multiple_choice' => in_array($answer, $item['options'], true),
            'true_false' => in_array($answer, ['true', 'false'], true),
            'short_answer' => mb_strlen($answer) <= 255,
            'essay' => mb_strlen($answer) <= 10000,
            default => false,
        };
    }

    private function finalize(AssessmentAttempt $attempt): void
    {
        $scores = [];
        foreach ($attempt->items as $item) {
            $answer = $attempt->answers[$item['id']] ?? null;
            $scores[$item['id']] = match (true) {
                $answer === null => 0,
                $item['type'] === 'essay' => null,
                $item['type'] === 'short_answer' => mb_strtolower(trim($answer)) === mb_strtolower(trim($item['answer_key'])) ? $item['weight'] : 0,
                default => $answer === $item['answer_key'] ? $item['weight'] : 0,
            };
        }
        $attempt->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'item_scores' => $scores,
            'score' => in_array(null, $scores, true) ? null : array_sum($scores)])->save();
    }

    /** @param callable(AssessmentAttempt, Assessment): void $action */
    private function mutate(User $student, int $id, callable $action): AssessmentAttempt
    {
        return DB::transaction(function () use ($student, $id, $action): AssessmentAttempt {
            $owned = $this->owned($student)->findOrFail($id);
            $assessment = $this->studentAssessments($student)->whereKey($owned->assessment_id)->lockForUpdate()->firstOrFail();
            $attempt = $this->owned($student)->whereKey($id)->lockForUpdate()->firstOrFail();
            $action($attempt, $assessment);

            return $attempt;
        }, attempts: 3);
    }

    /** @return Builder<Assessment> */
    private function studentAssessments(User $student): Builder
    {
        return Assessment::query()->whereHas('subject.learningClass', fn (Builder $classes) => $classes->where('is_active', true)
            ->whereHas('students', fn (Builder $students) => $students->whereKey($student->id)));
    }

    /** @return Builder<AssessmentAttempt> */
    private function owned(User $student): Builder
    {
        return AssessmentAttempt::query()->where('student_id', $student->id)
            ->whereIn('assessment_id', $this->studentAssessments($student)->select('assessments.id'));
    }
}
