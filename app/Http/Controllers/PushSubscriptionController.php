<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:4096'],
            'platform' => ['nullable', 'string', 'max:40'],
        ]);

        PushSubscription::updateOrCreate(
            ['token' => $data['token']],
            [
                'user_id' => $request->user()->id,
                'platform' => $data['platform'] ?? 'web',
                'last_used_at' => now(),
            ]
        );

        return response()->json(['ok' => true, 'message' => 'This device is registered for push notifications.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:4096']]);
        $request->user()->pushSubscriptions()->where('token', $data['token'])->delete();

        return response()->json(['ok' => true]);
    }
}
