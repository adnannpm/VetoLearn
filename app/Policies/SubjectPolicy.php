<?php

namespace App\Policies;

use App\Models\Subject;
use App\Models\User;

class SubjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'teacher';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Subject $subject): bool
    {
        return $this->viewAny($user) && Subject::query()->whereKey($subject->id)->forTeacher($user->id)->exists();
    }

    public function assignTeacher(User $user, Subject $subject): bool
    {
        return $this->viewAny($user) && $subject->learningClass()->where('teacher_id', $user->id)->exists();
    }
}
