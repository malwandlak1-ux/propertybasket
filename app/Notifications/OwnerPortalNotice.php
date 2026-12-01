<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Bell + email notices around the Property Owner portal: a quote waiting for
 * the owner's approval, the owner's decision (to the agency), a payout made,
 * work that went ahead under the owner's limit or as an emergency, and an
 * owner changing their bank details (to the agency).
 */
class OwnerPortalNotice extends Notification
{
    use Queueable;

    /** @param 'success'|'warning'|'danger'|'brand'|'muted' $tone */
    public function __construct(
        public string $title,
        public string $body,
        public string $href,
        public string $tone = 'brand',
        public ?string $action = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->greeting('Hi ' . $notifiable->name . ',')
            ->line($this->body)
            ->action($this->action ?? 'Open Property Basket', url($this->href))
            ->salutation('— Property Basket');
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'href' => $this->href, 'tone' => $this->tone];
    }
}
