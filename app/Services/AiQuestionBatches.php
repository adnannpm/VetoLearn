<?php

namespace App\Services;

use App\Models\AiQuestionBatch;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AiQuestionBatches
{
    /** @param list<array<string,mixed>> $selected */
    public function save(User $teacher, AiQuestionBatch $batch, array $selected): int
    {
        return DB::transaction(function () use ($teacher, $batch, $selected): int {
            $current = AiQuestionBatch::query()->lockForUpdate()->findOrFail($batch->id);
            Gate::forUser($teacher)->authorize('update', $current);
            if ($current->status === 'saved') {
                return 0;
            }
            if ($current->status !== 'ready' || $selected === [] || count($selected) > count($current->questions ?? [])) {
                throw ValidationException::withMessages(['questions' => 'Pilih soal dari hasil yang siap ditinjau.']);
            }
            foreach ($selected as $input) {
                $question = new Question(QuestionData::validate([...$input, 'type' => $current->type, 'difficulty' => $current->difficulty, 'topic' => $current->topic]));
                $question->subject()->associate($current->subject_id);
                $question->save();
            }
            $current->forceFill(['status' => 'saved'])->save();

            return count($selected);
        }, attempts: 3);
    }
}
