<?php

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('restricts the account directory to superadmins and excludes privileged accounts', function () {
    $admin = User::factory()->create(['role' => 'superadmin', 'name' => 'Nama Admin Rahasia']);
    $teacher = User::factory()->create(['role' => 'teacher', 'name' => 'Nama Guru Terdaftar']);

    $this->actingAs($teacher)->get('/dashboard/users')->assertForbidden();
    $this->actingAs($admin)->get('/dashboard/users')->assertOk()
        ->assertSee($teacher->name)->assertDontSee($admin->email);
    expect($admin->can('update', $admin))->toBeFalse();
});

it('provisions the first superadmin from an existing account without changing its password', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $password = $user->password;

    $this->artisan('lms:provision-superadmin', ['email' => $user->email])->assertSuccessful();
    $this->artisan('lms:provision-superadmin', ['email' => $other->email])->assertFailed();

    expect($user->fresh()->role)->toBe('superadmin')
        ->and($user->fresh()->password)->toBe($password)
        ->and($other->fresh()->role)->toBeNull();
});

it('revokes outstanding student tokens when a superadmin deactivates the account', function () {
    $admin = User::factory()->create(['role' => 'superadmin']);
    $student = User::factory()->create(['role' => 'student']);
    $student->createToken('phone', ['student']);
    $this->actingAs($admin);

    Livewire::test(ManageUsers::class)
        ->callAction(TestAction::make('edit')->table($student), data: ['is_active' => false])
        ->assertHasNoActionErrors();

    expect($student->fresh()->is_active)->toBeFalse();
    $this->assertDatabaseCount('personal_access_tokens', 0);
});
