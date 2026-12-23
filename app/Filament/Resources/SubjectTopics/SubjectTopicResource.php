<?php

namespace App\Filament\Resources\SubjectTopics;

use App\Filament\Resources\Materials\MaterialResource;
use App\Filament\Resources\SubjectTopics\Pages\ManageSubjectTopics;
use App\Models\Subject;
use App\Models\SubjectTopic;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class SubjectTopicResource extends Resource
{
    protected static ?string $model = SubjectTopic::class;

    protected static ?string $modelLabel = 'bab/topik';

    protected static ?string $pluralModelLabel = 'bab dan topik';

    /** @return Builder<SubjectTopic> */
    public static function getEloquentQuery(): Builder
    {
        return SubjectTopic::query()->whereHas('subject', fn (Builder $subjects) => $subjects->forTeacher(Filament::auth()->id()));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('subject_id')->label('Mata pelajaran')->required()->searchable()->visibleOn('create')
                ->getSearchResultsUsing(fn (string $search): array => MaterialResource::teacherSubjects()->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->get()
                    ->mapWithKeys(fn (Subject $subject): array => [$subject->id => $subject->name.' — '.($subject->learningClass->name ?? '')])->all())
                ->getOptionLabelUsing(fn (mixed $value): ?string => MaterialResource::teacherSubjects()->whereKey(is_scalar($value) ? (string) $value : null)->first()?->name),
            TextInput::make('name')->label('Bab atau topik')->required()->maxLength(150)
                ->rule(function (Get $get, ?SubjectTopic $record): Unique {
                    $rule = Rule::unique('subject_topics', 'name')->where('subject_id', $record->subject_id ?? $get('subject_id'));

                    return $record === null ? $rule : $rule->ignore($record);
                }),
            TextInput::make('position')->label('Urutan')->required()->integer()->minValue(0)->maxValue(10000)->default(0),
            Textarea::make('learning_objectives')->label('Tujuan pembelajaran')->maxLength(5000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('position')->columns([
            TextColumn::make('name')->label('Bab atau topik')->searchable(),
            TextColumn::make('subject.learningClass.name')->label('Kelas'),
            TextColumn::make('subject.name')->label('Mata pelajaran'),
            TextColumn::make('position')->label('Urutan')->sortable(),
        ])->recordActions([EditAction::make()]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageSubjectTopics::route('/')];
    }
}
