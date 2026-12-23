<?php

namespace App\Http\Resources;

use App\Models\AssessmentAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AssessmentAttempt */
class ReleasedGradeResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        return ['attempt_id' => $this->id, 'assessment_id' => $this->assessment_id,
            'number' => $this->number, 'score' => $this->score, 'max_score' => array_sum(array_column($this->items, 'weight')),
            'feedback' => $this->feedback, 'released_at' => $this->released_at?->toIso8601String()];
    }
}
