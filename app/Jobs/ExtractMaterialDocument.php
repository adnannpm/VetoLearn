<?php

namespace App\Jobs;

use App\Models\Material;
use App\Services\DocumentExtractionException;
use App\Services\MaterialDocumentExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

class ExtractMaterialDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 45;

    public int $backoff = 15;

    public function __construct(public int $materialId, public string $path) {}

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('material-document:'.$this->materialId))->releaseAfter(15)->expireAfter(60)];
    }

    public function handle(MaterialDocumentExtractor $extractor): void
    {
        if ($this->current()->whereIn('document_status', ['pending', 'processing'])->update(['document_status' => 'processing']) === 0
            && ! $this->current()->where('document_status', 'processing')->exists()) {
            return;
        }

        try {
            $chunks = $extractor->extract($this->path);
        } catch (DocumentExtractionException $error) {
            $this->current()->update(['document_status' => 'failed', 'document_error' => $error->getMessage()]);

            return;
        }

        $this->current()->update([
            'document_status' => 'ready',
            'document_chunks' => json_encode($chunks, JSON_THROW_ON_ERROR),
            'document_error' => null,
        ]);
    }

    public function failed(?Throwable $error): void
    {
        $this->current()->whereIn('document_status', ['pending', 'processing'])->update([
            'document_status' => 'failed',
            'document_error' => 'Proses ekstraksi terhenti. Coba unggah ulang lampiran.',
        ]);
    }

    /** @return Builder<Material> */
    private function current(): Builder
    {
        return Material::query()->whereKey($this->materialId)->where('attachment_path', $this->path);
    }
}
