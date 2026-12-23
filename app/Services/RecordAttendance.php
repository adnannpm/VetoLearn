<?php

namespace App\Services;

use App\Models\AttendanceSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RecordAttendance
{
    /** @return array<string,string> */
    public static function statuses(): array
    {
        return ['present' => 'Hadir', 'late' => 'Terlambat', 'excused' => 'Izin', 'sick' => 'Sakit', 'absent' => 'Alfa', 'unrecorded' => 'Belum dicatat'];
    }

    /** @return Builder<User> */
    public function roster(AttendanceSession $session): Builder
    {
        return User::query()->where('users.role', 'student')->whereIn('users.id', DB::table('enrollments')->select('student_id')
            ->where('learning_class_id', $session->subject()->getQuery()->select('learning_class_id')));
    }

    /** @param array<int,string> $entries */
    public function save(User $teacher, AttendanceSession $session, array $entries): void
    {
        if ($entries === [] || count($entries) > 100 || array_diff($entries, array_keys(self::statuses())) !== []) {
            throw ValidationException::withMessages(['students' => 'Pilih maksimal 100 siswa dan satu status yang valid.']);
        }
        DB::transaction(function () use ($teacher, $session, $entries): void {
            $current = AttendanceSession::query()->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($teacher)->authorize('update', $current);
            if ($this->roster($current)->whereKey(array_keys($entries))->count() !== count($entries)) {
                throw ValidationException::withMessages(['students' => 'Semua siswa harus terdaftar di kelas ini.']);
            }
            $records = DB::table('attendance_records')->where('attendance_session_id', $current->id)
                ->whereIn('student_id', array_keys($entries))->get()->keyBy('student_id');
            $now = now();
            $revisions = [];
            foreach ($entries as $studentId => $status) {
                $record = $records->get($studentId);
                if (($record->status ?? 'unrecorded') === $status) {
                    continue;
                }
                if ($record === null) {
                    $id = DB::table('attendance_records')->insertGetId(['attendance_session_id' => $current->id,
                        'student_id' => $studentId, 'status' => $status, 'created_at' => $now, 'updated_at' => $now]);
                } else {
                    $id = $record->id;
                    DB::table('attendance_records')->where('id', $id)->update(['status' => $status, 'updated_at' => $now]);
                }
                $revisions[] = ['attendance_record_id' => $id, 'actor_id' => $teacher->id,
                    'previous_status' => $record?->status, 'status' => $status, 'created_at' => $now];
            }
            if ($revisions !== []) {
                DB::table('attendance_revisions')->insert($revisions);
            }
        }, attempts: 3);
    }
}
