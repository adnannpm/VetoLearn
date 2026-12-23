<?php

namespace App\Policies;

use App\Models\AiQuestionBatch;
use App\Models\User;

class AiQuestionBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'teacher';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, AiQuestionBatch $batch): bool
    {
        return $this->viewAny($user) && $batch->teacher_id === $user->id &&
            $batch->subject()->forTeacher($user->id)->whereRelation('learningClass', 'is_active', true)->exists();
    }
}
