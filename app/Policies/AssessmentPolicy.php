<?php

namespace App\Policies;

use App\Models\Assessment;
use App\Models\User;

class AssessmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'teacher';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Assessment $record): bool
    {
        return $record->status === 'draft' && $this->manage($user, $record);
    }

    public function manage(User $user, Assessment $record): bool
    {
        return $this->viewAny($user) && $record->subject()
            ->forTeacher($user->id)->exists();
    }
}
