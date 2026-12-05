<?php

namespace App\Filament\Resources\Shop\Customers;

use App\Filament\Resources\Shop\Customers\Pages\ListCustomers;
use App\Filament\Resources\Shop\Customers\Pages\ViewCustomer;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CustomerResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Shop Management';

    protected static ?string $navigationLabel = 'Customers';

    protected static ?string $modelLabel = 'customer';

    protected static ?int $navigationSort = 16;

    protected static ?string $slug = 'shop/customers';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_admin', false);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Profile')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')->weight('bold'),
                        TextEntry::make('email')->copyable(),
                        TextEntry::make('phone')->copyable()->placeholder('—'),
                        TextEntry::make('created_at')->label('Registered')->dateTime(),
                    ]),
                Section::make('Saved Delivery Addresses')
                    ->schema([
                        RepeatableEntry::make('addresses')
                            ->columns(2)
                            ->schema([
                                TextEntry::make('label')->weight('bold'),
                                TextEntry::make('recipient_name'),
                                TextEntry::make('phone'),
                                TextEntry::make('address_line'),
                                TextEntry::make('city'),
                                TextEntry::make('district'),
                            ]),
                    ]),
                Section::make('Orders')
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('orders')
                            ->columns(4)
                            ->schema([
                                TextEntry::make('order_number')->weight('bold'),
                                TextEntry::make('status')->badge(),
                                TextEntry::make('total_amount'),
                                TextEntry::make('created_at')->dateTime(),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold'),
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('phone')->searchable()->placeholder('—'),
                TextColumn::make('orders_count')->counts('orders')->label('Orders'),
                TextColumn::make('created_at')->label('Registered')->since()->dateTimeTooltip()->sortable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'view' => ViewCustomer::route('/{record}'),
        ];
    }
}
