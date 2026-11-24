<?php

namespace App\Notifications\Sms;

use Illuminate\Notifications\Notification;

class SmsChannel
{
    public function __construct(private readonly SmsGateway $gateway) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $to = $notifiable->routeNotificationFor('sms', $notification);
        if (! is_string($to) || trim($to) === '') {
            return;
        }

        $this->gateway->send($to, $notification->toSms($notifiable));
    }
}
