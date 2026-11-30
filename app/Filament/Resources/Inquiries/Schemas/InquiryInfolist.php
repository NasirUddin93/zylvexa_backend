<?php

namespace App\Filament\Resources\Inquiries\Schemas;

use App\Enums\InquiryType;
use App\Models\Inquiry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class InquiryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $isQuote = fn (Inquiry $record): bool => $record->type === InquiryType::Quote;

        return $schema
            ->columns(3)
            ->components([
                Section::make('Request')
                    ->columnSpan(2)
                    ->columns(3)
                    ->schema([
                        TextEntry::make('type')->badge(),
                        TextEntry::make('created_at')->label('Received')->since()->dateTimeTooltip(),
                        TextEntry::make('reference')->copyable()->weight('bold'),
                        TextEntry::make('subject')->columnSpanFull()->visible(fn (Inquiry $record): bool => filled($record->subject)),
                        TextEntry::make('interest')->label('Interested in')->visible($isQuote),
                        TextEntry::make('budget')->visible($isQuote),
                        TextEntry::make('timeline')->visible($isQuote),
                        TextEntry::make('message')
                            ->label(fn (Inquiry $record): string => $record->type === InquiryType::Quote ? 'Project details' : 'Message')
                            ->columnSpanFull()
                            ->prose()
                            ->extraAttributes(['class' => 'whitespace-pre-line']),
                    ]),
                Grid::make(1)
                    ->columnSpan(1)
                    ->schema([
                        Section::make('Customer')
                            ->schema([
                                TextEntry::make('name')->weight('bold'),
                                TextEntry::make('email')
                                    ->copyable()
                                    ->url(fn (Inquiry $record): string => 'mailto:'.$record->email),
                                TextEntry::make('company')->placeholder('—'),
                                TextEntry::make('phone')
                                    ->placeholder('—')
                                    ->url(fn (Inquiry $record): ?string => $record->phone ? 'tel:'.preg_replace('/[^+\d]/', '', $record->phone) : null),
                                TextEntry::make('country')->placeholder('—'),
                            ]),
                        Section::make('Handling')
                            ->schema([
                                TextEntry::make('status')->badge(),
                                TextEntry::make('assignee.name')->label('Assigned to')->placeholder('Unassigned'),
                                TextEntry::make('responded_at')->label('Responded')->since()->dateTimeTooltip()->placeholder('Not yet'),
                                TextEntry::make('consented_at')->label('Consent given')->dateTime()->placeholder('—'),
                            ]),
                    ]),
            ]);
    }
}
