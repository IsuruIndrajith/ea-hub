<?php

namespace App\Filament\Resources\Bundles\Pages;

use App\Filament\Resources\Bundles\BundleResource;
use App\Filament\Resources\Bundles\BundleSupport;
use Filament\Resources\Pages\CreateRecord;

class CreateBundle extends CreateRecord
{
    protected static string $resource = BundleResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['type'] = BundleResource::TYPE;
        $data['status'] = 'draft'; // publishing is an admin action on the edit page

        return $data;
    }

    protected function afterCreate(): void
    {
        BundleSupport::afterSave($this->record, $this->data);
    }
}
