<?php

namespace App\Filament\Resources\Eas\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class EaInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name'),
                TextEntry::make('version'),
                TextEntry::make('vendor_url')->url(fn ($record) => $record->vendor_url)->openUrlInNewTab()->hidden(fn ($record) => blank($record->vendor_url)),
                TextEntry::make('developer_name'),
                TextEntry::make('developer_profile_link')->label('Developer profile')->url(fn ($record) => $record->developer_profile_link)->openUrlInNewTab()->hidden(fn ($record) => blank($record->developer_profile_link)),
                TextEntry::make('platform'),
                TextEntry::make('vendor_description')->hidden(fn ($record) => blank($record->vendor_description)),
                TextEntry::make('review_notes')->hidden(fn ($record) => blank($record->review_notes)),
                TextEntry::make('primary_keywords')->badge(),
                TextEntry::make('secondary_keywords')->badge(),
                TextEntry::make('signals.url')->label('Signals')->listWithLineBreaks(),
                TextEntry::make('productPage.last_sent_at')->label('Product page sent to Top10EA')
                    ->state(fn ($record) => self::sendStatus($record->productPage)),
                TextEntry::make('setReview.last_sent_at')->label('Set review sent to Top10EA')
                    ->state(fn ($record) => self::sendStatus($record->setReview)),
                TextEntry::make('creator.name')->label('Created by'),
                TextEntry::make('updater.name')->label('Updated by'),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('updated_at')->dateTime(),
            ]);
    }

    private static function sendStatus(?object $row): string
    {
        if (! $row?->last_sent_at) {
            return 'Not sent yet';
        }
        $when = $row->last_sent_at->format('d M H:i');

        if ($row->last_send_ok === null) {
            return "not changed (in review/published) – {$when}";
        }

        return $row->last_send_ok
            ? "sent ✓ {$when}".($row->last_send_message ? " – {$row->last_send_message}" : '')
            : "failed – {$row->last_send_message} ({$when})";
    }
}
