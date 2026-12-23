<?php

use App\Filament\Resources\Materials\Pages\ManageMaterials;
use App\Models\LearningClass;
use App\Models\Material;
use App\Models\MaterialRevision;
use App\Models\Subject;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('keeps previous content and shows versions only in the owning teacher panel', function () {
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $material = Material::factory()->for($subject)->create(['body' => '<p>Isi awal</p>']);
    $this->actingAs($class->teacher);
    Livewire::test(ManageMaterials::class)->callAction(TestAction::make('edit')->table($material), data: ['body' => '<p>Isi baru</p>'])
        ->assertHasNoActionErrors();
    $revisions = MaterialRevision::query()->where('material_id', $material->id)->orderBy('id')->get();
    expect($revisions->count())->toBe(2)->and($revisions[0]->snapshot['body'])->toBe('<p>Isi awal</p>')
        ->and($revisions[1]->snapshot['body'])->toBe('<p>Isi baru</p>');
    Livewire::test(ManageMaterials::class)->mountAction(TestAction::make('history')->table($material->fresh()))
        ->assertMountedActionModalSee('Isi awal')->assertMountedActionModalSee('Isi baru');
});
