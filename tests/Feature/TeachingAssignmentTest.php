<?php

use App\Filament\Resources\Subjects\Pages\ManageSubjects;
use App\Models\LearningClass;
use App\Models\Material;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('lets a class owner delegate one subject without granting access to other subjects', function () {
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $other = Subject::factory()->for($class, 'learningClass')->create();
    $teacher = User::factory()->create(['role' => 'teacher']);
    $allowed = Material::factory()->for($subject)->create(['title' => 'Materi Ditugaskan']);
    $denied = Material::factory()->for($other)->create(['title' => 'Materi Tidak Ditugaskan']);
    $action = TestAction::make('assignTeacher')->table($subject);
    $this->actingAs($class->teacher);
    Livewire::test(ManageSubjects::class)->callAction($action, data: ['email' => $teacher->email])->assertHasNoActionErrors();

    $this->actingAs($teacher)->get('/dashboard/materials')->assertOk()->assertSee($allowed->title)->assertDontSee($denied->title);
    expect($teacher->can('update', $allowed))->toBeTrue()->and($teacher->can('update', $denied))->toBeFalse();
    Livewire::test(ManageSubjects::class)->assertActionHidden($action);

    $this->actingAs($class->teacher);
    Livewire::test(ManageSubjects::class)->callAction($action, data: ['email' => null])->assertHasNoActionErrors();
    expect($teacher->can('update', $allowed))->toBeFalse();
});
