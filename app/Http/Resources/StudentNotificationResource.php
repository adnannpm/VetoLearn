<?php

namespace App\Http\Resources;

use App\Models\StudentNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StudentNotification */
class StudentNotificationResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'target_id' => $this->target_id, 'title' => $this->title,
            'event_at' => $this->event_at->toIso8601String(), 'is_read' => $this->read_at !== null, 'read_at' => $this->read_at?->toIso8601String()];
    }
}
