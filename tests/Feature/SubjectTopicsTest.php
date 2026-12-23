<?php

use App\Filament\Resources\Materials\Pages\ManageMaterials;
use App\Filament\Resources\Questions\Pages\ManageQuestions;
use App\Filament\Resources\SubjectTopics\Pages\ManageSubjectTopics;
use App\Models\LearningClass;
use App\Models\Subject;
use App\Models\SubjectTopic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('maintains ordered topics and learning objectives only within the teacher’s subjects', function () {
    $class = LearningClass::factory()->create();
    $subject = Subject::factory()->for($class, 'learningClass')->create();
    $outside = SubjectTopic::factory()->create(['name' => 'Topik privat guru lain']);
    $this->actingAs($class->teacher);
    $data = ['subject_id' => $subject->id, 'name' => 'Pecahan', 'position' => 2, 'learning_objectives' => 'Membandingkan pecahan'];
    Livewire::test(ManageSubjectTopics::class)->callAction('create', data: [...$data, 'subject_id' => $outside->subject_id])
        ->assertHasActionErrors(['subject_id']);
    Livewire::test(ManageSubjectTopics::class)->callAction('create', data: $data)->assertHasNoActionErrors();
    Livewire::test(ManageSubjectTopics::class)->callAction('create', data: $data)->assertHasActionErrors(['name']);
    $this->assertDatabaseHas('subject_topics', $data);
    $this->get('/dashboard/subject-topics')->assertOk()->assertSee('Pecahan')->assertDontSee($outside->name);
    expect($class->teacher->can('update', $outside))->toBeFalse();

    $topic = SubjectTopic::query()->where('subject_id', $subject->id)->sole();
    $material = ['subject_id' => $subject->id, 'title' => 'Contoh pecahan', 'position' => 0, 'status' => 'draft'];
    Livewire::test(ManageMaterials::class)->callAction('create', data: [...$material, 'subject_topic_id' => $outside->id])
        ->assertHasActionErrors(['subject_topic_id']);
    Livewire::test(ManageMaterials::class)->callAction('create', data: [...$material, 'subject_topic_id' => $topic->id])
        ->assertHasNoActionErrors();
    $this->assertDatabaseHas('materials', ['title' => 'Contoh pecahan', 'subject_topic_id' => $topic->id]);
    $question = ['subject_id' => $subject->id, 'type' => 'true_false', 'prompt' => 'Pecahannya setara?', 'difficulty' => 'easy', 'weight' => 1, 'answer_key' => 'true'];
    Livewire::test(ManageQuestions::class)->callAction('create', data: [...$question, 'subject_topic_id' => $outside->id])
        ->assertHasActionErrors(['subject_topic_id']);
    Livewire::test(ManageQuestions::class)->callAction('create', data: [...$question, 'subject_topic_id' => $topic->id])
        ->assertHasNoActionErrors();
    $this->assertDatabaseHas('questions', ['prompt' => 'Pecahannya setara?', 'subject_topic_id' => $topic->id]);
});
