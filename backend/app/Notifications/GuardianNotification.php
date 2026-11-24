<?php

namespace App\Notifications;

use App\Notifications\Sms\SmsChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A message to a guardian about a student. It is stored for the in-app list and also goes out by mail and
 * SMS when the channel is enabled and the guardian has an address. The dedupe key makes the event unique per
 * recipient: the database refuses a second notification with the same key.
 */
abstract class GuardianNotification extends Notification
{
    abstract public function kind(): string;

    abstract public function dedupeKey(): string;

    /**
     * @return array{title: string, body: string, data: array<string, mixed>}
     */
    abstract protected function content(): array;

    /**
     * The database channel comes first: a duplicate is refused there before anything else is sent.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if (config('school_notifications.channels.mail') && filled($notifiable->routeNotificationFor('mail'))) {
            $channels[] = 'mail';
        }
        if (config('school_notifications.channels.sms') && filled($notifiable->routeNotificationFor('sms'))) {
            $channels[] = SmsChannel::class;
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $content = $this->content();

        return ['kind' => $this->kind(), 'title' => $content['title'], 'body' => $content['body'], 'dedupe_key' => $this->dedupeKey()] + $content['data'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $content = $this->content();

        return (new MailMessage)->subject($content['title'])->greeting('السلام عليكم ورحمة الله وبركاته')->line($content['body']);
    }

    public function toSms(object $notifiable): string
    {
        $content = $this->content();

        return $content['title'].': '.$content['body'];
    }
}
