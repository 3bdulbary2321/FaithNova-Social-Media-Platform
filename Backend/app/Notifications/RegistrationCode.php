<?php

namespace App\Notifications;

use App\Models\PendingRegistration;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails the one-time code that proves a new member owns the address they signed up with.
 */
class RegistrationCode extends Notification
{
    use Queueable;

    public function __construct(
        public string $code,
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
            ->subject("{$this->code} is your FaithNova verification code")
            ->greeting("Welcome to FaithNova, {$this->name}!")
            ->line('Enter this code to confirm your email address and finish creating your account:')
            ->line("**{$this->code}**")
            ->line('The code expires in '.PendingRegistration::CODE_LIFETIME_MINUTES.' minutes.')
            ->line('If you didn’t try to create a FaithNova account, you can safely ignore this email.');
    }
}
