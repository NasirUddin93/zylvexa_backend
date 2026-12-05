<?php

namespace App\Filament\Resources\Shop\Categories\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class SpecificationDefinitionsRelationManager extends RelationManager
{
    protected static string $relationship = 'specificationDefinitions';

    protected static ?string $title = 'Technical specification fields';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('specification_group_id')
                    ->label('Group')
                    ->relationship('group', 'name')
                    ->searchable()
                    ->preload(),
                TextInput::make('name')
                    ->required()
                    ->maxLength(120)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state, string $operation): mixed => $operation === 'create' ? $set('code', Str::slug((string) $state, '_')) : null),
                TextInput::make('code')
                    ->required()
                    ->maxLength(120),
                TextInput::make('unit')
                    ->placeholder('e.g. DPI, mm/s, MHz')
                    ->maxLength(40),
                TextInput::make('sort_order')
                    ->numeric()
                    ->default(0),
                Toggle::make('is_filterable')
                    ->label('Filterable in future')
                    ->default(false),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('group.name')->label('Group')->placeholder('General'),
                TextColumn::make('name')->weight('bold'),
                TextColumn::make('unit')->placeholder('—'),
                IconColumn::make('is_filterable')->boolean()->label('Filterable'),
                TextColumn::make('sort_order'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
