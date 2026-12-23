<?php

namespace App\Policies;

use App\Models\AttendanceSession;
use App\Models\User;

class AttendanceSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'teacher';
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, AttendanceSession $session): bool
    {
        return $this->viewAny($user) && $session->subject()->forTeacher($user->id)->exists();
    }
}
