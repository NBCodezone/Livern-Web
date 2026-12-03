<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\FcmClient;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class FcmChannel
{
    public function __construct(private readonly FcmClient $client) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toFcm')) {
            return;
        }
        if (! $this->client->isConfigured()) {
            Log::info('Push skipped: FCM is not configured.');

            return;
        }

        $message = $notification->toFcm($notifiable);
        foreach ($notifiable->pushTokens as $pushToken) {
            $result = $this->client->send($pushToken->token, $message['title'], $message['body'], $message['data'] ?? []);
            if ($result === FcmClient::INVALID_TOKEN) {
                $pushToken->delete();
            } elseif ($result === FcmClient::SENT) {
                $pushToken->forceFill(['last_used_at' => now()])->save();
            }
        }
    }
}
