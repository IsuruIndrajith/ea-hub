<?php

namespace App\Filament\Resources\Eas\Pages;

use App\Filament\Resources\Eas\EaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEa extends CreateRecord
{
    use SavesTaxonomy;

    protected static string $resource = EaResource::class;

    protected function afterCreate(): void
    {
        $this->syncTaxonomy();
    }
}
