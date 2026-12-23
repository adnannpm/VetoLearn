<?php

namespace App\Filament\Resources\AcademicReferences\Pages;

use App\Filament\Resources\AcademicReferences\AcademicReferenceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAcademicReferences extends ManageRecords
{
    protected static string $resource = AcademicReferenceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
