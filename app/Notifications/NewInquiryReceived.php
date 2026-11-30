<?php

namespace App\Notifications;

use App\Enums\InquiryType;
use App\Models\Inquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails the team about a new website inquiry. Queued so the API responds quickly.
 */
class NewInquiryReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Inquiry $inquiry) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $inquiry = $this->inquiry;
        $isQuote = $inquiry->type === InquiryType::Quote;

        $mail = (new MailMessage)
            ->subject(sprintf('[%s] New %s from %s', $inquiry->reference, strtolower($inquiry->type->label()), $inquiry->name))
            ->replyTo($inquiry->email, $inquiry->name)
            ->greeting('New '.strtolower($inquiry->type->label()))
            ->line('**Name:** '.self::plain($inquiry->name))
            ->line('**Email:** '.self::plain($inquiry->email));

        foreach (['company' => 'Company', 'phone' => 'Phone', 'country' => 'Country', 'subject' => 'Subject'] as $field => $label) {
            if ($inquiry->{$field}) {
                $mail->line("**{$label}:** ".self::plain($inquiry->{$field}));
            }
        }

        if ($isQuote) {
            $mail->line('**Interested in:** '.self::plain((string) $inquiry->interest))
                ->line('**Budget:** '.self::plain((string) $inquiry->budget))
                ->line('**Timeline:** '.self::plain((string) $inquiry->timeline));
        }

        return $mail
            ->line('**'.($isQuote ? 'Project details' : 'Message').':**')
            ->line(self::plain($inquiry->message))
            ->action('Open in admin', url('/admin/inquiries/'.$inquiry->getKey()));
    }

    /**
     * Escape Markdown so customer-provided text can't inject links or formatting
     * into the staff email. (HTML is already escaped by the mail template.)
     */
    public static function plain(string $value): string
    {
        return preg_replace('/([\\\\`*_{}\[\]()#+\-!|>~])/', '\\\\$1', $value) ?? '';
    }
}
