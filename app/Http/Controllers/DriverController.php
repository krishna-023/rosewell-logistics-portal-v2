<?php

namespace App\Http\Controllers;

use App\Models\DriverProfile;
use App\Models\DispatchLoad;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DriverController extends Controller
{
    public function index(Request $request): View
    {
        $query = DriverProfile::with('user')->orderBy('driver_name');
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function ($profile) use ($term) {
                $profile->where('driver_name', 'like', $term)
                    ->orWhere('phone_e164', 'like', $term)
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $term)->orWhere('email', 'like', $term));
            });
        }
        if ($request->input('status') === 'active') $query->where('active', true);
        elseif ($request->input('status') === 'inactive') $query->where('active', false);

        return view('dispatch.drivers.index', [
            'drivers' => $query->paginate(30)->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $this->validateNotificationPhones($data);

        DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['driver_name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => 'driver',
            ]);

            $profile = $user->driverProfile()->create($this->profileData($data));
            DispatchLoad::query()
                ->whereNull('driver_profile_id')
                ->whereRaw('LOWER(TRIM(driver)) = ?', [mb_strtolower(trim($profile->driver_name))])
                ->update(['driver_profile_id' => $profile->id]);
        });

        return back()->with('status', 'Driver portal account created. Share the temporary password securely.');
    }

    public function update(Request $request, DriverProfile $driver): RedirectResponse
    {
        $data = $this->validated($request, false, $driver->user_id, $driver->id);
        $this->validateNotificationPhones($data);
        $data['active'] = $request->boolean('active');

        DB::transaction(function () use ($data, $driver) {
            $driver->user->name = $data['driver_name'];
            $driver->user->email = $data['email'];
            if (filled($data['password'] ?? null)) {
                $driver->user->password = $data['password'];
            }
            $driver->user->save();
            $driver->update($this->profileData($data));
            DispatchLoad::query()
                ->where('driver_profile_id', $driver->id)
                ->update(['driver' => $data['driver_name']]);
        });

        return back()->with('status', 'Driver account and notification preferences updated.');
    }

    /** Revoke driver login and deactivate while preserving load/message history. */
    public function destroy(DriverProfile $driver): RedirectResponse
    {
        DB::transaction(function () use ($driver) {
            $driver->update(['active' => false, 'sms_opt_in' => false, 'whatsapp_opt_in' => false]);
            if ($driver->user) {
                $driver->user->forceFill([
                    'password' => Str::random(72),
                    'remember_token' => Str::random(60),
                ])->save();
            }
        });

        return back()->with('status', 'Driver access revoked and profile deactivated. Historical loads and messages were retained.');
    }

    private function validated(Request $request, bool $creating, ?int $ignoreUserId = null, ?int $ignoreProfileId = null): array
    {
        $passwordRules = $creating
            ? ['required', 'string', 'min:12', 'confirmed']
            : ['nullable', 'string', 'min:12', 'confirmed'];

        $data = $request->validate([
            'driver_name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($ignoreUserId)],
            'phone_e164' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/'],
            'whatsapp_phone_e164' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/'],
            'password' => $passwordRules,
            'password_confirmation' => [$creating ? 'required' : 'nullable', 'string'],
            'sms_opt_in' => ['sometimes', 'boolean'],
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ], [
            'phone_e164.regex' => 'Use international phone format, for example +14165551234.',
            'whatsapp_phone_e164.regex' => 'Use international WhatsApp format, for example +14165551234.',
        ]);

        $duplicateName = DriverProfile::query()
            ->whereRaw('LOWER(TRIM(driver_name)) = ?', [mb_strtolower(trim($data['driver_name']))])
            ->when($ignoreProfileId, fn ($query) => $query->where('id', '<>', $ignoreProfileId))
            ->exists();

        if ($duplicateName) {
            throw ValidationException::withMessages([
                'driver_name' => 'Each driver portal account must have a unique display name so loads can be assigned safely.',
            ]);
        }

        return $data;
    }

    private function validateNotificationPhones(array $data): void
    {
        if (($data['sms_opt_in'] ?? false) && blank($data['phone_e164'] ?? null)) {
            throw ValidationException::withMessages(['phone_e164' => 'Add the driver mobile number before enabling SMS notifications.']);
        }
        if (($data['whatsapp_opt_in'] ?? false) && blank($data['whatsapp_phone_e164'] ?? null)) {
            throw ValidationException::withMessages(['whatsapp_phone_e164' => 'Add the driver WhatsApp number before enabling WhatsApp notifications.']);
        }
    }

    private function profileData(array $data): array
    {
        return [
            'driver_name' => $data['driver_name'],
            'phone_e164' => $data['phone_e164'] ?? null,
            'whatsapp_phone_e164' => $data['whatsapp_phone_e164'] ?? null,
            'sms_opt_in' => (bool) ($data['sms_opt_in'] ?? false),
            'whatsapp_opt_in' => (bool) ($data['whatsapp_opt_in'] ?? false),
            'active' => (bool) ($data['active'] ?? true),
        ];
    }
}
