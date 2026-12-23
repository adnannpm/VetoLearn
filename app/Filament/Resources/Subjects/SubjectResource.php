<?php

namespace App\Filament\Resources\Subjects;

use App\Filament\Resources\Subjects\Pages\ManageSubjects;
use App\Models\AdministrativeAudit;
use App\Models\LearningClass;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

class SubjectResource extends Resource
{
    protected static ?string $model = Subject::class;

    protected static ?string $modelLabel = 'mata pelajaran';

    protected static ?string $pluralModelLabel = 'mata pelajaran';

    /** @return Builder<Subject> */
    public static function getEloquentQuery(): Builder
    {
        return Subject::query()->forTeacher(Filament::auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('learning_class_id')->label('Kelas')->required()->searchable()
                ->getSearchResultsUsing(fn (string $search): array => self::teacherClasses()->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn (mixed $value): ?string => self::teacherClasses()->whereKey(is_scalar($value) ? (string) $value : null)->first()?->name)
                ->visibleOn('create'),
            TextInput::make('name')->label('Nama')->required()->maxLength(120)
                ->rule(function (Get $get, ?Subject $record): Unique {
                    $unique = Rule::unique('subjects', 'name')->where('learning_class_id', $record->learning_class_id ?? $get('learning_class_id'));

                    return $record === null ? $unique : $unique->ignore($record);
                }),
            Textarea::make('description')->label('Deskripsi')->maxLength(5000),
            Textarea::make('learning_objectives')->label('Tujuan pembelajaran')->maxLength(5000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Mata pelajaran')->searchable()->sortable(),
            TextColumn::make('learningClass.name')->label('Kelas'),
            TextColumn::make('assignedTeacher.name')->label('Guru tambahan')->placeholder('—'),
        ])->recordActions([
            EditAction::make(),
            Action::make('assignTeacher')->label('Atur guru tambahan')->authorize('assignTeacher')
                ->schema([TextInput::make('email')->label('Email guru aktif')->email()->maxLength(255)
                    ->helperText('Kosongkan untuk mencabut penugasan. Guru tambahan hanya dapat mengelola mata pelajaran ini.')])
                ->action(function (Subject $record, array $data, ManageSubjects $livewire): void {
                    DB::transaction(function () use ($record, $data, $livewire): void {
                        $subject = Subject::query()->lockForUpdate()->findOrFail($record->id);
                        Gate::authorize('assignTeacher', $subject);
                        $teacher = null;
                        if (filled($data['email'] ?? null)) {
                            $teacher = User::query()->where('email', $data['email'])->where('role', 'teacher')->where('is_active', true)->first();
                            if ($teacher === null) {
                                throw ValidationException::withMessages([$livewire->subjectActionStatePath().'.email' => 'Guru aktif tidak tersedia.']);
                            }
                        }
                        $subject->assignedTeacher()->associate($teacher);
                        $subject->save();
                        if ($subject->wasChanged('assigned_teacher_id')) {
                            AdministrativeAudit::record('subject.teacher_assignment_updated', (int) Filament::auth()->id(), $subject->id);
                        }
                    }, attempts: 3);
                    Notification::make()->title('Penugasan guru disimpan')->success()->send();
                }),
        ]);
    }

    /** @return Builder<LearningClass> */
    private static function teacherClasses(): Builder
    {
        return LearningClass::query()->where('teacher_id', Filament::auth()->id())->where('is_active', true);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageSubjects::route('/')];
    }
}
