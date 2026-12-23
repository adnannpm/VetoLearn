<?php

namespace App\Services;

use App\Models\AssessmentAttempt;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class StudentNotifications
{
    public function sync(): int
    {
        $now = now();

        return $this->insert($this->audience('materials')
            ->whereIn('materials.status', ['published', 'scheduled'])
            ->whereBetween('materials.published_at', [$now->copy()->subDays(7), $now])
            ->select('enrollments.student_id')->selectRaw('? as kind', ['material_published'])
            ->addSelect('materials.id', 'materials.title', 'materials.published_at'))
            + $this->insert($this->audience('assessments')->where('assessments.status', 'published')
                ->whereBetween('assessments.opens_at', [$now->copy()->subDays(7), $now])->where('assessments.closes_at', '>', $now)
                ->select('enrollments.student_id')->selectRaw('? as kind', ['assessment_opened'])
                ->addSelect('assessments.id', 'assessments.title', 'assessments.opens_at'))
            + $this->insert($this->audience('assessments')->where('assessments.status', 'published')
                ->where('assessments.opens_at', '<=', $now)->where('assessments.closes_at', '>', $now)
                ->where('assessments.closes_at', '<=', $now->copy()->addDay())
                ->whereNotExists(fn (Builder $attempts) => $attempts->from('assessment_attempts')
                    ->whereColumn('assessment_attempts.assessment_id', 'assessments.id')
                    ->whereColumn('assessment_attempts.student_id', 'enrollments.student_id')->whereNotNull('submitted_at'))
                ->select('enrollments.student_id')->selectRaw('? as kind', ['assessment_deadline'])
                ->addSelect('assessments.id', 'assessments.title', 'assessments.closes_at'));
    }

    public function gradeReleased(AssessmentAttempt $attempt): void
    {
        DB::table('student_notifications')->upsert([[
            'student_id' => $attempt->student_id, 'kind' => 'grade_released', 'target_id' => $attempt->id,
            'title' => 'Nilai asesmen tersedia', 'event_at' => $attempt->released_at, 'read_at' => null,
        ]], ['student_id', 'kind', 'target_id'], ['event_at', 'read_at']);
    }

    public function gradeWithdrawn(AssessmentAttempt $attempt): void
    {
        DB::table('student_notifications')->where('student_id', $attempt->student_id)
            ->where('kind', 'grade_released')->where('target_id', $attempt->id)->delete();
    }

    private function audience(string $table): Builder
    {
        return DB::table($table)->join('subjects', 'subjects.id', '=', $table.'.subject_id')
            ->join('learning_classes', 'learning_classes.id', '=', 'subjects.learning_class_id')
            ->join('enrollments', 'enrollments.learning_class_id', '=', 'learning_classes.id')
            ->join('users', 'users.id', '=', 'enrollments.student_id')
            ->where('learning_classes.is_active', true)->where('users.role', 'student')->where('users.is_active', true);
    }

    private function insert(Builder $query): int
    {
        return DB::table('student_notifications')->insertOrIgnoreUsing(['student_id', 'kind', 'target_id', 'title', 'event_at'], $query);
    }
}
