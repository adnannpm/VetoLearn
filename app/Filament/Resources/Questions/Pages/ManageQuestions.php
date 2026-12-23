<?php

namespace App\Filament\Resources\Questions\Pages;

use App\Filament\Resources\Materials\MaterialResource;
use App\Filament\Resources\Questions\QuestionResource;
use App\Models\Question;
use App\Services\QuestionData;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Validation\ValidationException;

class ManageQuestions extends ManageRecords
{
    protected static string $resource = QuestionResource::class;

    public function questionActionStatePath(): string
    {
        return (string) $this->getMountedActionSchema()?->getStatePath();
    }

    /** @return list<CreateAction> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->using(function (array $data): Question {
                $statePath = $this->questionActionStatePath();
                $subject = MaterialResource::teacherSubjects()->find($data['subject_id'] ?? null);
                if ($subject === null) {
                    throw ValidationException::withMessages([$statePath.'.subject_id' => 'Mata pelajaran aktif tidak tersedia.']);
                }
                $question = new Question([...QuestionData::validate($data, $statePath), 'subject_topic_id' => $data['subject_topic_id'] ?? null]);
                $question->subject()->associate($subject);
                $question->save();

                return $question;
            }),
        ];
    }
}
