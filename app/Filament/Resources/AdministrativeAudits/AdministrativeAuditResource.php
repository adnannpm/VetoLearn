<?php

namespace App\Filament\Resources\AdministrativeAudits;

use App\Filament\Resources\AdministrativeAudits\Pages\ManageAdministrativeAudits;
use App\Models\AdministrativeAudit;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AdministrativeAuditResource extends Resource
{
    protected static ?string $model = AdministrativeAudit::class;

    protected static ?string $modelLabel = 'audit administratif';

    protected static ?string $pluralModelLabel = 'audit administratif';

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('created_at')->label('Waktu')->dateTime()->sortable(),
            TextColumn::make('event')->label('Tindakan')->formatStateUsing(fn (string $state): string => AdministrativeAudit::events()[$state] ?? $state),
            TextColumn::make('actor_id')->label('ID pelaku')->placeholder('Sistem atau akun dihapus'),
            TextColumn::make('target_id')->label('ID objek'),
        ])->filters([SelectFilter::make('event')->label('Tindakan')->options(AdministrativeAudit::events())]);
    }

    /** @return array<string,PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageAdministrativeAudits::route('/')];
    }
}
