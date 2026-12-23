<?php

namespace App\Models;

use Database\Factories\AssessmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $subject_id
 * @property string $title
 * @property string $type
 * @property string|null $instructions
 * @property string $status
 * @property Carbon $opens_at
 * @property Carbon $closes_at
 * @property int $duration_minutes
 * @property int $max_attempts
 * @property list<int|string> $question_ids
 * @property list<array<string, mixed>>|null $question_snapshot
 * @property string|null $remediation_status
 * @property string|null $remediation_error
 * @property array{remedial: string, enrichment: string, student_count: int, attempt_count: int}|null $remediation_result
 */
#[Fillable(['title', 'type', 'instructions', 'opens_at', 'closes_at', 'duration_minutes', 'max_attempts', 'shuffle_questions', 'shuffle_options', 'question_ids'])]
#[Hidden(['question_ids', 'question_snapshot', 'remediation_status', 'remediation_error', 'remediation_result'])]
class Assessment extends Model
{
    /** @use HasFactory<AssessmentFactory> */
    use HasFactory;

    protected $attributes = ['status' => 'draft'];

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['opens_at' => 'datetime', 'closes_at' => 'datetime', 'published_at' => 'datetime', 'question_ids' => 'array', 'question_snapshot' => 'array', 'shuffle_questions' => 'boolean', 'shuffle_options' => 'boolean', 'remediation_result' => 'array'];
    }
}
