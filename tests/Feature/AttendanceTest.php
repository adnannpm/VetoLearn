<?php

use App\Filament\Resources\AttendanceSessions\Pages\ManageAttendanceSessions;
use App\Models\AttendanceSession;
use App\Models\LearningClass;
use App\Models\Subject;
use App\Models\User;
use App\Services\RecordAttendance;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('records attendance in bulk and exports the session from the teacher panel', function () {
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $students = User::factory()->count(2)->create(['role' => 'student']);
    $class->students()->attach($students->modelKeys());
    $this->actingAs($class->teacher);

    Livewire::test(ManageAttendanceSessions::class)->callAction('create', data: [
        'subject_id' => $subject->id, 'title' => 'Pertemuan pertama', 'session_date' => today()->toDateString(), 'meeting_number' => 1,
    ])->assertHasNoActionErrors();
    $session = AttendanceSession::query()->sole();
    Livewire::test(ManageAttendanceSessions::class)->callAction(TestAction::make('record')->table($session), data: [
        'students' => $students->modelKeys(), 'status' => 'present',
    ])->assertHasNoActionErrors();
    $this->assertDatabaseCount('attendance_records', 2);
    Livewire::test(ManageAttendanceSessions::class)->callAction(TestAction::make('export')->table($session))
        ->assertFileDownloaded('absensi-'.$session->id.'.csv');
});

it('records unique attendance with revision history without treating unrecorded students as absent', function () {
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $session = AttendanceSession::factory()->for($subject)->create();
    $students = User::factory()->count(3)->create(['role' => 'student']);
    [$student, $unrecorded, $outsider] = $students->all();
    $class->students()->attach([$student->id, $unrecorded->id]);
    $service = app(RecordAttendance::class);

    expect(fn () => $service->save($class->teacher, $session, [$student->id => 'present', $outsider->id => 'absent']))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('attendance_records', 0);
    $service->save($class->teacher, $session, [$student->id => 'present']);
    $service->save($class->teacher, $session, [$student->id => 'late']);
    $this->assertDatabaseCount('attendance_records', 1);
    $this->assertDatabaseCount('attendance_revisions', 2);

    $this->withToken($student->createToken('test', ['student'])->plainTextToken)->getJson('/api/v1/attendance')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'late');
    $this->app['auth']->forgetGuards();
    $this->withToken($unrecorded->createToken('test', ['student'])->plainTextToken)->getJson('/api/v1/attendance')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'unrecorded');
    $this->app['auth']->forgetGuards();
    $this->withToken($outsider->createToken('test', ['student'])->plainTextToken)->getJson('/api/v1/attendance')->assertOk()->assertJsonCount(0, 'data');
});
