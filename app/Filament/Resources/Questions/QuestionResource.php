<?php

namespace App\Filament\Resources\Questions;

use App\Filament\Resources\Materials\MaterialResource;
use App\Filament\Resources\Questions\Pages\ManageQuestions;
use App\Models\Question;
use App\Models\Subject;
use App\Services\QuestionData;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class QuestionResource extends Resource
{
    protected static ?string $model = Question::class;

    protected static ?string $modelLabel = 'soal';

    protected static ?string $pluralModelLabel = 'bank soal';

    /** @return Builder<Question> */
    public static function getEloquentQuery(): Builder
    {
        return Question::query()->whereHas('subject', fn (Builder $subjects) => $subjects->forTeacher(Filament::auth()->id()));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('subject_id')->label('Mata pelajaran')->visibleOn('create')->required()->searchable()->live()
                ->getSearchResultsUsing(fn (string $search): array => MaterialResource::teacherSubjects()->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->get()
                    ->mapWithKeys(fn (Subject $subject): array => [$subject->id => $subject->name.' — '.$subject->learningClass?->name])->all())
                ->getOptionLabelUsing(function (mixed $value): ?string {
                    $subject = MaterialResource::teacherSubjects()->whereKey(is_scalar($value) ? (string) $value : null)->first();

                    return $subject === null ? null : $subject->name.' — '.$subject->learningClass?->name;
                }),
            MaterialResource::topicPicker(),
            TextInput::make('topic')->label('Keterangan topik bebas')->maxLength(150),
            Textarea::make('prompt')->label('Pertanyaan')->required()->maxLength(5000),
            Select::make('type')->label('Jenis')->options(QuestionData::types())->required()->live(),
            Select::make('difficulty')->label('Kesulitan')->options(QuestionData::difficulties())->required(),
            TextInput::make('weight')->label('Bobot')->integer()->minValue(1)->maxValue(100)->default(1)->required(),
            TagsInput::make('options')->label('Pilihan jawaban')->visible(fn (Get $get): bool => $get('type') === 'multiple_choice'),
            TextInput::make('answer_key')->label('Kunci jawaban')->maxLength(255)
                ->helperText('Pilihan ganda: salin salah satu pilihan. Benar/salah: isi true atau false.')
                ->visible(fn (Get $get): bool => in_array($get('type'), ['multiple_choice', 'true_false', 'short_answer'], true)),
            Textarea::make('rubric')->label('Rubrik')->maxLength(5000)->visible(fn (Get $get): bool => $get('type') === 'essay'),
            Textarea::make('explanation')->label('Pembahasan')->maxLength(5000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('prompt')->label('Soal')->limit(100)->searchable(),
            TextColumn::make('subject.name')->label('Mata pelajaran'),
            TextColumn::make('subjectTopic.name')->label('Bab atau topik')->placeholder('—'),
            TextColumn::make('type')->label('Jenis')->formatStateUsing(fn (string $state): string => QuestionData::types()[$state]),
            TextColumn::make('difficulty')->label('Kesulitan')->formatStateUsing(fn (string $state): string => QuestionData::difficulties()[$state]),
            TextColumn::make('weight')->label('Bobot')->sortable(),
        ])->filters([
            SelectFilter::make('type')->label('Jenis')->options(QuestionData::types()),
            SelectFilter::make('difficulty')->label('Kesulitan')->options(QuestionData::difficulties()),
        ])->recordActions([
            EditAction::make()
                ->mutateRecordDataUsing(fn (array $data, Question $record): array => [...$data, ...$record->only(['answer_key', 'rubric', 'explanation'])])
                ->using(function (Question $record, array $data, ManageQuestions $livewire): Question {
                    Gate::authorize('update', $record);
                    $record->update([...QuestionData::validate($data, $livewire->questionActionStatePath()), 'subject_topic_id' => $data['subject_topic_id'] ?? null]);

                    return $record;
                }),
        ]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageQuestions::route('/')];
    }
}
