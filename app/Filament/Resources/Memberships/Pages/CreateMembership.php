<?php

namespace App\Filament\Resources\Memberships\Pages;

use App\Filament\Resources\Bundles\BundleSupport;
use App\Filament\Resources\Memberships\MembershipResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMembership extends CreateRecord
{
    protected static string $resource = MembershipResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['type'] = MembershipResource::TYPE;
        $data['status'] = 'draft'; // publishing is an admin action on the edit page

        return $data;
    }

    protected function afterCreate(): void
    {
        BundleSupport::afterSave($this->record, $this->data);
    }
}
