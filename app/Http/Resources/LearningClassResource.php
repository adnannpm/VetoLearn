<?php

namespace App\Http\Resources;

use App\Models\LearningClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LearningClass */
class LearningClassResource extends JsonResource
{
    /** @return array{id: int, name: string, grade_level: string, academic_year: string, semester: string, description: string|null} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'grade_level' => $this->grade_level,
            'academic_year' => $this->academic_year,
            'semester' => $this->semester,
            'description' => $this->description,
        ];
    }
}
