<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentAttendanceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $studentId = $request->user()?->getAuthIdentifier();
        $sessions = AttendanceSession::query()->select('attendance_sessions.*', 'attendance_records.status as attendance_status')
            ->whereDate('session_date', '<=', today())
            ->whereHas('subject.learningClass', fn (Builder $classes) => $classes->whereHas('students', fn (Builder $students) => $students->whereKey($studentId)))
            ->leftJoin('attendance_records', fn (JoinClause $join) => $join->on('attendance_records.attendance_session_id', '=', 'attendance_sessions.id')
                ->where('attendance_records.student_id', '=', $studentId))
            ->orderByDesc('session_date')->orderByDesc('attendance_sessions.id')->paginate()
            ->through(fn (AttendanceSession $session): array => [
                'id' => $session->id, 'subject_id' => $session->subject_id, 'title' => $session->title,
                'date' => $session->session_date->toDateString(), 'meeting_number' => $session->meeting_number,
                'status' => $session->getAttribute('attendance_status') ?? 'unrecorded',
            ]);

        return response()->json($sessions);
    }
}
