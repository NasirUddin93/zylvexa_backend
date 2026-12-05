<?php

namespace App\Filament\Resources\Shop\SpecificationGroups\Pages;

use App\Filament\Resources\Shop\SpecificationGroups\SpecificationGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSpecificationGroups extends ManageRecords
{
    protected static string $resource = SpecificationGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
