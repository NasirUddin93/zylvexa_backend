<?php

namespace App\Notifications\Shop;

use App\Models\Order;
use App\Models\ShopSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderPlacedNotification extends Notification implements ShouldQueue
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
        $symbol = ShopSetting::current()->currency_symbol;
        $frontendUrl = rtrim((string) config('app.frontend_url', 'https://zylvexa.com'), '/');

        $mail = (new MailMessage)
            ->subject(sprintf('[%s] Order received', $this->order->order_number))
            ->greeting("Hello {$this->order->customer_name},")
            ->line("Thank you for your order **{$this->order->order_number}**.")
            ->line('Your order is currently **Pending** review. We will confirm it shortly.')
            ->line("**Payment method:** {$this->order->payment_method_name}")
            ->line("**Total payable:** {$symbol}".number_format((float) $this->order->total_amount, 2));

        return $mail->action('View order status', "{$frontendUrl}/account/orders/{$this->order->order_number}");
    }
}
