<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\AdministrativeAudit;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'akun';

    protected static ?string $pluralModelLabel = 'akun';

    protected static ?string $recordTitleAttribute = 'name';

    /** @return array<string, string> */
    public static function roles(): array
    {
        return ['teacher' => 'Guru', 'student' => 'Siswa'];
    }

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        return User::query()->where(fn (Builder $query) => $query->whereIn('role', array_keys(self::roles()))->orWhereNull('role'));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            TextInput::make('email')->label('Email')->email()->required()->maxLength(255)->unique(),
            Select::make('role')->label('Peran')->options(self::roles())->required()
                ->visible(fn (?User $record): bool => $record === null || $record->role === null),
            TextInput::make('password')->label('Kata sandi baru')->password()
                ->required(fn (string $operation): bool => $operation === 'create')
                ->minLength(12)->maxLength(72)->dehydrated(fn (?string $state): bool => filled($state)),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('email')->label('Email')->searchable(),
            TextColumn::make('role')->label('Peran')->formatStateUsing(fn (string $state): string => self::roles()[$state] ?? $state)->placeholder('Belum ditetapkan'),
            IconColumn::make('is_active')->label('Aktif')->boolean(),
        ])->filters([
            SelectFilter::make('role')->label('Peran')->options(self::roles()),
            TernaryFilter::make('is_active')->label('Akun aktif'),
        ])->recordActions([
            EditAction::make()->using(function (User $record, array $data): User {
                return DB::transaction(function () use ($record, $data): User {
                    $account = User::query()->lockForUpdate()->findOrFail($record->id);
                    Gate::authorize('update', $account);

                    $account->fill($data);
                    $account->is_active = (bool) $data['is_active'];
                    if ($account->role === null && isset($data['role']) && array_key_exists($data['role'], self::roles())) {
                        $account->role = $data['role'];
                    }
                    if (! $account->is_active || $account->isDirty(['email', 'password', 'role'])) {
                        $account->tokens()->delete();
                        $account->setRememberToken(null);
                    }
                    if ($account->isDirty('email')) {
                        $account->email_verified_at = null;
                    }
                    $account->save();
                    foreach (['role' => 'account.role_assigned', 'is_active' => 'account.access_updated', 'email' => 'account.credentials_updated', 'password' => 'account.credentials_updated'] as $field => $event) {
                        if ($account->wasChanged($field)) {
                            $events[$event] = true;
                        }
                    }
                    foreach (array_keys($events ?? []) as $event) {
                        AdministrativeAudit::record($event, (int) Filament::auth()->id(), $account->id);
                    }

                    return $account;
                });
            }),
        ]);
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
