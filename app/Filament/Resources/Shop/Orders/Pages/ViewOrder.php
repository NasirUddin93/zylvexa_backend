<?php

namespace App\Filament\Resources\Shop\Orders\Pages;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Shop\Orders\OrderResource;
use App\Models\Order;
use App\Services\Shop\OrderInventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('confirmOrder')
                ->label('Confirm & Deduct Stock')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (Order $record): bool => $record->status === OrderStatus::Pending)
                ->action(function (Order $record): void {
                    try {
                        app(OrderInventoryService::class)->confirm($record, auth()->user());
                        Notification::make()->title('Order confirmed & stock deducted')->success()->send();
                    } catch (RuntimeException $exception) {
                        Notification::make()->title('Cannot confirm order')->body($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('markProcessing')
                ->label('Mark Processing')
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->visible(fn (Order $record): bool => $record->status === OrderStatus::Confirmed)
                ->action(function (Order $record): void {
                    app(OrderInventoryService::class)->transition($record, OrderStatus::Processing, auth()->user(), 'Order moved to processing.');
                    Notification::make()->title('Order marked processing')->success()->send();
                }),
            Action::make('markShipped')
                ->label('Mark Shipped')
                ->icon(Heroicon::OutlinedTruck)
                ->visible(fn (Order $record): bool => $record->status === OrderStatus::Processing)
                ->action(function (Order $record): void {
                    app(OrderInventoryService::class)->transition($record, OrderStatus::Shipped, auth()->user(), 'Order shipped.');
                    Notification::make()->title('Order marked shipped')->success()->send();
                }),
            Action::make('markDelivered')
                ->label('Mark Delivered')
                ->icon(Heroicon::OutlinedHome)
                ->color('success')
                ->visible(fn (Order $record): bool => $record->status === OrderStatus::Shipped)
                ->action(function (Order $record): void {
                    app(OrderInventoryService::class)->transition($record, OrderStatus::Delivered, auth()->user(), 'Order delivered.');
                    Notification::make()->title('Order marked delivered')->success()->send();
                }),
            Action::make('verifyPayment')
                ->label('Mark Paid')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('info')
                ->requiresConfirmation()
                ->visible(fn (Order $record): bool => $record->payment_status !== PaymentStatus::Paid && $record->status !== OrderStatus::Cancelled)
                ->action(function (Order $record): void {
                    $record->update(['payment_status' => PaymentStatus::Paid]);
                    $record->payment()?->update([
                        'status' => PaymentStatus::Paid,
                        'verified_by' => auth()->id(),
                        'verified_at' => now(),
                    ]);
                    Notification::make()->title('Payment marked as paid')->success()->send();
                }),
            Action::make('overrideShipping')
                ->label('Override Shipping')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('gray')
                ->visible(fn (Order $record): bool => $record->status === OrderStatus::Pending)
                ->schema([
                    TextInput::make('shipping_amount')
                        ->numeric()
                        ->minValue(0)
                        ->default(fn (Order $record): string => (string) $record->shipping_amount)
                        ->required(),
                ])
                ->action(function (Order $record, array $data): void {
                    $shipping = (float) $data['shipping_amount'];
                    $total = (float) $record->subtotal_amount + $shipping;
                    $record->update([
                        'shipping_amount' => number_format($shipping, 2, '.', ''),
                        'shipping_overridden' => true,
                        'total_amount' => number_format($total, 2, '.', ''),
                    ]);
                    $record->payment()?->update(['amount' => number_format($total, 2, '.', '')]);
                    Notification::make()->title('Delivery charge updated')->success()->send();
                }),
            Action::make('cancelOrder')
                ->label('Cancel Order')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->outlined()
                ->visible(fn (Order $record): bool => $record->status->canTransitionTo(OrderStatus::Cancelled))
                ->schema([
                    Textarea::make('reason')->label('Cancellation reason')->required()->maxLength(500),
                ])
                ->action(function (Order $record, array $data): void {
                    try {
                        app(OrderInventoryService::class)->cancel($record, auth()->user(), (string) $data['reason']);
                        Notification::make()->title('Order cancelled')->success()->send();
                    } catch (RuntimeException $exception) {
                        Notification::make()->title('Cancellation failed')->body($exception->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
