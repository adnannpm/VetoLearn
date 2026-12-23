<?php

use App\Filament\Resources\Materials\Pages\ManageMaterials;
use App\Models\LearningClass;
use App\Models\Material;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('lists and downloads only available materials in the student’s active class', function () {
    Storage::fake('local')->put('materials/lesson.pdf', 'lesson');
    $student = User::factory()->create(['role' => 'student']);
    $class = LearningClass::factory()->create();
    $class->students()->attach($student);
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $published = Material::factory()->for($subject)->create(['status' => 'published', 'published_at' => now(), 'attachment_path' => 'materials/lesson.pdf']);
    $scheduled = Material::factory()->for($subject)->create(['status' => 'scheduled', 'published_at' => now()->addHour()]);
    $draft = Material::factory()->for($subject)->create(['attachment_path' => 'materials/lesson.pdf']);
    $other = Material::factory()->create(['status' => 'published', 'published_at' => now()]);
    $this->withToken($student->createToken('test', ['student'])->plainTextToken);

    $this->getJson("/api/v1/classes/{$class->id}/materials")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $published->id);
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/materials/{$published->id}")->assertOk()->assertJsonMissingPath('data.attachment_path');
    $this->app['auth']->forgetGuards();
    $this->get("/api/v1/materials/{$published->id}/download")->assertOk()->assertDownload();
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/materials/{$draft->id}/download")->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/materials/{$other->id}")->assertNotFound();
    $this->travel(61)->minutes();
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/materials/{$scheduled->id}")->assertOk();
});

it('creates a draft with sanitized content from the teacher panel', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $class = LearningClass::factory()->for($teacher, 'teacher')->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $this->actingAs($teacher);

    Livewire::test(ManageMaterials::class)->callAction('create', data: [
        'subject_id' => $subject->id,
        'title' => 'Aljabar Dasar',
        'body' => '<p>Materi guru</p><script>unexpected()</script>',
        'status' => 'draft',
        'position' => 0,
    ])->assertHasNoActionErrors();

    $record = Material::query()->sole();
    expect($record->body)->toBe('<p>Materi guru</p>')->and($record->published_at)->toBeNull();
});
