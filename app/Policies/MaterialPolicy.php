<?php

namespace App\Policies;

use App\Models\Material;
use App\Models\User;

class MaterialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'teacher';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Material $material): bool
    {
        return $this->update($user, $material);
    }

    public function update(User $user, Material $material): bool
    {
        return $this->viewAny($user) && $material->subject()
            ->forTeacher($user->id)->exists();
    }
}
