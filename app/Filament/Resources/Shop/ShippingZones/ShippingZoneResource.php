<?php

namespace App\Filament\Resources\Shop\ShippingZones;

use App\Filament\Resources\Shop\ShippingZones\Pages\ManageShippingZones;
use App\Models\ShippingZone;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ShippingZoneResource extends Resource
{
    protected static ?string $model = ShippingZone::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Shop Management';

    protected static ?string $navigationLabel = 'Shipping Settings';

    protected static ?int $navigationSort = 18;

    protected static ?string $slug = 'shop/shipping-zones';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->required()->maxLength(120),
                TextInput::make('code')->required()->maxLength(40)->unique(ignoreRecord: true),
                TextInput::make('charge')->numeric()->minValue(0)->required(),
                TextInput::make('free_above_amount')->label('Free delivery above (optional)')->numeric()->minValue(0),
                TextInput::make('estimated_days')->placeholder('e.g. 1-2 business days')->maxLength(60),
                TextInput::make('sort_order')->numeric()->default(0),
                Toggle::make('is_active')->label('Active')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->weight('bold'),
                TextColumn::make('code')->badge()->color('gray'),
                TextColumn::make('charge')->numeric(decimalPlaces: 2),
                TextColumn::make('free_above_amount')->numeric(decimalPlaces: 2)->placeholder('—'),
                TextColumn::make('estimated_days')->placeholder('—'),
                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageShippingZones::route('/'),
        ];
    }
}
