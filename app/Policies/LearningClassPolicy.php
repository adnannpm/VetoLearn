<?php

namespace App\Policies;

use App\Models\LearningClass;
use App\Models\User;

class LearningClassPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'teacher';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, LearningClass $class): bool
    {
        return $this->update($user, $class);
    }

    public function update(User $user, LearningClass $class): bool
    {
        return $this->viewAny($user) && $class->teacher_id === $user->id;
    }
}
