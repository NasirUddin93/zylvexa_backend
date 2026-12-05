<?php

namespace App\Notifications\Shop;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminCancellationRequestedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Order $order,
        public ?string $reason = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(sprintf('[%s] Order cancellation notice', $this->order->order_number))
            ->greeting('Customer Order Cancellation')
            ->line("**Order number:** {$this->order->order_number}")
            ->line("**Customer:** {$this->order->customer_name} ({$this->order->customer_email})")
            ->line("**Current status:** {$this->order->status->getLabel()}");

        if (filled($this->reason)) {
            $mail->line("**Reason:** {$this->reason}");
        }

        return $mail->action('Open Order in Admin', url('/admin/shop/orders/'.$this->order->getKey()));
    }
}
