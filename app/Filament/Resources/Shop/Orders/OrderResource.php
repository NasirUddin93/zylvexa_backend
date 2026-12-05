<?php

namespace App\Filament\Resources\Shop\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Shop\Orders\Pages\ListOrders;
use App\Filament\Resources\Shop\Orders\Pages\ViewOrder;
use App\Models\Order;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Shop Management';

    protected static ?int $navigationSort = 15;

    protected static ?string $slug = 'shop/orders';

    protected static ?string $recordTitleAttribute = 'order_number';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Order::query()->open()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Grid::make(1)
                    ->columnSpan(2)
                    ->schema([
                        Section::make('Order Summary')
                            ->columns(3)
                            ->schema([
                                TextEntry::make('order_number')->copyable()->weight('bold'),
                                TextEntry::make('status')->badge(),
                                TextEntry::make('payment_status')->badge(),
                                TextEntry::make('created_at')->label('Placed')->dateTime(),
                                TextEntry::make('confirmed_at')->label('Confirmed')->dateTime()->placeholder('—'),
                                TextEntry::make('stock_deducted_at')->label('Stock deducted')->dateTime()->placeholder('Not yet'),
                            ]),
                        Section::make('Ordered Items')
                            ->schema([
                                RepeatableEntry::make('items')
                                    ->columns(4)
                                    ->schema([
                                        TextEntry::make('product_name')->label('Product')->weight('bold'),
                                        TextEntry::make('sku')->label('SKU')->color('gray'),
                                        TextEntry::make('quantity')->label('Qty'),
                                        TextEntry::make('line_total')->label('Line total'),
                                    ]),
                            ]),
                        Section::make('Order Status History')
                            ->schema([
                                RepeatableEntry::make('statusHistory')
                                    ->columns(4)
                                    ->schema([
                                        TextEntry::make('to_status')->label('Status')->badge(),
                                        TextEntry::make('actor.name')->label('By')->placeholder('System'),
                                        TextEntry::make('note')->label('Note')->placeholder('—'),
                                        TextEntry::make('created_at')->label('When')->dateTime(),
                                    ]),
                            ]),
                    ]),
                Grid::make(1)
                    ->columnSpan(1)
                    ->schema([
                        Section::make('Customer & Delivery')
                            ->schema([
                                TextEntry::make('customer_name')->weight('bold'),
                                TextEntry::make('customer_email')->copyable(),
                                TextEntry::make('customer_phone')->copyable(),
                                TextEntry::make('delivery_address')->label('Address'),
                                TextEntry::make('city'),
                                TextEntry::make('district'),
                                TextEntry::make('shipping_zone_name')->label('Delivery zone'),
                                TextEntry::make('order_notes')->label('Notes')->placeholder('—'),
                            ]),
                        Section::make('Payment & Totals')
                            ->schema([
                                TextEntry::make('payment_method_name')->label('Method'),
                                TextEntry::make('payment.transaction_reference')->label('Transaction ref')->placeholder('—'),
                                TextEntry::make('subtotal_amount')->label('Subtotal'),
                                TextEntry::make('discount_amount')->label('Product discount'),
                                TextEntry::make('shipping_amount')->label('Delivery charge'),
                                TextEntry::make('total_amount')->label('Total payable')->weight('bold'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('order_number')->searchable()->copyable()->weight('bold'),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('customer_name')
                    ->description(fn (Order $record): string => $record->customer_phone)
                    ->searchable(['customer_name', 'customer_email', 'customer_phone']),
                TextColumn::make('payment_method_name')->label('Payment')->toggleable(),
                TextColumn::make('payment_status')->badge(),
                TextColumn::make('total_amount')->label('Total')->sortable(),
                TextColumn::make('created_at')->label('Placed')->since()->dateTimeTooltip()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(OrderStatus::class)->multiple(),
                SelectFilter::make('payment_status')->options(PaymentStatus::class),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('from')->label('From'),
                        DatePicker::make('until')->label('Until'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $d): Builder => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, string $d): Builder => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
