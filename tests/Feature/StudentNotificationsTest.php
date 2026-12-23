<?php

use App\Models\Assessment;
use App\Models\LearningClass;
use App\Models\Material;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('syncs due class notices once, and lets only their recipient mark them read', function () {
    $student = User::factory()->create(['role' => 'student']);
    $other = User::factory()->create(['role' => 'student']);
    $class = LearningClass::factory()->create();
    $class->students()->attach($student);
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    Material::factory()->for($subject)->create(['status' => 'scheduled', 'published_at' => now()->addHour()]);
    $material = Material::factory()->for($subject)->create(['status' => 'published', 'published_at' => now()]);
    Assessment::factory()->for($subject)->create(['status' => 'published', 'published_at' => now(), 'closes_at' => now()->addHours(3)]);
    $this->artisan('lms:sync-notifications')->assertSuccessful();
    $this->artisan('lms:sync-notifications')->assertSuccessful();
    $this->assertDatabaseCount('student_notifications', 3);

    $studentToken = $student->createToken('test', ['student'])->plainTextToken;
    $listing = $this->withToken($studentToken)->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(3, 'data')->json('data');
    $notice = collect($listing)->firstWhere('kind', 'material_published');
    expect($notice['target_id'])->toBe($material->id);
    $path = '/api/v1/notifications/'.$notice['id'].'/read';
    $this->app['auth']->forgetGuards();
    $this->withToken($other->createToken('test', ['student'])->plainTextToken)->patchJson($path)->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)->patchJson($path)->assertOk()->assertJsonPath('data.is_read', true);
    $this->app['auth']->forgetGuards();
    $this->patchJson($path)->assertOk()->assertJsonPath('data.is_read', true);
});
