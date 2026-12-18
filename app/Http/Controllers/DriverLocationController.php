<?php

namespace App\Http\Controllers;

use App\Models\DispatchLoad;
use App\Models\DriverProfile;
use App\Models\DriverLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DriverLocationController extends Controller
{
    public function enableSharing(Request $request): JsonResponse
    {
        $this->assertActiveDriver($request);

        $location = DriverLocation::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['sharing_enabled' => false]
        );
        if ($request->boolean('enabled')) {
            $location->forceFill(['sharing_enabled' => true])->save();
        } else {
            // Stop sharing and erase the last precise coordinates from the live-location record.
            $location->forceFill([
                'sharing_enabled' => false,
                'latitude' => null,
                'longitude' => null,
                'accuracy' => null,
                'heading' => null,
                'speed' => null,
                'recorded_at' => null,
            ])->save();
        }

        return response()->json([
            'ok' => true,
            'sharing_enabled' => $location->sharing_enabled,
            'message' => $location->sharing_enabled
                ? 'Location sharing is enabled. Keep this page open while sharing.'
                : 'Location sharing is stopped.',
        ]);
    }

    public function updateLocation(Request $request): JsonResponse
    {
        $this->assertActiveDriver($request);

        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'between:0,10000'],
            'heading' => ['nullable', 'numeric', 'between:0,360'],
            'speed' => ['nullable', 'numeric', 'between:0,150'],
        ]);

        $location = DriverLocation::where('user_id', $request->user()->id)->first();
        abort_unless($location && $location->sharing_enabled, 409, 'Enable location sharing before sending GPS updates.');

        $location->update($data + ['recorded_at' => now()]);

        return response()->json([
            'ok' => true,
            'recorded_at' => $location->recorded_at?->toIso8601String(),
        ]);
    }

    public function map(): View
    {
        return view('dispatch.tracking');
    }

    public function locations(): JsonResponse
    {
        // Expire abandoned sharing sessions after 30 minutes without a GPS fix.
        DriverLocation::query()
            ->where('sharing_enabled', true)
            ->where(function ($query) {
                $query->whereNull('recorded_at')->orWhere('recorded_at', '<', now()->subMinutes(30));
            })
            ->update([
                'sharing_enabled' => false,
                'latitude' => null,
                'longitude' => null,
                'accuracy' => null,
                'heading' => null,
                'speed' => null,
                'recorded_at' => null,
                'updated_at' => now(),
            ]);

        $profiles = DriverProfile::query()
            ->where('active', true)
            ->with(['user.driverLocation', 'loads' => fn ($query) => $query->orderByDesc('work_day')->orderByDesc('id')])
            ->orderBy('driver_name')
            ->get();

        $items = $profiles->map(function (DriverProfile $profile) {
            $location = $profile->user?->driverLocation;
            if (! $location || ! $location->sharing_enabled || $location->latitude === null || $location->longitude === null) {
                return null;
            }

            $load = $profile->loads->first();
            $recordedAt = $location->recorded_at;
            return [
                'driver' => $profile->driver_name,
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'accuracy' => $location->accuracy,
                'heading' => $location->heading,
                'speed' => $location->speed,
                'recorded_at' => $recordedAt?->toIso8601String(),
                'age_seconds' => $recordedAt ? max(0, $recordedAt->diffInSeconds(now())) : null,
                'stale' => ! $recordedAt || $recordedAt->lt(now()->subMinutes(5)),
                'load' => $load ? [
                    'number' => $load->load_number,
                    'company' => $load->company,
                    'status' => $load->status,
                    'pickup' => $load->pickup,
                    'delivery' => $load->delivery,
                ] : null,
            ];
        })->filter()->values();

        return response()->json(['locations' => $items, 'generated_at' => now()->toIso8601String()]);
    }

    private function assertActiveDriver(Request $request): void
    {
        abort_unless($request->user()?->isDriver() && $request->user()->driverProfile?->active, 403);
    }
}
