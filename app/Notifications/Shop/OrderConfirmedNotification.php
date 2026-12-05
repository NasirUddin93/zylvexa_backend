<?php

namespace App\Notifications\Shop;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderConfirmedNotification extends Notification implements ShouldQueue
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

        return (new MailMessage)
            ->subject(sprintf('[%s] Order confirmed', $this->order->order_number))
            ->greeting("Hello {$this->order->customer_name},")
            ->line("Great news! Your order **{$this->order->order_number}** has been confirmed and stock has been allocated.")
            ->line('We will notify you again as soon as your hardware ships.')
            ->action('Track your order', "{$frontendUrl}/account/orders/{$this->order->order_number}");
    }
}
