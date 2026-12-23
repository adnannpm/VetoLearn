<?php

use App\Filament\Resources\AssessmentAttempts\Pages\ManageAssessmentAttempts;
use App\Filament\Resources\Assessments\Pages\ManageAssessments;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\LearningClass;
use App\Models\Subject;
use App\Models\User;
use App\Services\AssessmentAnalytics;
use App\Services\GradebookExport;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('exports only released grades for the owning teacher and neutralizes spreadsheet formulas', function () {
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $assessment = Assessment::factory()->for($subject)->create(['status' => 'published', 'question_snapshot' => [['id' => 1, 'prompt' => 'Soal pertama', 'weight' => 5]]]);
    $student = User::factory()->create(['role' => 'student', 'name' => '=1+1']);
    $class->students()->attach($student);
    foreach ([1 => 'reviewed', 2 => 'released'] as $number => $status) {
        (new AssessmentAttempt)->forceFill([
            'assessment_id' => $assessment->id, 'student_id' => $student->id, 'number' => $number,
            'status' => $status, 'score' => $number, 'released_at' => $status === 'released' ? now() : null,
            'submitted_at' => now(), 'deadline_at' => now()->addHour(), 'items' => [['id' => 1, 'weight' => 5, 'type' => 'true_false']], 'answers' => [], 'item_scores' => [1 => $number],
        ])->save();
    }
    $export = app(GradebookExport::class);
    expect(fn () => $export->download(User::factory()->create(['role' => 'teacher']), $assessment))->toThrow(AuthorizationException::class);
    $output = $export->download($class->teacher, $assessment)->getCallback();
    ob_start();
    $output();
    $csv = ob_get_clean();
    expect($csv)->toContain("'=1+1,2,2,5")->not->toContain("'=1+1,1,1,5");

    $analytics = app(AssessmentAnalytics::class)->summarize($class->teacher, $assessment);
    expect($analytics['count'])->toBe(1)->and($analytics['average'])->toBe(40.0)
        ->and($analytics['distribution'])->toBe(['0–49' => 1, '50–69' => 0, '70–84' => 0, '85–100' => 0])
        ->and($analytics['items'][1]['full_credit'])->toBe(0)->and($analytics['items'][1]['average'])->toBe(40.0);
    $second = Assessment::factory()->for($subject)->create(['title' => 'Asesmen kedua']);
    $outside = Assessment::factory()->create(['title' => 'Asesmen kelas lain']);
    foreach ([$second, $outside] as $record) {
        (new AssessmentAttempt)->forceFill([
            'assessment_id' => $record->id, 'student_id' => $student->id, 'number' => 1, 'status' => 'released', 'score' => 1,
            'released_at' => now(), 'deadline_at' => now(), 'items' => [['id' => 1, 'weight' => 5, 'type' => 'true_false']], 'answers' => [],
        ])->save();
    }
    $download = $export->downloadSubject($class->teacher, $subject);
    ob_start();
    ($download->getCallback())();
    expect(ob_get_clean())->toContain('Asesmen kedua')->not->toContain('Asesmen kelas lain');
    $this->actingAs($class->teacher);
    Livewire::test(ManageAssessmentAttempts::class)->callAction('exportSubjectGrades', data: ['subject_id' => $subject->id])
        ->assertFileDownloaded('nilai-mapel-'.$subject->id.'.csv');
    Livewire::test(ManageAssessments::class)->callAction(TestAction::make('exportGrades')->table($assessment))
        ->assertFileDownloaded('nilai-asesmen-'.$assessment->id.'.csv');
    Livewire::test(ManageAssessments::class)->mountAction(TestAction::make('analytics')->table($assessment))
        ->assertMountedActionModalSee('Distribusi nilai')->assertMountedActionModalSee('Soal pertama');
});
