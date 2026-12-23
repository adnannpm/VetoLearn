<?php

namespace App\Http\Resources;

use App\Models\AssessmentAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AssessmentAttempt */
class AttemptResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'assessment_id' => $this->assessment_id, 'number' => $this->number, 'status' => $this->status,
            'deadline_at' => $this->deadline_at->toIso8601String(), 'submitted_at' => $this->submitted_at?->toIso8601String(),
            'questions' => array_map(fn (array $item): array => [
                'id' => $item['id'], 'prompt' => $item['prompt'], 'type' => $item['type'], 'weight' => $item['weight'],
                'options' => $item['type'] === 'true_false' ? ['true', 'false'] : $item['options'],
            ], $this->items),
            'answers' => array_map(fn (int $id, string $answer): array => ['question_id' => $id, 'answer' => $answer], array_keys($this->answers), array_values($this->answers)),
        ];
    }
}
