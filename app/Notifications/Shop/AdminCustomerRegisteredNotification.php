<?php

namespace App\Notifications\Shop;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminCustomerRegisteredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public User $customer) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("New Shop Customer Registered: {$this->customer->name}")
            ->greeting('New Customer Registration')
            ->line("**Name:** {$this->customer->name}")
            ->line("**Email:** {$this->customer->email}")
            ->line('**Phone:** '.($this->customer->phone ?? '—'))
            ->action('View Customers', url('/admin/shop/customers'));
    }
}
