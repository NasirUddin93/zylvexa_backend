<?php

namespace App\Notifications\Shop;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderStatusChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Order $order) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontendUrl = rtrim((string) config('app.frontend_url', 'https://zylvexa.com'), '/');
        $statusLabel = $this->order->status->getLabel();

        return (new MailMessage)
            ->subject(sprintf('[%s] Order %s', $this->order->order_number, strtolower($statusLabel)))
            ->greeting("Hello {$this->order->customer_name},")
            ->line("Your order **{$this->order->order_number}** is now **{$statusLabel}**.")
            ->action('View order details', "{$frontendUrl}/account/orders/{$this->order->order_number}");
    }
}
