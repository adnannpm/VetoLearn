<?php

namespace App\Services;

use App\Models\AdministrativeAudit;
use App\Models\Assessment;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PublishAssessment
{
    public function publish(User $actor, Assessment $assessment): void
    {
        DB::transaction(function () use ($actor, $assessment): void {
            $record = Assessment::query()->lockForUpdate()->findOrFail($assessment->id);
            Gate::forUser($actor)->authorize('update', $record);
            $ids = $record->question_ids;
            if ($ids === [] || count($ids) > 100 || count(array_unique($ids)) !== count($ids)) {
                throw ValidationException::withMessages(['question_ids' => 'Pilih 1–100 soal yang berbeda.']);
            }
            if ($record->closes_at->lte(now()) || $record->opens_at->gte($record->closes_at)) {
                throw ValidationException::withMessages(['closes_at' => 'Periksa jadwal buka dan tutup.']);
            }
            $questions = Question::query()->where('subject_id', $record->subject_id)->whereKey($ids)->get()->keyBy('id');
            if ($questions->count() !== count($ids)) {
                throw ValidationException::withMessages(['question_ids' => 'Semua soal harus berasal dari mata pelajaran ini.']);
            }
            $snapshot = [];
            foreach ($ids as $id) {
                $snapshot[] = $questions->get($id)->only(['id', 'prompt', 'type', 'weight', 'options', 'answer_key', 'rubric', 'explanation']);
            }
            $record->forceFill(['question_snapshot' => $snapshot, 'status' => 'published', 'published_at' => now()])->save();
            AdministrativeAudit::record('assessment.published', $actor->id, $record->id);
        }, attempts: 3);
    }
}
