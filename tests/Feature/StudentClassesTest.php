<?php

use App\Filament\Resources\LearningClasses\Pages\ManageLearningClasses;
use App\Models\LearningClass;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('lets the owning teacher enroll an active student by exact email and view the roster', function () {
    $class = LearningClass::factory()->create();
    $student = User::factory()->create(['role' => 'student', 'name' => 'Siswa Terdaftar']);
    $inactive = User::factory()->create(['role' => 'student', 'is_active' => false]);
    $this->actingAs($class->teacher);
    $action = TestAction::make('enrollStudent')->table($class);
    Livewire::test(ManageLearningClasses::class)->callAction($action, data: ['email' => $inactive->email])->assertHasActionErrors(['email']);
    foreach ([1, 2] as $pass) {
        Livewire::test(ManageLearningClasses::class)->callAction($action, data: ['email' => $student->email])->assertHasNoActionErrors();
    }
    $this->assertDatabaseCount('enrollments', 1);
    Livewire::test(ManageLearningClasses::class)->mountAction(TestAction::make('roster')->table($class))
        ->assertMountedActionModalSee('Siswa Terdaftar');
    $this->actingAs(LearningClass::factory()->create()->teacher);
    Livewire::test(ManageLearningClasses::class)->assertCanNotSeeTableRecords([$class]);
});

it('joins an active class once and lists only enrolled active classes', function () {
    $student = User::factory()->create(['role' => 'student']);
    $class = LearningClass::factory()->create(['join_code' => 'ENROLL123456']);
    LearningClass::factory()->create(['join_code' => 'DISABLED1234', 'is_active' => false]);
    LearningClass::factory()->create();
    $this->withToken($student->createToken('test', ['student'])->plainTextToken);

    $this->postJson('/api/v1/classes/join', ['code' => 'DISABLED1234'])->assertUnprocessable();
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/classes/join', ['code' => 'enroll123456'])->assertCreated();
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/classes/join', ['code' => 'ENROLL123456'])->assertOk();
    $this->assertDatabaseCount('enrollments', 1);
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/classes')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $class->id)->assertJsonMissingPath('data.0.join_code');
});

it('allows class edits only for the active teacher who owns the class', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $class = LearningClass::factory()->for($teacher, 'teacher')->create();
    $other = User::factory()->create(['role' => 'teacher']);

    expect($teacher->can('update', $class))->toBeTrue()
        ->and($other->can('update', $class))->toBeFalse();
});

it('lists only the signed-in teacher’s classes in the panel', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    LearningClass::factory()->for($teacher, 'teacher')->create(['name' => 'Kelas Milik Guru Ini']);
    LearningClass::factory()->create(['name' => 'Kelas Guru Lain']);

    $this->actingAs($teacher)->get('/dashboard/learning-classes')->assertOk()
        ->assertSee('Kelas Milik Guru Ini')->assertDontSee('Kelas Guru Lain');
});
