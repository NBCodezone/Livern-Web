<?php

namespace App\Notifications;

use App\Models\HouseholdAlert;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One alert or daily summary, delivered by email and/or mobile push per the household's settings. */
class HouseholdAlertNotification extends Notification
{
    public function __construct(public readonly HouseholdAlert $alert) {}

    public function via(object $notifiable): array
    {
        $rule = $this->alert->household->alertRule;
        $channels = [];
        if ($rule?->email_enabled) {
            $channels[] = 'mail';
        }
        if ($rule?->web_push_enabled) {
            $channels[] = FcmChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $household = $this->alert->household;

        return (new MailMessage)
            ->subject("{$household->name}: {$this->alert->title}")
            ->greeting($this->alert->title)
            ->line($this->alert->body)
            ->action('Open household', route('households.show', $household))
            ->line('LIVERN is a family monitoring service and is not an emergency response service.');
    }

    public function toFcm(object $notifiable): array
    {
        return [
            'title' => "{$this->alert->household->name}: {$this->alert->title}",
            'body' => $this->alert->body,
            'data' => [
                'alert_id' => (string) $this->alert->id,
                'household_id' => (string) $this->alert->household_id,
                'type' => $this->alert->type,
            ],
        ];
    }
}
