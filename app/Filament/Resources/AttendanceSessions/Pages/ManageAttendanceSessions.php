<?php

namespace App\Filament\Resources\AttendanceSessions\Pages;

use App\Filament\Resources\AttendanceSessions\AttendanceSessionResource;
use App\Filament\Resources\Materials\MaterialResource;
use App\Filament\Resources\Subjects\SubjectResource;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\AttendanceSummary;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageAttendanceSessions extends ManageRecords
{
    protected static string $resource = AttendanceSessionResource::class;

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('periodCsv')->label('Rekap absensi CSV')->schema([
                Select::make('subject_id')->label('Mata pelajaran')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => SubjectResource::getEloquentQuery()->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn (mixed $value): ?string => SubjectResource::getEloquentQuery()->whereKey(is_scalar($value) ? (string) $value : null)->first()?->name),
                DatePicker::make('from')->label('Dari')->required()->default(today()->startOfMonth()),
                DatePicker::make('until')->label('Sampai')->required()->afterOrEqual('from')->maxDate(today())->default(today()),
            ])->action(function (array $data, AttendanceSummary $summary): StreamedResponse {
                $teacher = Filament::auth()->user();
                abort_unless($teacher instanceof User, 403);
                $subject = SubjectResource::getEloquentQuery()->whereKey($data['subject_id'])->firstOrFail();
                try {
                    return $summary->download($teacher, $subject, $data['from'], $data['until']);
                } catch (ValidationException $error) {
                    $path = $this->getMountedActionSchema()?->getStatePath();
                    $messages = [];
                    foreach ($error->errors() as $field => $errors) {
                        $messages[$path.'.'.$field] = $errors;
                    }
                    throw ValidationException::withMessages($messages);
                }
            }),
            CreateAction::make()->using(function (array $data): AttendanceSession {
                $path = $this->getMountedActionSchema()?->getStatePath();
                $subject = MaterialResource::teacherSubjects()->find($data['subject_id'] ?? null);
                if ($subject === null) {
                    throw ValidationException::withMessages([$path.'.subject_id' => 'Mata pelajaran aktif tidak tersedia.']);
                }
                $session = new AttendanceSession($data);
                $session->subject()->associate($subject);
                try {
                    $session->save();
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages([$path.'.meeting_number' => 'Pertemuan pada tanggal ini sudah ada.']);
                }

                return $session;
            }),
        ];
    }
}
