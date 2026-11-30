<?php

namespace App\Filament\Resources\Inquiries\Schemas;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class InquiryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Handling')
                    ->columnSpan(1)
                    ->schema([
                        Select::make('status')
                            ->options(InquiryStatus::class)
                            ->required()
                            ->native(false),
                        Select::make('assigned_to')
                            ->label('Assigned to')
                            ->relationship('assignee', 'name', fn (Builder $query): Builder => $query->where('is_admin', true))
                            ->searchable()
                            ->preload()
                            ->placeholder('Unassigned'),
                    ]),
                Section::make('Customer')
                    ->description('Correct contact details if the customer made a typo.')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->required()->maxLength(100),
                        TextInput::make('email')->email()->required()->maxLength(254),
                        TextInput::make('company')->maxLength(120),
                        TextInput::make('phone')->tel()->maxLength(40),
                        TextInput::make('country')->maxLength(80),
                    ]),
                Section::make('Request')
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        Select::make('type')->options(InquiryType::class)->disabled(),
                        TextInput::make('reference')->disabled(),
                        TextInput::make('subject')->disabled()->visible(fn (?string $state): bool => filled($state)),
                        Textarea::make('message')->disabled()->rows(6)->columnSpanFull(),
                    ]),
            ]);
    }
}
