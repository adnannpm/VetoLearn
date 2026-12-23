<?php

namespace App\Policies;

use App\Models\AssessmentAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AssessmentAttemptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'teacher';
    }

    public function update(User $user, AssessmentAttempt $attempt): bool
    {
        return $this->viewAny($user) && $attempt->status !== 'in_progress'
            && $attempt->assessment()->whereHas('subject', fn (Builder $subjects) => $subjects->forTeacher($user->id))->exists();
    }
}
