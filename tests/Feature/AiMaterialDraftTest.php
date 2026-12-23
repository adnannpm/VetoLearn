<?php

use App\Filament\Resources\Materials\Pages\ManageMaterials;
use App\Jobs\GenerateAiMaterialDraft;
use App\Models\AiMaterialDraft;
use App\Models\AiSetting;
use App\Models\LearningClass;
use App\Models\Material;
use App\Models\Subject;
use App\Models\User;
use App\Services\AiLearningEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('queues generation from teacher instructions alone and shows its status', function () {
    Queue::fake();
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $this->actingAs($class->teacher);
    Livewire::test(ManageMaterials::class)->callAction('generateWithoutAttachment', data: [
        'subject_id' => $subject->id, 'topic' => 'Pecahan', 'instructions' => 'Gunakan contoh resep', 'language' => 'id', 'format' => 'summary',
    ])->assertHasNoActionErrors();
    $run = AiMaterialDraft::query()->sole();
    expect($run->reference_material_id)->toBeNull()->and($run->instructions)->toBe('Gunakan contoh resep');
    Queue::assertPushed(GenerateAiMaterialDraft::class, fn (GenerateAiMaterialDraft $job): bool => $job->runId === $run->id);
    Livewire::test(ManageMaterials::class)->mountAction('aiDraftHistory')->assertMountedActionModalSee('Pecahan');
    AiSetting::query()->create(['id' => 1, 'model' => 'test', 'api_key' => 'fake', 'is_active' => true]);
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/chat/completions' => Http::response([
        'choices' => [['message' => ['content' => '{"title":"Draf pecahan","body":"Contoh dari resep."}']]],
    ])]);
    (new GenerateAiMaterialDraft($run->id))->handle(app(AiLearningEngine::class));
    Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][1]['content'], 'Gunakan contoh resep')
        && str_contains($request['messages'][1]['content'], '"untrusted_document_excerpts":[]'));
    expect($run->fresh()->status)->toBe('ready');
    $this->assertDatabaseHas('materials', ['title' => 'Draf pecahan', 'status' => 'draft']);
});

it('uses authorized document excerpts and writes an unpublished draft only once', function () {
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/chat/completions' => Http::response([
        'choices' => [['message' => ['content' => json_encode(['title' => 'Pecahan', 'body' => "Definisi\nContoh\nLatihan"], JSON_THROW_ON_ERROR)]]],
    ])]);
    AiSetting::query()->create(['id' => 1, 'model' => 'test', 'api_key' => 'secret', 'is_active' => true]);
    $teacher = User::factory()->create(['role' => 'teacher']);
    $class = LearningClass::factory()->for($teacher, 'teacher')->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $reference = Material::factory()->for($subject)->create();
    $reference->forceFill(['document_status' => 'ready', 'document_chunks' => [['reference' => 'Halaman 2', 'text' => 'pecahan senilai']]])->save();
    $run = AiMaterialDraft::query()->create(['teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'reference_material_id' => $reference->id, 'topic' => 'Pecahan', 'language' => 'id', 'format' => 'summary']);

    dispatch_sync(new GenerateAiMaterialDraft($run->id));
    dispatch_sync(new GenerateAiMaterialDraft($run->id));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => str_contains($request['messages'][1]['content'], 'pecahan senilai'));
    expect($run->fresh()->status)->toBe('ready');
    $this->assertDatabaseHas('materials', ['id' => $run->fresh()->material_id, 'status' => 'draft', 'published_at' => null]);
});

it('does not send an out-of-class reference to the provider', function () {
    Http::fake();
    $teacher = User::factory()->create(['role' => 'teacher']);
    $subject = Subject::factory()->for(LearningClass::factory()->for($teacher, 'teacher'), 'learningClass')->create();
    $reference = Material::factory()->create();
    $run = AiMaterialDraft::query()->create(['teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'reference_material_id' => $reference->id, 'topic' => 'Pecahan', 'language' => 'id', 'format' => 'summary']);

    dispatch_sync(new GenerateAiMaterialDraft($run->id));

    Http::assertNothingSent();
    expect($run->fresh()->status)->toBe('failed')->and($run->fresh()->material_id)->toBeNull();
});
