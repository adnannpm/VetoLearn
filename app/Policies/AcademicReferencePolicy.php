<?php

namespace App\Policies;

use App\Models\AcademicReference;
use App\Models\User;

class AcademicReferencePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'superadmin';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, AcademicReference $record): bool
    {
        return $this->viewAny($user);
    }
}
