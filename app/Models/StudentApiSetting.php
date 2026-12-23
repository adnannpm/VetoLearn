<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['id', 'login_per_minute', 'student_per_minute', 'join_per_minute'])]
class StudentApiSetting extends Model
{
    /** @return array{login_per_minute: int, student_per_minute: int, join_per_minute: int} */
    public static function limits(): array
    {
        $current = self::query()->find(1);

        return [
            'login_per_minute' => (int) ($current?->getAttribute('login_per_minute') ?? 5),
            'student_per_minute' => (int) ($current?->getAttribute('student_per_minute') ?? 60),
            'join_per_minute' => (int) ($current?->getAttribute('join_per_minute') ?? 10),
        ];
    }
}
