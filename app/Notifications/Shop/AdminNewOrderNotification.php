<?php

namespace App\Notifications\Shop;

use App\Models\Order;
use App\Models\ShopSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminNewOrderNotification extends Notification implements ShouldQueue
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

        return (new MailMessage)
            ->subject(sprintf('[%s] New Shop Order (%s%s)', $this->order->order_number, $symbol, number_format((float) $this->order->total_amount, 2)))
            ->replyTo($this->order->customer_email, $this->order->customer_name)
            ->greeting('New eCommerce Order Received')
            ->line("**Order number:** {$this->order->order_number}")
            ->line("**Customer:** {$this->order->customer_name} ({$this->order->customer_email} / {$this->order->customer_phone})")
            ->line("**Delivery:** {$this->order->delivery_address}, {$this->order->city}, {$this->order->district}")
            ->line("**Payment:** {$this->order->payment_method_name}")
            ->line("**Total:** {$symbol}".number_format((float) $this->order->total_amount, 2))
            ->action('Review in Admin', url('/admin/shop/orders/'.$this->order->getKey()));
    }
}
