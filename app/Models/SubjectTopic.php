<?php

namespace App\Models;

use Database\Factories\SubjectTopicFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $subject_id
 * @property string $name
 */
#[Fillable(['name', 'learning_objectives', 'position'])]
class SubjectTopic extends Model
{
    /** @use HasFactory<SubjectTopicFactory> */
    use HasFactory;

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
