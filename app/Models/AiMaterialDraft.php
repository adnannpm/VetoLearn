<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $teacher_id
 * @property int $subject_id
 * @property int|null $reference_material_id
 * @property int|null $material_id
 * @property string $topic
 * @property string|null $objectives
 * @property string|null $instructions
 * @property string $language
 * @property string $format
 * @property string $status
 * @property string|null $error
 */
#[Fillable(['teacher_id', 'subject_id', 'reference_material_id', 'topic', 'objectives', 'instructions', 'language', 'format'])]
class AiMaterialDraft extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['references' => 'array'];
    }
}
