<?php

namespace App\Filament\Resources\EaCategories\Pages;

use App\Filament\Resources\EaCategories\EaCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEaCategories extends ListRecords
{
    protected static string $resource = EaCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
