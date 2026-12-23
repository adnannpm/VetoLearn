<?php

namespace App\Policies;

use App\Models\SubjectTopic;
use App\Models\User;

class SubjectTopicPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'teacher';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, SubjectTopic $topic): bool
    {
        return $this->viewAny($user) && $topic->subject()->forTeacher($user->id)->exists();
    }
}
