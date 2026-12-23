<?php

namespace App\Services;

use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceSummary
{
    public function download(User $teacher, Subject $subject, string $from, string $until): StreamedResponse
    {
        Gate::forUser($teacher)->authorize('update', $subject);
        Validator::make(['from' => $from, 'until' => $until], [
            'from' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
        ])->validate();
        if (Carbon::parse($from)->diffInDays(Carbon::parse($until)) > 365) {
            throw ValidationException::withMessages(['until' => 'Pilih periode maksimal 366 hari.']);
        }

        return response()->streamDownload(function () use ($subject, $from, $until): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                throw new RuntimeException('Tidak dapat membuka keluaran CSV.');
            }
            try {
                fputcsv($stream, ['ID siswa', 'Nama', 'Sesi', ...array_values(RecordAttendance::statuses())], escape: '');
                $endExclusive = Carbon::parse($until)->addDay()->toDateString();
                $rows = DB::table('enrollments')->join('users', 'users.id', '=', 'enrollments.student_id')
                    ->where('enrollments.learning_class_id', $subject->learning_class_id)->where('users.role', 'student')
                    ->leftJoin('attendance_sessions', function (JoinClause $join) use ($subject, $from, $endExclusive): void {
                        $join->where('attendance_sessions.subject_id', $subject->id)
                            ->where('attendance_sessions.session_date', '>=', $from)->where('attendance_sessions.session_date', '<', $endExclusive)
                            ->whereRaw('DATE(attendance_sessions.session_date) >= COALESCE(DATE(enrollments.created_at), ?) ', [$from]);
                    })
                    ->leftJoin('attendance_records', fn (JoinClause $join) => $join
                        ->on('attendance_records.attendance_session_id', '=', 'attendance_sessions.id')->on('attendance_records.student_id', '=', 'users.id'))
                    ->select('users.id', 'users.name')->selectRaw('COUNT(attendance_sessions.id) as sessions')
                    ->groupBy('users.id', 'users.name');
                foreach (array_keys(RecordAttendance::statuses()) as $status) {
                    if ($status === 'unrecorded') {
                        $rows->selectRaw('SUM(CASE WHEN attendance_sessions.id IS NOT NULL AND (attendance_records.status IS NULL OR attendance_records.status = ?) THEN 1 ELSE 0 END) as unrecorded', [$status]);
                    } else {
                        $alias = match ($status) {
                            'present' => 'present', 'late' => 'late', 'excused' => 'excused', 'sick' => 'sick', 'absent' => 'absent',
                            default => throw new \LogicException('Status absensi tidak memiliki alias CSV.'),
                        };
                        $rows->selectRaw('SUM(CASE WHEN attendance_records.status = ? THEN 1 ELSE 0 END) as '.$alias, [$status]);
                    }
                }
                foreach ($rows->lazyById(250, 'users.id', 'id') as $row) {
                    $name = preg_match('/^[\s]*[=+@-]|^[\t\r\n]/u', $row->name) ? "'".$row->name : $row->name;
                    $counts = array_map(fn (string $key): int => (int) $row->{$key}, array_keys(RecordAttendance::statuses()));
                    fputcsv($stream, [$row->id, $name, $row->sessions, ...$counts], escape: '');
                }
            } finally {
                fclose($stream);
            }
        }, 'rekap-absensi-'.$subject->id.'-'.$from.'-'.$until.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
