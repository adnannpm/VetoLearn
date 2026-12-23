<?php

use App\Filament\Resources\Assessments\Pages\ManageAssessments;
use App\Jobs\GenerateAssessmentRemediation;
use App\Models\AiSetting;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\LearningClass;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('only sends cohort aggregates when at least five distinct students have released grades', function (int $cohort) {
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $item = ['id' => 11, 'prompt' => 'Pecahan senilai', 'weight' => 5];
    $assessment = Assessment::factory()->for($subject)->create(['status' => 'published', 'question_snapshot' => [$item]]);
    foreach (User::factory()->count($cohort)->create(['role' => 'student']) as $student) {
        (new AssessmentAttempt)->forceFill([
            'assessment_id' => $assessment->id, 'student_id' => $student->id, 'number' => 1, 'status' => 'released',
            'score' => 2, 'submitted_at' => now(), 'released_at' => now(), 'deadline_at' => now()->addHour(),
            'items' => [$item], 'answers' => [11 => 'ISI JAWABAN PRIVAT'], 'item_scores' => [11 => 2],
        ])->save();
    }
    Queue::fake();
    $this->actingAs($class->teacher);
    Livewire::test(ManageAssessments::class)->callAction(TestAction::make('requestRemediation')->table($assessment))
        ->assertHasNoActionErrors();
    Queue::assertPushed(GenerateAssessmentRemediation::class, fn (GenerateAssessmentRemediation $job): bool => $job->assessmentId === $assessment->id);
    AiSetting::query()->create(['id' => 1, 'model' => 'test', 'api_key' => 'fake', 'is_active' => true]);
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/chat/completions' => Http::response([
        'choices' => [['message' => ['content' => '{"remedial":"Gunakan gambar pecahan.","enrichment":"Bandingkan beberapa representasi."}']]],
    ])]);

    app()->call([new GenerateAssessmentRemediation($assessment->id, $class->teacher_id), 'handle']);

    if ($cohort < 5) {
        Http::assertNothingSent();
        expect($assessment->fresh()->remediation_status)->toBe('failed');
    } else {
        Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][1]['content'], 'Pecahan senilai')
            && ! str_contains($request['messages'][1]['content'], 'ISI JAWABAN PRIVAT') && ! str_contains($request['messages'][1]['content'], 'student_id'));
        expect($assessment->fresh()->remediation_status)->toBe('ready')->and($assessment->fresh()->remediation_result['student_count'])->toBe(5);
        Livewire::test(ManageAssessments::class)->mountAction(TestAction::make('analytics')->table($assessment->fresh()))
            ->assertMountedActionModalSee('Gunakan gambar pecahan.');
    }
})->with([4, 5]);
