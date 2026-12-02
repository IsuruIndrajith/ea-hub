<?php

namespace App\Filament\Resources\EaCategories\Pages;

use App\Filament\Resources\EaCategories\EaCategoryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEaCategory extends EditRecord
{
    protected static string $resource = EaCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->visible(fn ($record) => EaCategoryResource::canDelete($record))];
    }
}
