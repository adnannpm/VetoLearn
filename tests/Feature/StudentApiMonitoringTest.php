<?php

use App\Filament\Pages\StudentApiMonitoring;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('enforces a configured login limit and records the administrative change', function () {
    $admin = User::factory()->create(['role' => 'superadmin']);
    $this->actingAs($admin);
    Livewire::test(StudentApiMonitoring::class)->callAction('configureLimits', data: [
        'login_per_minute' => 1, 'student_per_minute' => 60, 'join_per_minute' => 10,
    ])->assertHasNoActionErrors();
    $this->assertDatabaseHas('administrative_audits', ['event' => 'api.limits_updated', 'actor_id' => $admin->id]);
    $this->postJson('/api/v1/auth/login')->assertUnprocessable();
    $this->postJson('/api/v1/auth/login')->assertTooManyRequests();
    $this->assertDatabaseHas('student_api_metrics', ['route' => 'api.v1.auth.login', 'status' => 429, 'requests' => 1]);
});

it('counts actual API response statuses by route without logging request data', function () {
    $student = User::factory()->create(['role' => 'student']);
    $this->getJson('/api/v1/me?private=never-store-this')->assertUnauthorized();
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->withToken($student->createToken('test', ['student'])->plainTextToken)->getJson('/api/v1/me')->assertOk();
    $this->postJson('/api/v1/auth/login', ['password' => 'never-store-this'])->assertUnprocessable();

    $this->assertDatabaseHas('student_api_metrics', ['route' => 'api.v1.me', 'status' => 401, 'requests' => 2]);
    $this->assertDatabaseHas('student_api_metrics', ['route' => 'api.v1.me', 'status' => 200, 'requests' => 1]);
    $this->assertDatabaseHas('student_api_metrics', ['route' => 'api.v1.auth.login', 'status' => 422, 'requests' => 1]);
    expect(DB::table('student_api_metrics')->get()->toJson())->not->toContain('never-store-this')->not->toContain($student->email);
});

it('restricts the report to active superadmins and prunes expired aggregate records', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $admin = User::factory()->create(['role' => 'superadmin']);
    DB::table('student_api_metrics')->insert(['day' => today()->subDays(30)->toDateString(), 'route' => 'api.v1.me', 'status' => 200, 'requests' => 10]);
    $this->actingAs($teacher)->get('/dashboard/student-api-monitoring')->assertForbidden();
    $this->actingAs($admin)->get('/dashboard/student-api-monitoring')->assertOk()->assertSee('Respons 4xx');
    $this->artisan('lms:prune-api-metrics')->assertSuccessful();
    $this->assertDatabaseCount('student_api_metrics', 0);
});
