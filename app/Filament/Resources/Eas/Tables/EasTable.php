<?php

namespace App\Filament\Resources\Eas\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class EasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('version')->searchable(),
                TextColumn::make('vendor_url')->label('Vendor')->limit(35)->url(fn ($state) => $state)->openUrlInNewTab(),
                IconColumn::make('checkout_product_id')
                    ->label('BFX')
                    ->tooltip(fn ($state) => $state ? 'Checkout ID set' : 'No checkout ID — cannot publish')
                    ->icon(fn ($state) => $state ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle)
                    ->color(fn ($state) => $state ? 'success' : 'warning'),
                TextColumn::make('signals_count')->counts('signals')->label('Signals')->sortable(),
                // TODO(BFX-clicks): add click count column once ea-store exposes it via API (see docs/checkout/API_CONTRACT.md)
                TextColumn::make('creator.name')->label('Created by'),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                TrashedFilter::make(),
                SelectFilter::make('platform')->options(['MT4' => 'MT4', 'MT5' => 'MT5', 'Both' => 'Both']),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
