<?php

namespace App\Filament\Resources\AiQuestionBatches;

use App\Filament\Resources\AiQuestionBatches\Pages\ManageAiQuestionBatches;
use App\Filament\Resources\Materials\MaterialResource;
use App\Jobs\GenerateAiQuestions;
use App\Models\AiQuestionBatch;
use App\Models\User;
use App\Services\AiQuestionBatches;
use App\Services\QuestionData;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AiQuestionBatchResource extends Resource
{
    protected static ?string $model = AiQuestionBatch::class;

    protected static ?string $modelLabel = 'permintaan soal AI';

    protected static ?string $pluralModelLabel = 'generator soal AI';

    /** @return Builder<AiQuestionBatch> */
    public static function getEloquentQuery(): Builder
    {
        return AiQuestionBatch::query()->where('teacher_id', Filament::auth()->id())
            ->whereHas('subject', fn (Builder $subjects) => $subjects->forTeacher(Filament::auth()->id()));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('subject_id')->label('Mata pelajaran')->required()->searchable()->live()
                ->getSearchResultsUsing(fn (string $search): array => MaterialResource::teacherSubjects()->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (mixed $value): ?string => MaterialResource::teacherSubjects()->whereKey(is_scalar($value) ? (string) $value : null)->first()?->name),
            Select::make('material_id')->label('Materi referensi (opsional)')->searchable()
                ->getSearchResultsUsing(fn (string $search, Get $get): array => MaterialResource::getEloquentQuery()->where('subject_id', $get('subject_id'))
                    ->whereLike('title', '%'.$search.'%')->orderBy('title')->limit(30)->pluck('title', 'id')->all())
                ->getOptionLabelUsing(fn (mixed $value, Get $get): ?string => MaterialResource::getEloquentQuery()->where('subject_id', $get('subject_id'))->whereKey(is_scalar($value) ? (string) $value : null)->first()?->title),
            TextInput::make('topic')->label('Topik')->required()->maxLength(150),
            Textarea::make('objectives')->label('Tujuan')->maxLength(2000),
            Textarea::make('instructions')->label('Instruksi')->maxLength(2000),
            Select::make('type')->label('Jenis soal')->options(QuestionData::types())->required(),
            Select::make('difficulty')->label('Kesulitan')->options(QuestionData::difficulties())->required(),
            Select::make('language')->label('Bahasa')->options(['id' => 'Indonesia', 'en' => 'Inggris'])->required()->default('id'),
            Select::make('bloom')->label('Tingkat Bloom')->options(['C1' => 'C1 Mengingat', 'C2' => 'C2 Memahami', 'C3' => 'C3 Menerapkan', 'C4' => 'C4 Menganalisis', 'C5' => 'C5 Mengevaluasi', 'C6' => 'C6 Mencipta'])->required(),
            TextInput::make('quantity')->label('Jumlah soal')->required()->integer()->minValue(1)->maxValue(10)->default(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('topic')->label('Topik')->searchable(),
            TextColumn::make('subject.name')->label('Mata pelajaran'),
            TextColumn::make('quantity')->label('Jumlah'),
            TextColumn::make('status')->label('Status')->badge()->description(fn (AiQuestionBatch $record): ?string => $record->error)
                ->formatStateUsing(fn (string $state): string => match ($state) {
                    'pending' => 'Menunggu', 'processing' => 'Diproses', 'ready' => 'Siap ditinjau', 'saved' => 'Tersimpan', default => 'Gagal',
                }),
        ])->recordActions([
            Action::make('review')->label('Tinjau dan pilih soal')->authorize('update')->modalSubmitActionLabel('Simpan pilihan ke bank soal')
                ->visible(fn (AiQuestionBatch $record): bool => $record->status === 'ready')
                ->fillForm(fn (AiQuestionBatch $record): array => ['questions' => $record->questions])
                ->schema(fn (AiQuestionBatch $record): array => [
                    Repeater::make('questions')->label('Hapus baris yang tidak ingin disimpan')->addable(false)->reorderable(false)
                        ->minItems(1)->maxItems($record->quantity)->schema([
                            Textarea::make('prompt')->label('Pertanyaan')->required()->maxLength(5000),
                            TextInput::make('weight')->label('Bobot')->required()->integer()->minValue(1)->maxValue(100),
                            TagsInput::make('options')->label('Pilihan')->visible($record->type === 'multiple_choice'),
                            TextInput::make('answer_key')->label('Kunci jawaban')->visible($record->type !== 'essay')->maxLength(255),
                            Textarea::make('rubric')->label('Rubrik')->visible($record->type === 'essay')->maxLength(5000),
                            Textarea::make('explanation')->label('Pembahasan')->maxLength(5000),
                        ]),
                ])->action(function (AiQuestionBatch $record, array $data, AiQuestionBatches $batches): void {
                    $teacher = Filament::auth()->user();
                    abort_unless($teacher instanceof User, 403);
                    try {
                        $count = $batches->save($teacher, $record, array_values($data['questions']));
                    } catch (ValidationException $error) {
                        Notification::make()->title($error->getMessage())->danger()->send();

                        return;
                    }
                    Notification::make()->title($count === 0 ? 'Sudah disimpan' : "$count soal masuk ke bank soal")->success()->send();
                }),
            Action::make('regenerate')->label('Buat ulang')->authorize('update')->requiresConfirmation()
                ->visible(fn (AiQuestionBatch $record): bool => in_array($record->status, ['failed', 'ready', 'saved'], true))
                ->action(function (AiQuestionBatch $record): void {
                    Gate::authorize('update', $record);
                    $next = $record->replicate(['status', 'questions', 'error']);
                    $next->save();
                    GenerateAiQuestions::dispatch($next->id)->afterCommit();
                    Notification::make()->title('Permintaan baru diterima')->success()->send();
                }),
        ]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageAiQuestionBatches::route('/')];
    }
}
