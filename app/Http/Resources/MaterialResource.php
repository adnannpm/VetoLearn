<?php

namespace App\Http\Resources;

use App\Models\Material;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/** @mixin Material */
class MaterialResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject_id' => $this->subject_id,
            'title' => $this->title,
            'description' => $this->description,
            'topic' => $this->topic,
            'learning_objectives' => $this->learning_objectives,
            'body' => $this->when($request->routeIs('api.v1.materials.show'), fn () => $this->body === null ? null : app(HtmlSanitizerInterface::class)->sanitize($this->body)),
            'source_url' => $this->source_url,
            'has_attachment' => $this->attachment_path !== null,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
