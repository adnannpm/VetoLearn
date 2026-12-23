<?php

use App\Models\LearningClass;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('lists subjects only for an enrolled active class', function () {
    $student = User::factory()->create(['role' => 'student']);
    $class = LearningClass::factory()->create();
    $class->students()->attach($student);
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $other = Subject::factory()->create();
    $archived = LearningClass::factory()->create(['is_active' => false]);
    $archived->students()->attach($student);
    $this->withToken($student->createToken('test', ['student'])->plainTextToken);

    $this->getJson("/api/v1/classes/{$class->id}/subjects")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $subject->id);
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/classes/{$other->learning_class_id}/subjects")->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/classes/{$archived->id}/subjects")->assertNotFound();
});

it('only shows a teacher subjects belonging to their classes', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $class = LearningClass::factory()->for($teacher, 'teacher')->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create(['name' => 'Bahasa Indonesia']);
    $other = Subject::factory()->create(['name' => 'Geografi Lintas Kelas']);

    $this->actingAs($teacher)->get('/dashboard/subjects')->assertOk()
        ->assertSee($subject->name)->assertDontSee($other->name);
    expect($teacher->can('update', $subject))->toBeTrue()
        ->and($teacher->can('update', $other))->toBeFalse();
});
