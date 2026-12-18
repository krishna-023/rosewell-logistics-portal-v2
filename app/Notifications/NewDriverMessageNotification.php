<?php

namespace App\Notifications;

use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewDriverMessageNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly Message $message)
    {
    }

    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if (in_array(config('mail.default'), ['smtp', 'ses', 'postmark', 'mailgun', 'sendmail', 'failover'], true)) {
            $channels[] = 'mail';
        }
        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $conversation = $this->message->conversation;
        $url = $notifiable->role === 'driver'
            ? route('driver.messages.show', $conversation)
            : route('dispatch.messages.show', $conversation);

        return (new MailMessage())
            ->subject('New Rosewell Logistics message')
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->message->sender_name.' sent you a new message.')
            ->line(mb_strimwidth($this->message->body ?: 'An attachment was shared.', 0, 300, '…'))
            ->action('Open conversation', $url)
            ->line('Please sign in to the Rosewell Logistics portal to reply.');
    }

    public function toDatabase(object $notifiable): array
    {
        $conversation = $this->message->conversation;
        $driver = $conversation->driver;
        $load = $conversation->dispatchLoad;
        $preview = $this->message->body ?: 'Sent an attachment';

        return [
            'kind' => 'new_message',
            'title' => 'New Rosewell message',
            'body' => mb_strimwidth($preview, 0, 140, '…'),
            'message_id' => $this->message->id,
            'conversation_id' => $conversation->id,
            'sender_name' => $this->message->sender_name,
            'driver_name' => $driver?->driverProfile?->driver_name ?? $driver?->name ?? 'Driver',
            'load_number' => $load?->load_number,
            'preview' => mb_strimwidth($preview, 0, 140, '…'),
            'url' => $notifiable->role === 'driver'
                ? route('driver.messages.show', $conversation)
                : route('dispatch.messages.show', $conversation),
        ];
    }
}
