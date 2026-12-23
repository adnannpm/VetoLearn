<?php

namespace App\Filament\Resources\Assessments\Pages;

use App\Filament\Resources\Assessments\AssessmentResource;
use App\Filament\Resources\Materials\MaterialResource;
use App\Models\Assessment;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Validation\ValidationException;

class ManageAssessments extends ManageRecords
{
    protected static string $resource = AssessmentResource::class;

    /** @return list<CreateAction> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->using(function (array $data): Assessment {
                $subject = MaterialResource::teacherSubjects()->find($data['subject_id'] ?? null);
                if ($subject === null) {
                    $path = $this->getMountedActionSchema()?->getStatePath();
                    throw ValidationException::withMessages([$path.'.subject_id' => 'Mata pelajaran aktif tidak tersedia.']);
                }
                $assessment = new Assessment($data);
                $assessment->subject()->associate($subject);
                $assessment->save();

                return $assessment;
            }),
        ];
    }
}
