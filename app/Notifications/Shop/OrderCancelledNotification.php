<?php

namespace App\Notifications\Shop;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderCancelledNotification extends Notification implements ShouldQueue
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

        $mail = (new MailMessage)
            ->subject(sprintf('[%s] Order cancelled', $this->order->order_number))
            ->greeting("Hello {$this->order->customer_name},")
            ->line("Your order **{$this->order->order_number}** has been cancelled.");

        if (filled($this->order->cancellation_reason)) {
            $mail->line("**Reason:** {$this->order->cancellation_reason}");
        }

        return $mail->action('View order history', "{$frontendUrl}/account/orders/{$this->order->order_number}");
    }
}
