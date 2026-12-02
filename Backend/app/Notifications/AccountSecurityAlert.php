<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a member by email that their password or email address was just changed, so an unexpected change is noticed.
 */
class AccountSecurityAlert extends Notification
{
    use Queueable;

    public function __construct(
        public string $subject,
        public string $message,
        public string $name,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject)
            ->greeting("Hello {$this->name},")
            ->line($this->message)
            ->line('If you made this change, no action is needed. If you didn’t, contact the FaithNova team right away.');
    }
}
