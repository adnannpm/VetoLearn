<?php

namespace App\Filament\Resources\Assessments;

use App\Filament\Resources\Assessments\Pages\ManageAssessments;
use App\Filament\Resources\Materials\MaterialResource;
use App\Jobs\GenerateAssessmentRemediation;
use App\Models\Assessment;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\AssessmentAnalytics;
use App\Services\GradebookExport;
use App\Services\PublishAssessment;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssessmentResource extends Resource
{
    protected static ?string $model = Assessment::class;

    protected static ?string $modelLabel = 'asesmen';

    protected static ?string $pluralModelLabel = 'asesmen';

    /** @return Builder<Assessment> */
    public static function getEloquentQuery(): Builder
    {
        return Assessment::query()->whereHas('subject', fn (Builder $subjects) => $subjects->forTeacher(Filament::auth()->id()));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('subject_id')->label('Mata pelajaran')->visibleOn('create')->required()->searchable()->live()
                ->getSearchResultsUsing(fn (string $search): array => MaterialResource::teacherSubjects()->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->get()
                    ->mapWithKeys(fn (Subject $subject): array => [$subject->id => $subject->name.' — '.$subject->learningClass?->name])->all())
                ->getOptionLabelUsing(fn (mixed $value): ?string => MaterialResource::teacherSubjects()->whereKey(is_scalar($value) ? (string) $value : null)->first()?->name),
            TextInput::make('title')->label('Judul')->required()->maxLength(150),
            Select::make('type')->label('Jenis')->options(['assignment' => 'Tugas', 'quiz' => 'Kuis', 'exam' => 'Ujian'])->required(),
            Textarea::make('instructions')->label('Instruksi')->maxLength(10000),
            DateTimePicker::make('opens_at')->label('Buka')->required()->seconds(false),
            DateTimePicker::make('closes_at')->label('Tutup')->required()->seconds(false)->after('opens_at'),
            TextInput::make('duration_minutes')->label('Durasi (menit)')->required()->integer()->minValue(1)->maxValue(1440),
            TextInput::make('max_attempts')->label('Jumlah percobaan')->required()->integer()->minValue(1)->maxValue(20)->default(1),
            Toggle::make('shuffle_questions')->label('Acak soal'),
            Toggle::make('shuffle_options')->label('Acak pilihan'),
            Select::make('question_ids')->label('Soal dari bank soal')->multiple()->searchable()->required()->maxItems(100)
                ->getSearchResultsUsing(fn (string $search, Get $get, ?Assessment $record): array => self::questions($record->subject_id ?? $get('subject_id'))
                    ->whereLike('prompt', '%'.$search.'%')->orderBy('id')->limit(30)->get()->mapWithKeys(fn (Question $question): array => [$question->getKey() => Str::limit($question->prompt, 120)])->all())
                ->getOptionLabelsUsing(fn (array $values, Get $get, ?Assessment $record): array => self::questions($record->subject_id ?? $get('subject_id'))
                    ->whereKey(array_slice($values, 0, 100))->get()->mapWithKeys(fn (Question $question): array => [$question->getKey() => Str::limit($question->prompt, 120)])->all()),
        ]);
    }

    /** @return Builder<Question> */
    public static function questions(mixed $subjectId): Builder
    {
        return Question::query()->where('subject_id', is_numeric($subjectId) ? (int) $subjectId : 0)
            ->whereHas('subject', fn (Builder $subjects) => $subjects->forTeacher(Filament::auth()->id()));
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Judul')->searchable(),
            TextColumn::make('subject.name')->label('Mata pelajaran'),
            TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                'draft' => 'Draf', 'published' => 'Diterbitkan', 'closed' => 'Ditutup', default => 'Arsip',
            }),
            TextColumn::make('opens_at')->label('Buka')->dateTime(),
            TextColumn::make('closes_at')->label('Tutup')->dateTime(),
        ])->recordActions([
            EditAction::make()->mutateRecordDataUsing(fn (array $data, Assessment $record): array => [...$data, 'question_ids' => $record->question_ids])
                ->using(fn (Assessment $record, array $data): Assessment => DB::transaction(function () use ($record, $data): Assessment {
                    $fresh = Assessment::query()->lockForUpdate()->findOrFail($record->id);
                    Gate::authorize('update', $fresh);
                    $fresh->update($data);

                    return $fresh;
                })),
            Action::make('requestRemediation')->label('Buat rekomendasi AI')->authorize('manage')->requiresConfirmation()
                ->modalDescription('OpenAI menerima ringkasan nilai kelas dan cuplikan teks soal, tanpa jawaban atau identitas siswa.')
                ->visible(fn (Assessment $record): bool => $record->status !== 'draft' && ! in_array($record->remediation_status, ['pending', 'processing'], true))
                ->action(function (Assessment $record): void {
                    Gate::authorize('manage', $record);
                    $teacher = Filament::auth()->user();
                    abort_unless($teacher instanceof User, 403);
                    $claimed = Assessment::query()->whereKey($record->id)
                        ->where(fn (Builder $query) => $query->whereNull('remediation_status')->orWhereIn('remediation_status', ['ready', 'failed']))
                        ->update(['remediation_status' => 'pending', 'remediation_result' => null, 'remediation_error' => null]);
                    if ($claimed === 1) {
                        GenerateAssessmentRemediation::dispatch($record->id, $teacher->id)->afterCommit();
                        Notification::make()->title('Rekomendasi AI masuk antrean')->success()->send();
                    }
                }),
            Action::make('analytics')->label('Analisis hasil')->authorize('manage')
                ->visible(fn (Assessment $record): bool => $record->status !== 'draft')
                ->modal()->modalSubmitAction(false)->modalContent(function (Assessment $record, AssessmentAnalytics $analytics): View {
                    $teacher = Filament::auth()->user();
                    abort_unless($teacher instanceof User, 403);

                    return view('filament.assessment-analytics', ['report' => $analytics->summarize($teacher, $record), 'assessment' => $record]);
                }),
            Action::make('exportGrades')->label('Unduh nilai CSV')->authorize('manage')
                ->visible(fn (Assessment $record): bool => $record->status !== 'draft')
                ->action(function (Assessment $record, GradebookExport $export): StreamedResponse {
                    $teacher = Filament::auth()->user();
                    abort_unless($teacher instanceof User, 403);

                    return $export->download($teacher, $record);
                }),
            Action::make('publish')->label('Terbitkan')->authorize('update')->requiresConfirmation()
                ->action(function (Assessment $record, PublishAssessment $publisher): void {
                    $teacher = Filament::auth()->user();
                    abort_unless($teacher instanceof User, 403);
                    try {
                        $publisher->publish($teacher, $record);
                    } catch (ValidationException $error) {
                        Notification::make()->title('Asesmen belum bisa diterbitkan')->body($error->getMessage())->danger()->send();

                        return;
                    }
                    Notification::make()->title('Asesmen diterbitkan sesuai jadwal')->success()->send();
                }),
            Action::make('close')->label('Tutup')->authorize('manage')->requiresConfirmation()
                ->visible(fn (Assessment $record): bool => $record->status === 'published')
                ->action(fn (Assessment $record): int => Assessment::query()->whereKey($record->id)->where('status', 'published')->update(['status' => 'closed'])),
            Action::make('archive')->label('Arsipkan')->authorize('manage')->requiresConfirmation()
                ->visible(fn (Assessment $record): bool => $record->status === 'closed')
                ->action(fn (Assessment $record): int => Assessment::query()->whereKey($record->id)->where('status', 'closed')->update(['status' => 'archived'])),
        ]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageAssessments::route('/')];
    }
}
