<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dispatch_loads', 'driver_profile_id')) {
            Schema::table('dispatch_loads', function (Blueprint $table) {
                $table->foreignId('driver_profile_id')
                    ->nullable()
                    ->after('driver')
                    ->constrained('driver_profiles')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('dispatch_loads', 'driver_instructions')) {
            Schema::table('dispatch_loads', function (Blueprint $table) {
                $table->text('driver_instructions')->nullable();
            });
        }

        // Link historical text assignments only when a driver name matches
        // exactly one profile. Ambiguous names are deliberately left unlinked.
        $profiles = DB::table('driver_profiles')->select('id', 'driver_name')->get();
        foreach ($profiles as $profile) {
            $name = trim((string) $profile->driver_name);
            if ($name === '') {
                continue;
            }
            $matches = $profiles->filter(
                fn ($candidate) => mb_strtolower(trim((string) $candidate->driver_name)) === mb_strtolower($name)
            );
            if ($matches->count() !== 1) {
                continue;
            }

            DB::table('dispatch_loads')
                ->whereNull('driver_profile_id')
                ->whereRaw('LOWER(TRIM(driver)) = ?', [mb_strtolower($name)])
                ->update(['driver_profile_id' => $profile->id]);
        }

        if (! Schema::hasTable('driver_locations')) {
            Schema::create('driver_locations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->decimal('accuracy', 10, 2)->nullable();
                $table->decimal('heading', 7, 2)->nullable();
                $table->decimal('speed', 9, 2)->nullable();
                $table->timestamp('recorded_at')->nullable()->index();
                $table->boolean('sharing_enabled')->default(false)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('push_subscriptions')) {
            Schema::create('push_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('token', 4096)->unique();
                $table->string('platform', 40)->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'last_used_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('driver_locations');

        if (Schema::hasColumn('dispatch_loads', 'driver_instructions')) {
            Schema::table('dispatch_loads', function (Blueprint $table) {
                $table->dropColumn('driver_instructions');
            });
        }

        if (Schema::hasColumn('dispatch_loads', 'driver_profile_id')) {
            Schema::table('dispatch_loads', function (Blueprint $table) {
                $table->dropConstrainedForeignId('driver_profile_id');
            });
        }
    }
};
