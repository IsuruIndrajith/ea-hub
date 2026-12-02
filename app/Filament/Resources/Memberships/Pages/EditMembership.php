<?php

namespace App\Filament\Resources\Memberships\Pages;

use App\Filament\Resources\Bundles\BundleSupport;
use App\Filament\Resources\Memberships\MembershipResource;
use Filament\Resources\Pages\EditRecord;

class EditMembership extends EditRecord
{
    protected static string $resource = MembershipResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BundleSupport::statusAction('publish', 'Publish', 'published', 'success'),
            BundleSupport::statusAction('unpublish', 'Unpublish', 'draft', 'gray'),
            BundleSupport::deleteAction(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return BundleSupport::fillItems($this->record, $data);
    }

    protected function beforeSave(): void
    {
        BundleSupport::saveAllowed($this->record, $this->data) || $this->halt();
    }

    protected function afterSave(): void
    {
        BundleSupport::afterSave($this->record, $this->data);
    }
}
