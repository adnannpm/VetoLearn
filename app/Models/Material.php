<?php

namespace App\Models;

use App\Jobs\ExtractMaterialDocument;
use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $subject_id
 * @property int|null $subject_topic_id
 * @property string $title
 * @property string|null $description
 * @property string|null $topic
 * @property string|null $learning_objectives
 * @property string|null $body
 * @property string|null $source_url
 * @property string|null $attachment_path
 * @property string|null $document_status
 * @property string|null $document_error
 * @property list<array{reference: string, text: string}>|null $document_chunks
 * @property Carbon|null $published_at
 */
#[Fillable(['title', 'description', 'topic', 'subject_topic_id', 'learning_objectives', 'body', 'source_url', 'attachment_path', 'position', 'status', 'published_at'])]
#[Hidden(['attachment_path', 'document_status', 'document_error', 'document_chunks'])]
class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use HasFactory;

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    private const REVISION_FIELDS = ['title', 'description', 'topic', 'subject_topic_id', 'learning_objectives', 'body', 'source_url', 'attachment_path', 'position', 'status', 'published_at'];

    /** @return BelongsTo<SubjectTopic, $this> */
    public function subjectTopic(): BelongsTo
    {
        return $this->belongsTo(SubjectTopic::class);
    }

    /** @return HasMany<MaterialRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(MaterialRevision::class);
    }

    protected static function booted(): void
    {
        static::saving(function (Material $material): void {
            if ($material->isDirty('attachment_path')) {
                $material->document_status = $material->attachment_path === null ? null : 'pending';
                $material->document_error = null;
                $material->document_chunks = null;
            }
        });

        static::created(function (Material $material): void {
            $material->recordRevision($material->getAttributes());
            $material->queueExtraction();
        });

        static::updated(function (Material $material): void {
            if ($material->wasChanged(self::REVISION_FIELDS)) {
                if (! $material->revisions()->exists()) {
                    $material->recordRevision($material->getRawOriginal());
                }
                $material->recordRevision($material->getAttributes());
            }

            if ($material->wasChanged('attachment_path')) {
                $material->queueExtraction();
            }
        });
    }

    private function queueExtraction(): void
    {
        if ($this->attachment_path !== null) {
            ExtractMaterialDocument::dispatch($this->id, $this->attachment_path)->afterCommit();
        }
    }

    /** @param array<string, mixed> $attributes */
    private function recordRevision(array $attributes): void
    {
        $revision = new MaterialRevision;
        $revision->snapshot = array_intersect_key($attributes, array_flip(self::REVISION_FIELDS));
        $this->revisions()->save($revision);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'document_chunks' => 'array'];
    }
}
