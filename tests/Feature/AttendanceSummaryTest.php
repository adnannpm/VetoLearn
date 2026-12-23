<?php

use App\Filament\Resources\AttendanceSessions\Pages\ManageAttendanceSessions;
use App\Models\AttendanceSession;
use App\Models\LearningClass;
use App\Models\Subject;
use App\Models\User;
use App\Services\AttendanceSummary;
use App\Services\RecordAttendance;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('exports an authorized period per student without counting sessions before enrollment', function () {
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $student = User::factory()->create(['role' => 'student', 'name' => 'Siswa Uji']);
    $class->students()->attach($student, ['created_at' => today()->subDays(2)]);
    foreach ([3, 2, 1] as $days) {
        $session = AttendanceSession::factory()->for($subject)->create(['session_date' => today()->subDays($days)]);
        if ($days === 1) {
            app(RecordAttendance::class)->save($class->teacher, $session, [$student->id => 'late']);
        }
    }
    $start = today()->subDays(5)->toDateString();
    $end = today()->toDateString();
    $summary = app(AttendanceSummary::class);
    expect(fn () => $summary->download(User::factory()->create(['role' => 'teacher']), $subject, $start, $end))->toThrow(AuthorizationException::class);
    $response = $summary->download($class->teacher, $subject, $start, $end);
    ob_start();
    ($response->getCallback())();
    $csv = ob_get_clean();
    expect($csv)->toContain('"Siswa Uji",2,0,1,0,0,0,1');
    $this->actingAs($class->teacher);
    Livewire::test(ManageAttendanceSessions::class)->callAction('periodCsv', data: ['subject_id' => $subject->id, 'from' => $start, 'until' => $end])
        ->assertFileDownloaded('rekap-absensi-'.$subject->id.'-'.$start.'-'.$end.'.csv');
});
