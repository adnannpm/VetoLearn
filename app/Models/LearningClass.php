<?php

namespace App\Models;

use Database\Factories\LearningClassFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $teacher_id
 * @property string $name
 * @property string $grade_level
 * @property string $academic_year
 * @property string $semester
 * @property string|null $description
 * @property bool $is_active
 * @property string|null $join_code
 */
#[Fillable(['name', 'grade_level', 'academic_year', 'semester', 'description', 'is_active'])]
#[Hidden(['join_code'])]
class LearningClass extends Model
{
    /** @use HasFactory<LearningClassFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'enrollments', 'learning_class_id', 'student_id')->withTimestamps();
    }

    /** @return HasMany<Subject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
