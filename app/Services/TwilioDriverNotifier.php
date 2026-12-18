<?php

namespace App\Services;

use App\Models\DriverProfile;
use App\Models\Message;
use App\Models\MessageDeliveryAttempt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class TwilioDriverNotifier
{
    public function notify(Message $message): void
    {
        $message->loadMissing(['conversation.driver.driverProfile', 'conversation.dispatchLoad']);
        $driver = $message->conversation->driver;
        $profile = $driver?->driverProfile;

        if (! $driver || ! $profile || ! $profile->active) {
            return;
        }

        if ($profile->sms_opt_in && filled($profile->phone_e164)) {
            $this->sendSms($message, $driver->name, $profile->phone_e164, $profile);
        }

        if ($profile->whatsapp_opt_in && filled($profile->whatsapp_phone_e164)) {
            $this->sendWhatsApp($message, $driver->name, $profile->whatsapp_phone_e164, $profile);
        }
    }

    private function sendSms(Message $message, string $driverName, string $to, DriverProfile $profile): void
    {
        $config = config('services.twilio');
        if (blank($config['account_sid'] ?? null) || blank($config['auth_token'] ?? null) || blank($config['sms_from'] ?? null)) {
            $this->log($message, 'sms', 'not_configured', null, 'Twilio SMS credentials or sender are missing.');
            return;
        }

        $loadNumber = $message->conversation->dispatchLoad?->load_number ?: 'Dispatch';
        $preview = Str::limit(trim((string) $message->body) ?: 'A new attachment was shared.', 260);
        $portalUrl = route('driver.messages.show', $message->conversation);
        $body = "Rosewell Logistics: New message for {$driverName} ({$loadNumber}). {$preview} Open the driver portal: {$portalUrl}";

        $this->postToTwilio($message, 'sms', [
            'To' => $to,
            'From' => $config['sms_from'],
            'Body' => $body,
        ], $config);
    }

    private function sendWhatsApp(Message $message, string $driverName, string $to, DriverProfile $profile): void
    {
        $config = config('services.twilio');
        if (blank($config['account_sid'] ?? null) || blank($config['auth_token'] ?? null) || blank($config['whatsapp_from'] ?? null)) {
            $this->log($message, 'whatsapp', 'not_configured', null, 'Twilio WhatsApp credentials or sender are missing.');
            return;
        }

        if (blank($config['whatsapp_content_sid'] ?? null)) {
            $this->log($message, 'whatsapp', 'not_configured', null, 'An approved WhatsApp Content Template SID is required for business-initiated notifications.');
            return;
        }

        $loadNumber = $message->conversation->dispatchLoad?->load_number ?: 'Dispatch';
        $preview = Str::limit(trim((string) $message->body) ?: 'A new attachment was shared.', 100);
        $portalUrl = route('driver.messages.show', $message->conversation);
        $variables = [
            '1' => $driverName,
            '2' => $loadNumber,
            '3' => $preview,
            '4' => $portalUrl,
        ];

        $from = str_starts_with($config['whatsapp_from'], 'whatsapp:')
            ? $config['whatsapp_from']
            : 'whatsapp:'.$config['whatsapp_from'];
        $to = str_starts_with($to, 'whatsapp:') ? $to : 'whatsapp:'.$to;

        $this->postToTwilio($message, 'whatsapp', [
            'To' => $to,
            'From' => $from,
            'ContentSid' => $config['whatsapp_content_sid'],
            'ContentVariables' => json_encode($variables, JSON_THROW_ON_ERROR),
        ], $config);
    }

    private function postToTwilio(Message $message, string $channel, array $payload, array $config): void
    {
        $attempt = MessageDeliveryAttempt::create([
            'message_id' => $message->id,
            'channel' => $channel,
            'status' => 'sending',
        ]);

        try {
            $response = Http::asForm()
                ->withBasicAuth($config['account_sid'], $config['auth_token'])
                ->connectTimeout(4)
                ->timeout(8)
                ->post('https://api.twilio.com/2010-04-01/Accounts/'.$config['account_sid'].'/Messages.json', $payload);

            if ($response->successful() && filled($response->json('sid'))) {
                $attempt->update([
                    'status' => 'accepted',
                    'provider_message_id' => $response->json('sid'),
                    'metadata' => ['provider_status' => $response->json('status')],
                ]);
                return;
            }

            $attempt->update([
                'status' => 'failed',
                'error_message' => Str::limit((string) ($response->json('message') ?: $response->body()), 1000),
                'metadata' => ['http_status' => $response->status(), 'provider_code' => $response->json('code')],
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $attempt->update([
                'status' => 'failed',
                'error_message' => Str::limit($exception->getMessage(), 1000),
            ]);
        }
    }

    private function log(Message $message, string $channel, string $status, ?string $providerId, ?string $error): void
    {
        MessageDeliveryAttempt::create([
            'message_id' => $message->id,
            'channel' => $channel,
            'status' => $status,
            'provider_message_id' => $providerId,
            'error_message' => $error,
        ]);
    }
}
