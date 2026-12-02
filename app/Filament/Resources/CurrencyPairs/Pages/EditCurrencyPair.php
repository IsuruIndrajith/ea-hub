<?php

namespace App\Filament\Resources\CurrencyPairs\Pages;

use App\Filament\Resources\CurrencyPairs\CurrencyPairResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCurrencyPair extends EditRecord
{
    protected static string $resource = CurrencyPairResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->visible(fn ($record) => CurrencyPairResource::canDelete($record))];
    }
}
