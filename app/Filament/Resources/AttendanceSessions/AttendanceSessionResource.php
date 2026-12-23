<?php

namespace App\Filament\Resources\AttendanceSessions;

use App\Filament\Resources\AttendanceSessions\Pages\ManageAttendanceSessions;
use App\Filament\Resources\Materials\MaterialResource;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\RecordAttendance;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceSessionResource extends Resource
{
    protected static ?string $model = AttendanceSession::class;

    protected static ?string $modelLabel = 'sesi absensi';

    protected static ?string $pluralModelLabel = 'absensi';

    /** @return Builder<AttendanceSession> */
    public static function getEloquentQuery(): Builder
    {
        return AttendanceSession::query()->whereHas('subject', fn (Builder $subjects) => $subjects->forTeacher(Filament::auth()->id()));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('subject_id')->label('Mata pelajaran')->required()->searchable()
                ->getSearchResultsUsing(fn (string $search): array => MaterialResource::teacherSubjects()->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (mixed $value): ?string => MaterialResource::teacherSubjects()->whereKey(is_scalar($value) ? (string) $value : null)->first()?->name),
            TextInput::make('title')->label('Judul sesi')->required()->maxLength(150),
            DatePicker::make('session_date')->label('Tanggal')->required()->default(today()),
            TextInput::make('meeting_number')->label('Pertemuan ke')->required()->integer()->minValue(1)->maxValue(1000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('session_date', 'desc')->columns([
            TextColumn::make('title')->label('Sesi')->searchable(),
            TextColumn::make('subject.learningClass.name')->label('Kelas'),
            TextColumn::make('subject.name')->label('Mata pelajaran'),
            TextColumn::make('session_date')->label('Tanggal')->date()->sortable(),
            TextColumn::make('meeting_number')->label('Pertemuan'),
        ])->filters([
            Filter::make('period')->label('Periode')->schema([DatePicker::make('from')->label('Dari'), DatePicker::make('until')->label('Sampai')])
                ->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $sessions, string $date) => $sessions->where('session_date', '>=', $date))
                    ->when($data['until'] ?? null, fn (Builder $sessions, string $date) => $sessions->where('session_date', '<=', $date))),
        ])->recordActions([
            Action::make('record')->label('Catat status')->authorize('update')->schema(fn (AttendanceSession $record): array => [
                Select::make('students')->label('Siswa')->multiple()->required()->searchable()->maxItems(100)
                    ->getSearchResultsUsing(fn (string $search): array => app(RecordAttendance::class)->roster($record)->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                    ->getOptionLabelsUsing(fn (array $values): array => app(RecordAttendance::class)->roster($record)->whereKey(array_slice($values, 0, 100))->pluck('name', 'id')->all()),
                Select::make('status')->label('Status')->required()->options(RecordAttendance::statuses()),
            ])->action(function (AttendanceSession $record, array $data, RecordAttendance $attendance): void {
                $teacher = Filament::auth()->user();
                abort_unless($teacher instanceof User, 403);
                try {
                    $attendance->save($teacher, $record, array_fill_keys($data['students'], $data['status']));
                } catch (ValidationException $error) {
                    Notification::make()->title($error->getMessage())->danger()->send();

                    return;
                }
                Notification::make()->title('Absensi disimpan')->success()->send();
            }),
            Action::make('export')->label('Unduh CSV')->authorize('update')->action(function (AttendanceSession $record, RecordAttendance $attendance): StreamedResponse {
                Gate::authorize('update', $record);

                return response()->streamDownload(function () use ($record, $attendance): void {
                    $stream = fopen('php://output', 'wb');
                    if ($stream === false) {
                        throw new \RuntimeException('Tidak dapat membuka keluaran CSV.');
                    }
                    try {
                        fputcsv($stream, ['ID siswa', 'Nama', 'Tanggal', 'Status'], escape: '');
                        $rows = $attendance->roster($record)->select('users.id', 'users.name', 'attendance_records.status as attendance_status')
                            ->leftJoin('attendance_records', fn (JoinClause $join) => $join->on('attendance_records.student_id', '=', 'users.id')
                                ->where('attendance_records.attendance_session_id', '=', $record->id));
                        foreach ($rows->lazyById(250, 'users.id', 'id') as $student) {
                            $name = preg_match('/^[\s]*[=+@-]|^[\t\r\n]/u', $student->name) ? "'".$student->name : $student->name;
                            fputcsv($stream, [$student->id, $name, $record->session_date->toDateString(), RecordAttendance::statuses()[$student->getAttribute('attendance_status') ?? 'unrecorded']], escape: '');
                        }
                    } finally {
                        fclose($stream);
                    }
                }, 'absensi-'.$record->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
            }),
        ]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageAttendanceSessions::route('/')];
    }
}
