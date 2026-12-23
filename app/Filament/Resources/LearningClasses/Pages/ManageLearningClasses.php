<?php

namespace App\Filament\Resources\LearningClasses\Pages;

use App\Filament\Resources\LearningClasses\LearningClassResource;
use App\Models\LearningClass;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;

class ManageLearningClasses extends ManageRecords
{
    protected static string $resource = LearningClassResource::class;

    public function enrollmentFormPath(): string
    {
        return (string) $this->getMountedActionSchema()?->getStatePath();
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->using(function (array $data): LearningClass {
                $class = new LearningClass($data);
                $class->teacher()->associate(Filament::auth()->id());
                $class->save();

                return $class;
            }),
        ];
    }
}
