<?php

namespace App\Notifications;

use App\Models\DispatchLoad;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DriverLoadStatusNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly DispatchLoad $load)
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

    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'load_status',
            'title' => 'Load status updated',
            'body' => 'Load '.($this->load->load_number ?: '#'.$this->load->id).' is now: '.($this->load->status ?: 'Pending'),
            'load_id' => $this->load->id,
            'load_number' => $this->load->load_number,
            'status' => $this->load->status,
            'url' => route('driver.loads.show', $this->load),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Load status updated – Rosewell Logistics')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('The dispatch status for load '.($this->load->load_number ?: '#'.$this->load->id).' has changed.')
            ->line('New status: '.($this->load->status ?: 'Pending'))
            ->action('View load details', route('driver.loads.show', $this->load));
    }
}
