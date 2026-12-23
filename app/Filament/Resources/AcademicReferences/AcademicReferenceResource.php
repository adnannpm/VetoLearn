<?php

namespace App\Filament\Resources\AcademicReferences;

use App\Filament\Resources\AcademicReferences\Pages\ManageAcademicReferences;
use App\Models\AcademicReference;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class AcademicReferenceResource extends Resource
{
    protected static ?string $model = AcademicReference::class;

    protected static ?string $modelLabel = 'referensi akademik';

    protected static ?string $pluralModelLabel = 'pengaturan akademik';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('kind')->label('Jenis')->required()->options(AcademicReference::kinds())->live()->disabledOn('edit'),
            TextInput::make('label')->label('Nama')->required()->disabledOn('edit')
                ->maxLength(fn (Get $get): int => $get('kind') === 'grade_level' ? 40 : 20)
                ->rule(fn (Get $get): Unique => Rule::unique('academic_references', 'label')->where('kind', $get('kind'))),
            Toggle::make('is_active')->label('Tersedia untuk kelas')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('kind')->label('Jenis')->formatStateUsing(fn (string $state): string => AcademicReference::kinds()[$state]),
            TextColumn::make('label')->label('Nama')->searchable()->sortable(),
            IconColumn::make('is_active')->label('Aktif')->boolean(),
        ])->filters([SelectFilter::make('kind')->label('Jenis')->options(AcademicReference::kinds())])
            ->recordActions([EditAction::make()->label('Atur ketersediaan')->using(function (AcademicReference $record, array $data): AcademicReference {
                $record->update(['is_active' => $data['is_active']]);

                return $record;
            })]);
    }

    /** @return array<string,PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageAcademicReferences::route('/')];
    }
}
