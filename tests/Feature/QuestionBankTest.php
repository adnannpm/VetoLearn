<?php

use App\Filament\Resources\Questions\Pages\ManageQuestions;
use App\Models\LearningClass;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('saves an objective question only when its answer is a valid unique option', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $subject = Subject::factory()->for(LearningClass::factory()->for($teacher, 'teacher'), 'learningClass')->create();
    $this->actingAs($teacher);
    $data = ['subject_id' => $subject->id, 'type' => 'multiple_choice', 'prompt' => 'Hasil 2 + 2?', 'difficulty' => 'easy', 'weight' => 2, 'options' => ['3', '4'], 'answer_key' => '5'];

    Livewire::test(ManageQuestions::class)->callAction('create', data: $data)->assertHasActionErrors(['answer_key']);
    Livewire::test(ManageQuestions::class)->callAction('create', data: [...$data, 'options' => ['4', '4'], 'answer_key' => '4'])->assertHasActionErrors(['options']);
    Livewire::test(ManageQuestions::class)->callAction('create', data: [...$data, 'answer_key' => '4'])->assertHasNoActionErrors();

    $question = Question::query()->sole();
    expect($question->answer_key)->toBe('4')->and($question->options)->toBe(['3', '4']);
});

it('does not list or authorize questions from another teacher', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $subject = Subject::factory()->for(LearningClass::factory()->for($teacher, 'teacher'), 'learningClass')->create();
    Question::factory()->for($subject)->create(['prompt' => 'Soal milik sendiri']);
    $other = Question::factory()->create(['prompt' => 'Soal kelas lain']);

    $this->actingAs($teacher)->get('/dashboard/questions')->assertOk()->assertSee('Soal milik sendiri')->assertDontSee($other->prompt);
    expect($teacher->can('update', $other))->toBeFalse();
});
