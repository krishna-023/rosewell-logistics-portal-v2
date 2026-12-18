<?php

namespace App\Notifications;

use App\Models\DispatchLoad;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DriverLoadAssignedNotification extends Notification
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
            'kind' => 'load_assigned',
            'title' => 'New load assigned',
            'body' => 'Load '.($this->load->load_number ?: '#'.$this->load->id).' has been assigned to you.',
            'load_id' => $this->load->id,
            'load_number' => $this->load->load_number,
            'company' => $this->load->company,
            'pickup' => $this->load->pickup,
            'delivery' => $this->load->delivery,
            'url' => route('driver.loads.show', $this->load),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('New load assigned – Rosewell Logistics')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('A new load has been assigned to your driver account.')
            ->line('Load: '.($this->load->load_number ?: '#'.$this->load->id))
            ->line('Pickup: '.($this->load->pickup ?: 'Not provided'))
            ->line('Delivery: '.($this->load->delivery ?: 'Not provided'))
            ->action('View assigned load', route('driver.loads.show', $this->load))
            ->line('Please contact dispatch if any details need clarification.');
    }
}
