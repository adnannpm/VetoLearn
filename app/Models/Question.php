<?php

namespace App\Models;

use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $prompt
 * @property string|null $answer_key
 * @property list<string>|null $options
 */
#[Fillable(['topic', 'subject_topic_id', 'prompt', 'type', 'difficulty', 'weight', 'options', 'answer_key', 'rubric', 'explanation'])]
#[Hidden(['answer_key', 'rubric', 'explanation'])]
class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory;

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<SubjectTopic, $this> */
    public function subjectTopic(): BelongsTo
    {
        return $this->belongsTo(SubjectTopic::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['options' => 'array'];
    }
}
