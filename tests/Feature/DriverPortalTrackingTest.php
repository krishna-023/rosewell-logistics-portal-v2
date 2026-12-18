<?php

namespace Tests\Feature;

use App\Models\DispatchLoad;
use App\Models\DriverLocation;
use App\Models\DriverProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DriverPortalTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_driver_only_sees_loads_assigned_to_their_own_profile(): void
    {
        $driverOne = $this->makeDriver('Alex Driver', 'alex.driver@example.test');
        $driverTwo = $this->makeDriver('Jordan Driver', 'jordan.driver@example.test');

        $ownLoad = DispatchLoad::create([
            'work_day' => today()->toDateString(),
            'driver' => 'Alex Driver',
            'company' => 'Own Freight',
            'load_number' => 'OWN-100',
            'pickup' => 'Mississauga, ON',
            'delivery' => 'Toronto, ON',
        ]);
        $otherLoad = DispatchLoad::create([
            'work_day' => today()->toDateString(),
            'driver' => 'Jordan Driver',
            'company' => 'Other Freight',
            'load_number' => 'OTHER-200',
            'pickup' => 'Brampton, ON',
            'delivery' => 'Ottawa, ON',
        ]);

        $this->assertSame($driverOne->driverProfile->id, $ownLoad->fresh()->driver_profile_id);
        $this->assertSame($driverTwo->driverProfile->id, $otherLoad->fresh()->driver_profile_id);

        $this->actingAs($driverOne)->get(route('driver.dashboard'))
            ->assertOk()
            ->assertSee('OWN-100')
            ->assertDontSee('OTHER-200');

        $this->actingAs($driverOne)->get(route('driver.loads.show', $otherLoad))
            ->assertNotFound();
    }

    public function test_driver_can_enable_location_sharing_and_dispatch_can_view_latest_position(): void
    {
        $driver = $this->makeDriver('GPS Driver', 'gps.driver@example.test');
        $admin = User::create([
            'name' => 'Dispatch Admin',
            'email' => 'gps.admin@example.test',
            'password' => 'long-test-password',
            'role' => 'admin',
        ]);

        $this->actingAs($driver)->postJson(route('driver.location.sharing'), ['enabled' => true])
            ->assertOk()
            ->assertJsonPath('sharing_enabled', true);

        $this->postJson(route('driver.location.update'), [
            'latitude' => 43.6532,
            'longitude' => -79.3832,
            'accuracy' => 12.5,
            'heading' => 90,
            'speed' => 8.2,
        ])->assertOk();

        $this->assertDatabaseHas('driver_locations', [
            'user_id' => $driver->id,
            'sharing_enabled' => true,
        ]);

        $this->actingAs($admin)->getJson(route('dispatch.tracking.locations'))
            ->assertOk()
            ->assertJsonPath('locations.0.driver', 'GPS Driver')
            ->assertJsonPath('locations.0.latitude', 43.6532);
    }

    public function test_driver_cannot_view_tracking_map_or_other_drivers_location_endpoint(): void
    {
        $driver = $this->makeDriver('Private Driver', 'private.driver@example.test');

        $this->actingAs($driver)->get(route('dispatch.tracking'))->assertForbidden();
        $this->actingAs($driver)->getJson(route('dispatch.tracking.locations'))->assertForbidden();
    }

    public function test_driver_can_stop_location_sharing(): void
    {
        $driver = $this->makeDriver('Stop Driver', 'stop.driver@example.test');
        DriverLocation::create([
            'user_id' => $driver->id,
            'latitude' => 43.6,
            'longitude' => -79.8,
            'recorded_at' => now(),
            'sharing_enabled' => true,
        ]);

        $this->actingAs($driver)->postJson(route('driver.location.sharing'), ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('sharing_enabled', false);

        $this->assertDatabaseHas('driver_locations', [
            'user_id' => $driver->id,
            'sharing_enabled' => false,
        ]);
    }

    private function makeDriver(string $name, string $email): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'driver-password-123',
            'role' => 'driver',
        ]);

        $user->driverProfile()->create([
            'driver_name' => $name,
            'active' => true,
        ]);

        return $user->fresh(['driverProfile']);
    }
}
