<?php

namespace App\Filament\Resources\Shop\InventoryTransactions;

use App\Enums\InventoryTransactionType;
use App\Filament\Resources\Shop\InventoryTransactions\Pages\ListInventoryTransactions;
use App\Models\InventoryTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class InventoryTransactionResource extends Resource
{
    protected static ?string $model = InventoryTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Shop Management';

    protected static ?string $navigationLabel = 'Inventory History';

    protected static ?int $navigationSort = 19;

    protected static ?string $slug = 'shop/inventory-history';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('product.name')->label('Product')->searchable()->weight('bold'),
                TextColumn::make('product.sku')->label('SKU')->searchable()->color('gray'),
                TextColumn::make('type')->badge(),
                TextColumn::make('quantity')->label('Delta'),
                TextColumn::make('stock_before')->label('Before'),
                TextColumn::make('stock_after')->label('After'),
                TextColumn::make('order.order_number')->label('Order')->placeholder('—')->searchable(),
                TextColumn::make('actor.name')->label('By')->placeholder('System'),
                TextColumn::make('note')->limit(50)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('type')->options(InventoryTransactionType::class),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryTransactions::route('/'),
        ];
    }
}
