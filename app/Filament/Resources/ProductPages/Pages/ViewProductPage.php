<?php

namespace App\Filament\Resources\ProductPages\Pages;

use App\Filament\Resources\ProductPages\ProductPageResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewProductPage extends ViewRecord
{
    protected static string $resource = ProductPageResource::class;

    /** Sending to Top10EA happens from the EA page. */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
