<?php

namespace App\Policies;

use App\Models\User;

class AdministrativeAuditPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'superadmin';
    }
}
