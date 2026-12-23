<?php

use App\Filament\Resources\AcademicReferences\Pages\ManageAcademicReferences;
use App\Filament\Resources\LearningClasses\Pages\ManageLearningClasses;
use App\Models\AcademicReference;
use App\Models\LearningClass;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('lets only superadmins manage academic options and requires active references for new classes', function () {
    $admin = User::factory()->create(['role' => 'superadmin']);
    $teacher = User::factory()->create(['role' => 'teacher']);
    $this->actingAs($teacher)->get('/dashboard/academic-references')->assertForbidden();
    $this->actingAs($admin)->get('/dashboard/academic-references')->assertOk();
    foreach (['academic_year' => '2026/2027', 'semester' => 'Ganjil', 'grade_level' => '10'] as $kind => $label) {
        Livewire::test(ManageAcademicReferences::class)->callAction('create', data: ['kind' => $kind, 'label' => $label, 'is_active' => true])
            ->assertHasNoActionErrors();
    }
    $this->actingAs($teacher);
    $data = ['name' => 'Kelas A', 'grade_level' => '10', 'academic_year' => '2026/2027', 'semester' => 'Ganjil', 'is_active' => true];
    Livewire::test(ManageLearningClasses::class)->callAction('create', data: [...$data, 'grade_level' => 'Tidak ada'])
        ->assertHasActionErrors(['grade_level']);
    Livewire::test(ManageLearningClasses::class)->callAction('create', data: $data)->assertHasNoActionErrors();
    $class = LearningClass::query()->sole();
    AcademicReference::query()->where('kind', 'grade_level')->update(['is_active' => false]);
    Livewire::test(ManageLearningClasses::class)->callAction(TestAction::make('edit')->table($class), data: ['name' => 'Kelas A revisi'])
        ->assertHasNoActionErrors();
    expect($class->fresh()->grade_level)->toBe('10');
    Livewire::test(ManageLearningClasses::class)->callAction('create', data: $data)->assertHasActionErrors(['grade_level']);
});
