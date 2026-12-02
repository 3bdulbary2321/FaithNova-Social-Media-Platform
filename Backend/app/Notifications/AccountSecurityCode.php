<?php

namespace App\Notifications;

use App\Models\AccountVerificationCode;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails the one-time code that confirms a password change, an email change or deleting the account.
 */
class AccountSecurityCode extends Notification
{
    use Queueable;

    /** @var array<string, string> */
    protected const ACTIONS = [
        AccountVerificationCode::PURPOSE_PASSWORD => 'change your password',
        AccountVerificationCode::PURPOSE_EMAIL => 'use this email address for your FaithNova account',
        AccountVerificationCode::PURPOSE_DELETE => 'permanently delete your FaithNova account',
    ];

    public function __construct(
        public string $code,
        public string $purpose,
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
        $action = self::ACTIONS[$this->purpose] ?? 'confirm a change to your account';

        return (new MailMessage)
            ->subject("{$this->code} is your FaithNova security code")
            ->greeting("Hello {$this->name},")
            ->line("Enter this code to {$action}:")
            ->line("**{$this->code}**")
            ->line('The code expires in '.AccountVerificationCode::CODE_LIFETIME_MINUTES.' minutes.')
            ->line('If you didn’t ask for this, you can ignore this email — nothing changes without the code. Consider changing your password if you think someone else has access to your account.');
    }
}
