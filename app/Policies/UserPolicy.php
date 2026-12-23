<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_active && $actor->role === 'superadmin';
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, User $account): bool
    {
        return $this->viewAny($actor) && in_array($account->role, ['teacher', 'student', null], true);
    }
}
