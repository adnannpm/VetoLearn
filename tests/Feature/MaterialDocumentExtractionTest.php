<?php

use App\Jobs\ExtractMaterialDocument;
use App\Models\Material;
use App\Services\MaterialDocumentExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('preserves page references when extracting PDF text', function () {
    Queue::fake();
    $disk = Storage::fake('local');
    $path = 'materials/reference.pdf';
    $disk->put($path, 'placeholder');
    Process::fake(fn () => Process::result(output: "Pengenalan\f\fContoh\f"));
    $material = Material::factory()->create(['attachment_path' => $path]);

    (new ExtractMaterialDocument($material->id, $path))->handle(app(MaterialDocumentExtractor::class));

    expect($material->fresh()->document_chunks)->toBe([
        ['reference' => 'Halaman 1', 'text' => 'Pengenalan'],
        ['reference' => 'Halaman 3', 'text' => 'Contoh'],
    ]);
});

it('extracts presentation text with a slide reference and rejects stale jobs', function () {
    Queue::fake();
    $disk = Storage::fake('local');
    $disk->makeDirectory('materials');
    $path = 'materials/reference.pptx';
    $archive = new ZipArchive;
    expect($archive->open($disk->path($path), ZipArchive::CREATE))->toBeTrue();
    $archive->addFromString('ppt/slides/slide2.xml', '<p:sld xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:t>Operasi pecahan</a:t></p:sld>');
    $archive->close();
    $material = Material::factory()->create(['attachment_path' => $path]);
    Queue::assertPushed(ExtractMaterialDocument::class);

    (new ExtractMaterialDocument($material->id, 'materials/old.pptx'))->handle(app(MaterialDocumentExtractor::class));
    expect($material->fresh()->document_status)->toBe('pending');
    (new ExtractMaterialDocument($material->id, $path))->handle(app(MaterialDocumentExtractor::class));
    expect($material->fresh()->document_status)->toBe('ready')
        ->and($material->fresh()->document_chunks)->toBe([['reference' => 'Slide 2', 'text' => 'Operasi pecahan']]);
});

it('reports unsupported legacy files and missing files without claiming to read text', function (string $path, bool $exists, string $message) {
    Queue::fake();
    $disk = Storage::fake('local');
    if ($exists) {
        $disk->put($path, 'not extracted');
    }
    $material = Material::factory()->create(['attachment_path' => $path]);

    (new ExtractMaterialDocument($material->id, $path))->handle(app(MaterialDocumentExtractor::class));

    expect($material->fresh()->document_status)->toBe('failed')
        ->and($material->fresh()->document_error)->toBe($message)
        ->and($material->fresh()->document_chunks)->toBeNull();
})->with([
    ['materials/reference.ppt', true, 'Format PPT lama belum dapat diekstrak. Simpan sebagai PPTX.'],
    ['materials/absent.pdf', false, 'Lampiran tidak ditemukan.'],
]);
