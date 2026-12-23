<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\AiUsage;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\LearningClass;
use App\Models\Material;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class LearningDashboard
{
    /** @return array{active_classes: int, students: int, materials: int, open_assessments: int, upcoming_assessments: int, pending_reviews: int, attendance_recorded: int, attendance_percent: float|null, completion_percent: float|null, average_released_points: float|null} */
    public function teacher(User $actor): array
    {
        abort_unless($actor->is_active && $actor->role === 'teacher', 403);
        $now = now();
        $classes = LearningClass::query()->where('is_active', true)->where(fn (Builder $query) => $query
            ->where('teacher_id', $actor->id)->orWhereHas('subjects', fn (Builder $assigned) => $assigned->where('assigned_teacher_id', $actor->id)));
        $classIds = (clone $classes)->select('id');
        $subjects = Subject::query()->forTeacher($actor->id)->whereIn('learning_class_id', $classIds)->select('id');
        $assessments = Assessment::query()->whereIn('subject_id', $subjects);
        $open = (clone $assessments)->where('status', 'published')->where('opens_at', '<=', $now)->where('closes_at', '>', $now);
        $attempts = AssessmentAttempt::query()->whereIn('assessment_id', (clone $assessments)->select('id'));
        $releasedPoints = (clone $attempts)->where('status', 'released')->avg('score');
        $attendance = DB::table('attendance_records')->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->whereIn('attendance_sessions.subject_id', $subjects)
            ->where('session_date', '>=', $now->copy()->subDays(29)->toDateString())
            ->where('session_date', '<', $now->copy()->addDay()->toDateString())
            ->whereIn('attendance_records.status', ['present', 'late', 'excused', 'sick', 'absent']);
        $attendanceRecorded = (clone $attendance)->count();
        $attended = $attendance->whereIn('attendance_records.status', ['present', 'late'])->count();

        $eligible = DB::table('assessments')->join('subjects', 'subjects.id', '=', 'assessments.subject_id')
            ->join('enrollments', 'enrollments.learning_class_id', '=', 'subjects.learning_class_id')
            ->join('users', 'users.id', '=', 'enrollments.student_id')
            ->where('users.role', 'student')->where('users.is_active', true)
            ->whereIn('assessments.id', (clone $open)->select('id'))
            ->select('assessments.id as assessment_id', 'enrollments.student_id');
        $completionTotal = (clone $eligible)->count();
        $submitted = DB::table('assessment_attempts')->whereNotNull('submitted_at')->select('assessment_id', 'student_id')->distinct();
        $completed = DB::query()->fromSub($eligible, 'eligible')->joinSub($submitted, 'submitted', fn (JoinClause $join) => $join
            ->on('submitted.assessment_id', '=', 'eligible.assessment_id')->on('submitted.student_id', '=', 'eligible.student_id'))->count();

        return [
            'active_classes' => $classes->count(),
            'students' => DB::table('enrollments')->join('users', 'users.id', '=', 'enrollments.student_id')
                ->whereIn('learning_class_id', $classIds)->where('users.role', 'student')->where('users.is_active', true)->distinct()->count('student_id'),
            'materials' => Material::query()->whereIn('subject_id', $subjects)->count(),
            'open_assessments' => $open->count(),
            'upcoming_assessments' => (clone $assessments)->where('status', 'published')->whereBetween('opens_at', [$now, $now->copy()->addDays(7)])->where('opens_at', '>', $now)->count(),
            'pending_reviews' => (clone $attempts)->where('status', 'submitted')->count(),
            'attendance_recorded' => $attendanceRecorded,
            'attendance_percent' => $attendanceRecorded === 0 ? null : round(100 * $attended / $attendanceRecorded, 1),
            'completion_percent' => $completionTotal === 0 ? null : round(100 * $completed / $completionTotal, 1),
            'average_released_points' => $releasedPoints === null ? null : round((float) $releasedPoints, 1),
        ];
    }

    /** @return array{teachers: int, students: int, active_classes: int, ai_status: string, ai_requests: int, ai_failures: int, active_accounts: int} */
    public function admin(User $actor): array
    {
        abort_unless($actor->is_active && $actor->role === 'superadmin', 403);
        $settings = AiSetting::query()->find(1);
        $usage = AiUsage::query()->where('created_at', '>=', now()->startOfDay());

        return [
            'teachers' => User::query()->where('role', 'teacher')->count(),
            'students' => User::query()->where('role', 'student')->count(),
            'active_classes' => LearningClass::query()->where('is_active', true)->count(),
            'ai_status' => match (true) {
                $settings === null || blank($settings->api_key) => 'Belum dikonfigurasi',
                $settings->is_active => 'Aktif',
                default => 'Nonaktif',
            },
            'ai_requests' => (clone $usage)->count(),
            'ai_failures' => $usage->where('status', 'failed')->count(),
            'active_accounts' => User::query()->whereNotNull('role')->where('is_active', true)->count(),
        ];
    }
}
