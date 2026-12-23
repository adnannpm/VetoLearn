<?php

namespace App\Filament\Resources\AssessmentAttempts;

use App\Filament\Resources\AssessmentAttempts\Pages\ManageAssessmentAttempts;
use App\Filament\Resources\Subjects\SubjectResource;
use App\Jobs\SuggestEssayScores;
use App\Models\AssessmentAttempt;
use App\Models\Subject;
use App\Models\User;
use App\Services\GradeAssessmentAttempt;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AssessmentAttemptResource extends Resource
{
    protected static ?string $model = AssessmentAttempt::class;

    protected static ?string $modelLabel = 'penilaian';

    protected static ?string $pluralModelLabel = 'penilaian';

    /** @return Builder<AssessmentAttempt> */
    public static function getEloquentQuery(): Builder
    {
        return AssessmentAttempt::query()->where('status', '!=', 'in_progress')
            ->whereHas('assessment.subject', fn (Builder $subjects) => $subjects->forTeacher(Filament::auth()->id()));
    }

    public static function subjectPicker(string $name): Select
    {
        return Select::make($name)->label('Mata pelajaran dan kelas')->searchable()
            ->getSearchResultsUsing(fn (string $search): array => SubjectResource::getEloquentQuery()->with('learningClass')
                ->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->get()
                ->mapWithKeys(fn (Subject $subject): array => [$subject->id => $subject->name.' — '.($subject->learningClass->name ?? '')])->all())
            ->getOptionLabelUsing(fn (mixed $value): ?string => SubjectResource::getEloquentQuery()
                ->whereKey(is_scalar($value) ? (string) $value : null)->first()?->name);
    }

    public static function table(Table $table): Table
    {
        $statuses = ['submitted' => 'Menunggu koreksi', 'reviewed' => 'Dikoreksi', 'released' => 'Dirilis'];

        return $table->defaultSort('submitted_at', 'desc')->columns([
            TextColumn::make('student.name')->label('Siswa')->searchable(),
            TextColumn::make('assessment.title')->label('Asesmen')->searchable(),
            TextColumn::make('assessment.subject.learningClass.name')->label('Kelas'),
            TextColumn::make('number')->label('Percobaan'),
            TextColumn::make('score')->label('Skor')->placeholder('Belum lengkap'),
            TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn (string $state): string => $statuses[$state]),
            TextColumn::make('ai_status')->label('Saran AI')->badge()->placeholder('Belum diminta')
                ->description(fn (AssessmentAttempt $record): ?string => $record->ai_error)
                ->formatStateUsing(fn (string $state): string => match ($state) {
                    'pending' => 'Menunggu', 'processing' => 'Diproses', 'ready' => 'Siap ditinjau', default => 'Gagal',
                }),
        ])->filters([
            SelectFilter::make('status')->label('Status')->options($statuses),
            Filter::make('subject')->label('Kelas dan mata pelajaran')->schema([
                self::subjectPicker('id'),
            ])->query(fn (Builder $query, array $data): Builder => $query->when($data['id'] ?? null,
                fn (Builder $attempts, mixed $id) => $attempts->whereHas('assessment', fn (Builder $assessments) => $assessments->where('subject_id', $id)))),
        ])->recordActions([
            Action::make('suggestEssays')->label('Bantu koreksi esai')->authorize('update')->requiresConfirmation()
                ->modalDescription('Jawaban esai dan rubrik dikirim ke OpenAI tanpa nama atau email akun. Periksa bahwa jawaban bebas dari data pribadi. Saran tidak mengubah nilai.')
                ->visible(fn (AssessmentAttempt $record): bool => self::hasAnsweredEssay($record) && ! in_array($record->ai_status, ['pending', 'processing'], true))
                ->action(function (AssessmentAttempt $record): void {
                    Gate::authorize('update', $record);
                    $teacher = Filament::auth()->user();
                    abort_unless($teacher instanceof User && self::hasAnsweredEssay($record), 403);
                    $changed = AssessmentAttempt::query()->whereKey($record->id)
                        ->where(fn (Builder $query) => $query->whereNull('ai_status')->orWhereIn('ai_status', ['failed', 'ready']))
                        ->update(['ai_status' => 'pending', 'ai_error' => null, 'ai_suggestions' => null]);
                    if ($changed === 1) {
                        SuggestEssayScores::dispatch($record->id, $teacher->id)->afterCommit();
                        Notification::make()->title('Permintaan saran diterima')->success()->send();
                    }
                }),
            Action::make('review')->label('Koreksi')->authorize('update')
                ->fillForm(fn (AssessmentAttempt $record): array => ['scores' => $record->item_scores ?? [], 'feedback' => $record->feedback])
                ->schema(function (AssessmentAttempt $record): array {
                    $sections = [];
                    $suggestions = array_column($record->ai_suggestions ?? [], null, 'question_id');
                    foreach ($record->items as $index => $item) {
                        $key = (int) $item['id'];
                        $sections[] = Section::make('Soal '.($index + 1))->schema([
                            Placeholder::make('question_'.$key)->label('Pertanyaan')->content($item['prompt']),
                            Placeholder::make('answer_'.$key)->label('Jawaban siswa')->content($record->answers[$key] ?? 'Tidak dijawab'),
                            Placeholder::make('criteria_'.$key)->label('Kunci atau rubrik')->content($item['rubric'] ?? $item['answer_key'] ?? '—'),
                            ...isset($suggestions[$key]) ? [Placeholder::make('suggestion_'.$key)->label('Saran AI, bukan nilai akhir')
                                ->content($suggestions[$key]['score'].' / '.$item['weight'].' — '.$suggestions[$key]['reason'].' '.$suggestions[$key]['feedback'])] : [],
                            TextInput::make('scores.'.$key)->label('Skor (maks. '.$item['weight'].')')->required()->integer()->minValue(0)->maxValue($item['weight']),
                        ]);
                    }

                    return [...$sections, Textarea::make('feedback')->label('Umpan balik')->maxLength(5000)];
                })->action(function (AssessmentAttempt $record, array $data, GradeAssessmentAttempt $grader): void {
                    $actor = Filament::auth()->user();
                    abort_unless($actor instanceof User, 403);
                    $grader->review($actor, $record, $data['scores'], $data['feedback'] ?? null);
                    Notification::make()->title('Koreksi disimpan. Nilai belum dirilis.')->success()->send();
                }),
            Action::make('release')->label('Rilis nilai')->authorize('update')->requiresConfirmation()
                ->visible(fn (AssessmentAttempt $record): bool => $record->status === 'reviewed')
                ->action(function (AssessmentAttempt $record, GradeAssessmentAttempt $grader): void {
                    $actor = Filament::auth()->user();
                    abort_unless($actor instanceof User, 403);
                    try {
                        $grader->release($actor, $record);
                    } catch (ValidationException $error) {
                        Notification::make()->title($error->getMessage())->danger()->send();

                        return;
                    }
                    Notification::make()->title('Nilai dirilis')->success()->send();
                }),
        ]);
    }

    private static function hasAnsweredEssay(AssessmentAttempt $record): bool
    {
        foreach ($record->items as $item) {
            if ($item['type'] === 'essay' && filled($record->answers[$item['id']] ?? null) && filled($item['rubric'])) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageAssessmentAttempts::route('/')];
    }
}
