<?php

namespace App\Services;

use App\Models\AdministrativeAudit;
use App\Models\AssessmentAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GradeAssessmentAttempt
{
    public function __construct(private StudentNotifications $notifications) {}

    /** @param array<int,int|string|null> $scores */
    public function review(User $actor, AssessmentAttempt $attempt, array $scores, ?string $feedback): void
    {
        $this->change($actor, $attempt, 'reviewed', function (AssessmentAttempt $record) use ($scores, $feedback): void {
            $items = array_column($record->items, null, 'id');
            $final = $record->item_scores ?? [];
            foreach ($scores as $id => $score) {
                $item = $items[$id] ?? null;
                $value = filter_var($score, FILTER_VALIDATE_INT);
                if ($item === null || $value === false || $value < 0 || $value > $item['weight']) {
                    throw ValidationException::withMessages(['scores' => 'Skor setiap soal harus berada dalam rentang bobot soal.']);
                }
                $final[$id] = $value;
            }
            if (count($final) !== count($items) || in_array(null, $final, true)) {
                throw ValidationException::withMessages(['scores' => 'Lengkapi skor setiap soal sebelum menyimpan koreksi.']);
            }
            if ($feedback !== null && mb_strlen($feedback) > 5000) {
                throw ValidationException::withMessages(['feedback' => 'Umpan balik maksimal 5.000 karakter.']);
            }
            $record->forceFill(['item_scores' => $final, 'score' => array_sum($final), 'feedback' => $feedback, 'status' => 'reviewed',
                'reviewed_at' => now(), 'released_at' => null]);
        });
    }

    public function release(User $actor, AssessmentAttempt $attempt): void
    {
        $this->change($actor, $attempt, 'released', function (AssessmentAttempt $record): void {
            if ($record->status !== 'reviewed' || $record->score === null) {
                throw ValidationException::withMessages(['scores' => 'Simpan koreksi sebelum merilis nilai.']);
            }
            $record->forceFill(['status' => 'released', 'released_at' => now()]);
        });
    }

    /** @param callable(AssessmentAttempt): void $apply */
    private function change(User $actor, AssessmentAttempt $attempt, string $event, callable $apply): void
    {
        DB::transaction(function () use ($actor, $attempt, $event, $apply): void {
            $record = AssessmentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            Gate::forUser($actor)->authorize('update', $record);
            $fields = ['status', 'score', 'item_scores', 'released_at'];
            $before = $record->only($fields);
            $apply($record);
            $record->save();
            if ($event === 'released') {
                $this->notifications->gradeReleased($record);
            } elseif ($before['status'] === 'released') {
                $this->notifications->gradeWithdrawn($record);
            }
            AdministrativeAudit::record('grade.'.$event, $actor->id, $record->id);
            DB::table('assessment_grade_revisions')->insert([
                'assessment_attempt_id' => $record->id, 'actor_id' => $actor->id, 'event' => $event,
                'before' => json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($record->only($fields), JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        }, attempts: 3);
    }
}
