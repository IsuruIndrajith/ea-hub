<?php

namespace App\Filament\Resources\Eas\Pages;

use App\Filament\Resources\Eas\Schemas\EaForm;

/** Moves the virtual tax_* checkbox fields out of the Ea attributes and syncs the pivots. */
trait SavesTaxonomy
{
    /** @var array<string, array<int, int|string>> */
    protected array $taxonomyInput = [];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return isset($this->record) ? $data + EaForm::taxonomyState($this->record) : $data;
    }

    protected function pullTaxonomy(array $data): array
    {
        foreach ($data as $key => $value) {
            if (str_starts_with($key, 'tax_')) {
                $this->taxonomyInput[$key] = (array) $value;
                unset($data[$key]);
            }
        }

        return $data;
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->pullTaxonomy($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->pullTaxonomy($data);
    }

    protected function syncTaxonomy(): void
    {
        EaForm::saveTaxonomy($this->record, $this->taxonomyInput);
    }
}
