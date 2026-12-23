<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('issues a student token and revokes it on logout', function () {
    $student = User::factory()->create(['role' => 'student']);
    $token = $this->postJson('/api/v1/auth/login', ['email' => $student->email, 'password' => 'password', 'device_name' => 'Test'])->assertOk()->json('token');

    $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $student->id)->assertJsonMissingPath('data.password');
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/logout')->assertNoContent();
    $this->assertDatabaseCount('personal_access_tokens', 0);
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('denies student login for staff and inactive students', function (string $role, bool $active) {
    $user = User::factory()->create(['role' => $role, 'is_active' => $active]);

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Test'])->assertUnauthorized();
    $this->assertDatabaseCount('personal_access_tokens', 0);
})->with([['teacher', true], ['superadmin', true], ['student', false]]);

it('limits dashboard access to active staff', function (string $role, bool $active, bool $allowed) {
    $user = User::factory()->create(['role' => $role, 'is_active' => $active]);

    $this->actingAs($user)->get('/dashboard')->assertStatus($allowed ? 200 : 403);
})->with([['teacher', true, true], ['superadmin', true, true], ['student', true, false], ['teacher', false, false]]);
