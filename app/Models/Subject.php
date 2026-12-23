<?php

namespace App\Models;

use Database\Factories\SubjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $learning_class_id
 * @property string $name
 * @property string|null $description
 * @property string|null $learning_objectives
 */
#[Fillable(['name', 'description', 'learning_objectives'])]
class Subject extends Model
{
    /** @use HasFactory<SubjectFactory> */
    use HasFactory;

    /** @param Builder<Subject> $query */
    #[Scope]
    protected function forTeacher(Builder $query, int|string|null $teacherId): void
    {
        if ($teacherId === null) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->where(fn (Builder $subjects) => $subjects->where('subjects.assigned_teacher_id', $teacherId)
            ->orWhereHas('learningClass', fn (Builder $classes) => $classes->where('teacher_id', $teacherId)));
    }

    /** @return BelongsTo<User, $this> */
    public function assignedTeacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_teacher_id');
    }

    /** @return BelongsTo<LearningClass, $this> */
    public function learningClass(): BelongsTo
    {
        return $this->belongsTo(LearningClass::class);
    }
}
