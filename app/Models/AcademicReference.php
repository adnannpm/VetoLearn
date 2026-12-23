<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $kind
 * @property string $label
 * @property bool $is_active
 */
#[Fillable(['kind', 'label', 'is_active'])]
class AcademicReference extends Model
{
    /** @return array<string,string> */
    public static function kinds(): array
    {
        return ['academic_year' => 'Tahun ajaran', 'semester' => 'Semester', 'grade_level' => 'Jenjang'];
    }

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
