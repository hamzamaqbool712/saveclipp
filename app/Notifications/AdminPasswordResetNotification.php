<?php

namespace App\Notifications;

use App\Services\SiteBrandingService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminPasswordResetNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $resetUrl) {}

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
            ->subject('Reset your '.app(SiteBrandingService::class)->name().' admin password')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('Use the button below to reset your administrator password.')
            ->action('Reset admin password', $this->resetUrl)
            ->line('This link will expire shortly. If you did not request it, no action is required.');
    }
}
