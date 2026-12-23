<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $assessment_id
 * @property int $student_id
 * @property int $number
 * @property string $status
 * @property Carbon $deadline_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $released_at
 * @property list<array<string,mixed>> $items
 * @property array<int,string> $answers
 * @property array<int,int|null>|null $item_scores
 * @property int|null $score
 * @property string|null $feedback
 * @property Carbon|null $reviewed_at
 * @property string|null $ai_status
 * @property string|null $ai_error
 * @property list<array{question_id: int, score: int, reason: string, feedback: string}>|null $ai_suggestions
 */
#[Hidden(['items', 'answers', 'item_scores', 'score', 'ai_status', 'ai_error', 'ai_suggestions'])]
class AssessmentAttempt extends Model
{
    /** @return BelongsTo<Assessment,$this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['deadline_at' => 'datetime', 'submitted_at' => 'datetime', 'released_at' => 'datetime', 'reviewed_at' => 'datetime', 'items' => 'array', 'answers' => 'array', 'item_scores' => 'array', 'ai_suggestions' => 'array'];
    }
}
