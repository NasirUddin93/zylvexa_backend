<?php

namespace App\Filament\Resources\Inquiries\RelationManagers;

use App\Models\InquiryNote;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Internal notes the team keeps about an inquiry (never shown to the customer).
 */
class NotesRelationManager extends RelationManager
{
    protected static string $relationship = 'notes';

    protected static ?string $title = 'Internal notes';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('body')
                    ->label('Note')
                    ->required()
                    ->rows(4)
                    ->maxLength(5000)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('body')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('body')
                    ->label('Note')
                    ->wrap(),
                TextColumn::make('author.name')
                    ->label('By')
                    ->placeholder('Deleted user'),
                TextColumn::make('created_at')
                    ->label('Added')
                    ->since()
                    ->dateTimeTooltip(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add note')
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'user_id' => auth()->id()]),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (InquiryNote $record): bool => $record->user_id === auth()->id()),
                DeleteAction::make()->visible(fn (InquiryNote $record): bool => $record->user_id === auth()->id()),
            ]);
    }
}
