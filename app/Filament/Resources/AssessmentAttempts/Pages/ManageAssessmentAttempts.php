<?php

namespace App\Filament\Resources\AssessmentAttempts\Pages;

use App\Filament\Resources\AssessmentAttempts\AssessmentAttemptResource;
use App\Filament\Resources\Subjects\SubjectResource;
use App\Models\User;
use App\Services\GradebookExport;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageAssessmentAttempts extends ManageRecords
{
    protected static string $resource = AssessmentAttemptResource::class;

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportSubjectGrades')->label('Rekap nilai mata pelajaran')->schema([
                AssessmentAttemptResource::subjectPicker('subject_id')->required(),
            ])->action(function (array $data, GradebookExport $export): StreamedResponse {
                $teacher = Filament::auth()->user();
                abort_unless($teacher instanceof User, 403);
                $subject = SubjectResource::getEloquentQuery()->whereKey($data['subject_id'])->firstOrFail();

                return $export->downloadSubject($teacher, $subject);
            }),
        ];
    }
}
