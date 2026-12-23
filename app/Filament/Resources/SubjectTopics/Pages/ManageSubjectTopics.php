<?php

namespace App\Filament\Resources\SubjectTopics\Pages;

use App\Filament\Resources\Materials\MaterialResource;
use App\Filament\Resources\SubjectTopics\SubjectTopicResource;
use App\Models\SubjectTopic;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class ManageSubjectTopics extends ManageRecords
{
    protected static string $resource = SubjectTopicResource::class;

    /** @return list<CreateAction> */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->using(function (array $data): SubjectTopic {
            $path = $this->getMountedActionSchema()?->getStatePath();
            $subject = MaterialResource::teacherSubjects()->whereKey($data['subject_id'] ?? null)->first();
            if ($subject === null) {
                throw ValidationException::withMessages([$path.'.subject_id' => 'Mata pelajaran aktif tidak tersedia.']);
            }
            $topic = new SubjectTopic($data);
            $topic->subject()->associate($subject);
            try {
                $topic->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([$path.'.name' => 'Topik dengan nama tersebut sudah terdaftar.']);
            }

            return $topic;
        })];
    }
}
