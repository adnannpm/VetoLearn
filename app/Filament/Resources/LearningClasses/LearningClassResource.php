<?php

namespace App\Filament\Resources\LearningClasses;

use App\Filament\Resources\LearningClasses\Pages\ManageLearningClasses;
use App\Models\AcademicReference;
use App\Models\LearningClass;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LearningClassResource extends Resource
{
    protected static ?string $model = LearningClass::class;

    protected static ?string $modelLabel = 'kelas';

    protected static ?string $pluralModelLabel = 'kelas';

    protected static ?string $recordTitleAttribute = 'name';

    /** @return Builder<LearningClass> */
    public static function getEloquentQuery(): Builder
    {
        return LearningClass::query()->where('teacher_id', Filament::auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(120),
            self::academicOption('grade_level'),
            self::academicOption('academic_year'),
            self::academicOption('semester'),
            Textarea::make('description')->label('Deskripsi')->maxLength(5000),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    private static function academicOption(string $kind): Select
    {
        return Select::make($kind)->label(AcademicReference::kinds()[$kind])->required()->searchable()
            ->getSearchResultsUsing(fn (string $search): array => AcademicReference::query()->where('kind', $kind)->where('is_active', true)
                ->whereLike('label', '%'.$search.'%')->orderBy('label')->limit(30)->pluck('label', 'label')->all())
            ->getOptionLabelUsing(function (mixed $value, ?LearningClass $record) use ($kind): ?string {
                if ((! is_string($value) && ! is_int($value)) || $value === '') {
                    return null;
                }
                $value = (string) $value;
                if ($record?->getAttribute($kind) === $value) {
                    return $value;
                }

                return AcademicReference::query()->where('kind', $kind)->where('is_active', true)->where('label', $value)->value('label');
            });
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Kelas')->searchable()->sortable(),
            TextColumn::make('academic_year')->label('Tahun ajaran'),
            TextColumn::make('semester')->label('Semester'),
            TextColumn::make('join_code')->label('Kode bergabung')->placeholder('Nonaktif'),
            IconColumn::make('is_active')->label('Aktif')->boolean(),
        ])->filters([
            TernaryFilter::make('is_active')->label('Kelas aktif'),
        ])->recordActions([
            EditAction::make(),
            Action::make('roster')->label('Daftar siswa')->authorize('view')->modal()->modalSubmitAction(false)
                ->modalContent(function (LearningClass $record): View {
                    Gate::authorize('view', $record);
                    $students = $record->students()->orderBy('name')->orderBy('users.id');

                    return view('filament.class-roster', [
                        'total' => (clone $students)->count(),
                        'students' => $students->limit(50)->get(['users.id', 'users.name', 'users.is_active']),
                    ]);
                }),
            Action::make('enrollStudent')->label('Daftarkan siswa')->authorize('update')
                ->visible(fn (LearningClass $record): bool => $record->is_active)
                ->schema([TextInput::make('email')->label('Email akun siswa')->email()->required()->maxLength(255)])
                ->action(function (LearningClass $record, array $data, ManageLearningClasses $livewire): void {
                    $added = DB::transaction(function () use ($record, $data, $livewire): bool {
                        $class = LearningClass::query()->lockForUpdate()->findOrFail($record->id);
                        Gate::authorize('update', $class);
                        abort_unless($class->is_active, 409, 'Kelas tidak aktif.');
                        $student = User::query()->where('email', $data['email'])->where('role', 'student')
                            ->where('is_active', true)->lockForUpdate()->first();
                        if ($student === null) {
                            $path = $livewire->enrollmentFormPath();
                            throw ValidationException::withMessages([$path.'.email' => 'Akun siswa aktif tidak tersedia.']);
                        }

                        return $class->students()->syncWithoutDetaching([$student->id])['attached'] !== [];
                    }, attempts: 3);
                    Notification::make()->title($added ? 'Siswa berhasil didaftarkan' : 'Siswa sudah terdaftar')->success()->send();
                }),
            Action::make('rotateCode')->label('Buat kode baru')->requiresConfirmation()->authorize('update')
                ->action(fn (LearningClass $record): bool => $record->forceFill(['join_code' => Str::upper(Str::random(12))])->save()),
            Action::make('disableCode')->label('Nonaktifkan kode')->requiresConfirmation()->authorize('update')
                ->action(fn (LearningClass $record): bool => $record->forceFill(['join_code' => null])->save()),
        ]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageLearningClasses::route('/')];
    }
}
