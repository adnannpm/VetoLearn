<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $teacher_id
 * @property int $subject_id
 * @property int|null $material_id
 * @property string $topic
 * @property string|null $objectives
 * @property string|null $instructions
 * @property string $language
 * @property string $type
 * @property string $difficulty
 * @property string $bloom
 * @property int $quantity
 * @property string $status
 * @property list<array<string,mixed>>|null $questions
 * @property string|null $error
 */
#[Fillable(['teacher_id', 'subject_id', 'material_id', 'topic', 'objectives', 'instructions', 'language', 'type', 'difficulty', 'bloom', 'quantity'])]
class AiQuestionBatch extends Model
{
    /** @return BelongsTo<Subject,$this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['questions' => 'array'];
    }
}
