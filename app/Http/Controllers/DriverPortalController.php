<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\DispatchLoad;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DriverPortalController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $request->user()->driverProfile;
        abort_unless($profile && $profile->active, 403);

        $base = DispatchLoad::query()->where('driver_profile_id', $profile->id);

        $stats = [
            'assigned' => (clone $base)->count(),
            'in_transit' => (clone $base)->where(function ($query) {
                $query->whereRaw("UPPER(COALESCE(status, '')) LIKE '%WAY%'")
                    ->orWhereRaw("UPPER(COALESCE(status, '')) LIKE '%AT DEL%'")
                    ->orWhereRaw("UPPER(COALESCE(status, '')) LIKE '%LOADED%'")
                    ->orWhereRaw("UPPER(COALESCE(status, '')) LIKE '%ETA%'");
            })->count(),
            'delivered' => (clone $base)->whereRaw("UPPER(COALESCE(status, '')) LIKE '%DELIVERED%'")->count(),
            'upcoming' => (clone $base)->whereDate('work_day', '>=', today()->toDateString())
                ->whereRaw("UPPER(COALESCE(status, '')) NOT LIKE '%DELIVERED%'")->count(),
        ];

        $loads = (clone $base)->orderByDesc('work_day')->orderByDesc('id')->paginate(15);
        $location = $request->user()->driverLocation;

        return view('driver.dashboard', compact('profile', 'stats', 'loads', 'location'));
    }

    public function show(Request $request, DispatchLoad $load): View
    {
        $profile = $request->user()->driverProfile;
        abort_unless($profile && $profile->active, 403);
        abort_unless((int) $load->driver_profile_id === (int) $profile->id, 404);

        $conversation = Conversation::query()
            ->where('driver_user_id', $request->user()->id)
            ->where('dispatch_load_id', $load->id)
            ->first();

        return view('driver.load-show', compact('load', 'conversation'));
    }
}
