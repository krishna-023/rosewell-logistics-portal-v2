<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FirebasePushService
{
    public function sendToUser(User $user, string $title, string $body, string $url): void
    {
        $projectId = config('services.firebase.project_id');
        $encodedCredentials = config('services.firebase.service_account_base64');

        if (! $projectId || ! $encodedCredentials || ! class_exists(\Google\Client::class)) {
            return;
        }

        $credentialsJson = base64_decode($encodedCredentials, true);
        $credentials = $credentialsJson ? json_decode($credentialsJson, true) : null;
        if (! is_array($credentials) || empty($credentials['client_email']) || empty($credentials['private_key'])) {
            Log::warning('Firebase push is not configured: service account credentials are invalid.');
            return;
        }

        try {
            $client = new \Google\Client();
            $client->setAuthConfig($credentials);
            $client->addScope('https://www.googleapis.com/auth/firebase.messaging');
            $token = $client->fetchAccessTokenWithAssertion()['access_token'] ?? null;
            if (! $token) {
                Log::warning('Firebase push could not obtain an access token.');
                return;
            }

            foreach ($user->pushSubscriptions()->get() as $subscription) {
                $response = Http::withToken($token)->timeout(10)->post(
                    "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send",
                    [
                        'message' => [
                            'token' => $subscription->token,
                            'notification' => ['title' => $title, 'body' => $body],
                            'data' => ['url' => $url],
                            'webpush' => [
                                'fcm_options' => ['link' => $url],
                                'notification' => ['icon' => url('/images/pwa-192.png')],
                            ],
                        ],
                    ]
                );

                if ($response->status() === 404 || str_contains((string) $response->json('error.status'), 'NOT_FOUND')) {
                    $subscription->delete();
                } elseif (! $response->successful()) {
                    Log::warning('Firebase push delivery failed.', [
                        'user_id' => $user->id,
                        'status' => $response->status(),
                    ]);
                } else {
                    $subscription->forceFill(['last_used_at' => now()])->save();
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Firebase push could not be sent.', ['message' => $exception->getMessage()]);
        }
    }
}
