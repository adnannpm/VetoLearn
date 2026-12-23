<?php

namespace App\Filament\Resources\Subjects\Pages;

use App\Filament\Resources\Subjects\SubjectResource;
use App\Models\LearningClass;
use App\Models\Subject;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Validation\ValidationException;

class ManageSubjects extends ManageRecords
{
    protected static string $resource = SubjectResource::class;

    public function subjectActionStatePath(): string
    {
        return (string) $this->getMountedActionSchema()?->getStatePath();
    }

    /** @return list<CreateAction> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->using(function (array $data): Subject {
                $class = LearningClass::query()->where('teacher_id', Filament::auth()->id())
                    ->where('is_active', true)->find($data['learning_class_id']);
                if ($class === null) {
                    throw ValidationException::withMessages(['learning_class_id' => 'Kelas aktif tidak tersedia.']);
                }
                $subject = new Subject($data);
                $subject->learningClass()->associate($class);
                $subject->save();

                return $subject;
            }),
        ];
    }
}
