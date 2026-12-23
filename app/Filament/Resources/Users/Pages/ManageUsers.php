<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\AdministrativeAudit;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

    /** @return list<CreateAction> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->using(function (array $data): User {
                if (! isset($data['role']) || ! array_key_exists($data['role'], UserResource::roles())) {
                    throw ValidationException::withMessages(['role' => 'Peran tidak valid.']);
                }
                $user = new User($data);
                $user->role = $data['role'];
                $user->is_active = (bool) $data['is_active'];
                DB::transaction(function () use ($user): void {
                    $user->save();
                    AdministrativeAudit::record('account.created', (int) Filament::auth()->id(), $user->id);
                });

                return $user;
            }),
        ];
    }
}
