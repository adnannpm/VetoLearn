<?php

namespace App\Http\Resources;

use App\Models\Assessment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Assessment */
class AssessmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'subject_id' => $this->subject_id, 'title' => $this->title, 'type' => $this->type,
            'instructions' => $this->instructions, 'opens_at' => $this->opens_at->toIso8601String(), 'closes_at' => $this->closes_at->toIso8601String(),
            'duration_minutes' => $this->duration_minutes, 'max_attempts' => $this->max_attempts];
    }
}
