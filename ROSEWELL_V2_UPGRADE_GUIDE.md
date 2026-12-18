# Rosewell Logistics Portal V2 — Driver Loads, Live Tracking and PWA

This upgrade adds a private driver load dashboard, driver-controlled GPS sharing, a dispatcher live map, installable PWA support, Firebase push notifications, and optional SMTP email notifications.

## What was added

- Drivers see only loads linked to their own `driver_profiles` record.
- The legacy `dispatch_loads.driver` text field is retained for compatibility.
- New `driver_profile_id` and `driver_instructions` columns are added by an additive migration.
- Historical load names are linked only when they exactly match one unique driver profile name (case-insensitive and trimmed).
- Driver dashboard: assigned loads, pickup/delivery, dispatch status, driver instructions and load details.
- Dispatchers/admins get `/dispatch/tracking` with a Leaflet/OpenStreetMap map.
- Drivers explicitly start and stop GPS sharing. The map only returns locations with sharing enabled.
- Location rows store the latest position only; this version does not retain a route history.
- PWA manifest, app icons, offline page and service worker.
- Firebase Cloud Messaging token registration and FCM HTTP v1 delivery when configured.
- Database notifications remain enabled. SMTP email is used for new messages and new load assignments when mail is configured.

## Local setup

1. Use PHP 8.2 or newer with the extensions required by Laravel and PhpSpreadsheet.
2. Copy `.env.example` to `.env`.
3. For local SQLite:
   - `DB_CONNECTION=sqlite`
   - `DB_DATABASE=database/database.sqlite`
   - Create the empty file if it does not exist.
4. Run:
   ```bash
   composer install
   php artisan key:generate
   php artisan migrate
   php artisan serve
   ```
5. Create an admin account using your normal safe provisioning process. Do not commit `.env`.

## Existing load assignment behaviour

When a dispatcher enters a driver name that exactly matches one active Driver Profile, the load is linked to that profile. The existing text `driver` field is retained. Names that match multiple active profiles are rejected as ambiguous. A free-text name with no matching profile remains unlinked and will not appear in any driver's dashboard.

When a new driver profile is created, existing unlinked loads with an exact matching driver name are linked. The migration also backfills exact unique matches for records already in the database when the migration runs.

For imported loads, the `DispatchLoad` model saving hook also attempts an exact active-profile match. Create driver profiles before importing old load records for the best automatic matching result.

## New routes

### Driver
- `GET /driver/dashboard`
- `GET /driver/loads/{load}`
- `POST /driver/location/sharing`
- `POST /driver/location`
- `POST /driver/push-subscriptions`
- `DELETE /driver/push-subscriptions`

### Dispatch staff
- `GET /dispatch/tracking`
- `GET /dispatch/tracking/locations`
- `POST /dispatch/push-subscriptions`
- `DELETE /dispatch/push-subscriptions`

All driver routes are authenticated and role-protected. A driver can only open a load whose `driver_profile_id` matches their own profile. Dispatch tracking endpoints require admin or dispatcher access.

## GPS behaviour and privacy

- Location sharing is OFF by default.
- The driver must tap **Start sharing** and grant browser location permission.
- The driver can tap **Stop sharing** at any time.
- Dispatch sees only locations whose `sharing_enabled` flag is true.
- The map shows a stale marker when the last GPS update is older than five minutes. A sharing session with no GPS fix for 30 minutes expires and its coordinates are cleared.
- Stopping sharing or logging out clears the saved coordinates.
- The PWA/browser may suspend location updates when the app is backgrounded or the phone locks. Continuous background tracking is not guaranteed by a browser PWA. For reliable always-on background tracking, build and distribute a native mobile app with the required OS permissions and consent flow.
- This implementation stores the latest position only. It does not create a movement history.

## PWA installation

The site must be served over HTTPS for production installation and GPS permission.

- Android: open the site in Chrome and choose Install app / Add to Home screen.
- iPhone: open the site in Safari, tap Share, then Add to Home Screen.
- Push on iOS requires a supported iOS version and the web app installed to the Home Screen.

## Firebase push configuration (optional)

Create a Firebase project and register a Web App. Enable Firebase Cloud Messaging and generate a Web Push VAPID key.

Set these environment variables in Render:

```env
FIREBASE_PROJECT_ID=
FIREBASE_WEB_API_KEY=
FIREBASE_AUTH_DOMAIN=
FIREBASE_MESSAGING_SENDER_ID=
FIREBASE_APP_ID=
FIREBASE_VAPID_KEY=
FIREBASE_SERVICE_ACCOUNT_BASE64=
```

`FIREBASE_SERVICE_ACCOUNT_BASE64` must contain the base64 encoding of the Firebase service-account JSON. The service account needs permission to send Firebase Cloud Messaging messages. Never commit the JSON key or its unencoded contents.

The web Firebase config and VAPID key are public client configuration; the service-account private key is secret.

## Email notifications (optional)

Configure a real SMTP provider in Render:

```env
MAIL_MAILER=smtp
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_SCHEME=tls
MAIL_FROM_ADDRESS=
MAIL_FROM_NAME="Rosewell Logistics Inc."
```

The default `.env.example` uses the `log` mailer so local development does not send real email. Database notifications continue to work without SMTP.

## Map provider

The tracking map uses Leaflet and OpenStreetMap tiles and does not require a Google Maps API key. OpenStreetMap attribution is displayed on the map. Use a commercial tile provider if your usage grows beyond the public tile service's fair-use policy.

## New database deployment and existing-data copy

This package does not contain your live production database or its records. The new PostgreSQL database starts empty unless you restore a backup into it.

If you want V2 to start with the previous website's users, drivers, loads, invoices, conversations and messages, the safer path is:

1. Create a new, empty Render PostgreSQL database.
2. Take a full backup of the old PostgreSQL database.
3. Restore that backup into the new database while the new database is still empty.
4. Configure V2 with the new database's connection URL.
5. Deploy V2. Its Docker entrypoint runs `php artisan migrate --force`, applying the new additive driver/location/push migration.
6. Verify user, driver, load and message counts in V2 before inviting drivers.

Example using PostgreSQL client tools from a secure local machine (do not paste database URLs into chat or commit them):

```powershell
pg_dump --format=custom --no-owner --no-privileges --file=rosewell-old.backup "$OLD_DATABASE_URL"
pg_restore --no-owner --no-privileges --dbname="$NEW_DATABASE_URL" rosewell-old.backup
```

Use the old database's external connection URL and the new database's external connection URL when running these commands locally. Restore only into the new empty database. Do not use `--clean` against the old database. Keep the backup private and delete it securely when no longer required. pgAdmin's Backup and Restore functions can also be used instead of these commands.

If you want a completely empty V2 database, skip the restore and deploy directly to the empty database.

The Docker entrypoint runs `php artisan migrate --force`. It does not run seeders unless `RUN_DATABASE_SEEDER=true`. If you restored the old database, keep `RUN_DATABASE_SEEDER=false` so existing administrator and dispatcher accounts are preserved.

For initial administrator provisioning, set a strong unique `DISPATCH_ADMIN_EMAIL` and `DISPATCH_ADMIN_PASSWORD`, temporarily enable `RUN_DATABASE_SEEDER=true` for the first deploy, then set it back to `false` after the admin account is created. The seeder uses `updateOrCreate`; do not leave it enabled for routine deploys because it can reset the configured administrator password.

Do not use `migrate:fresh`, `db:wipe`, or `migrate:reset` on any database containing production data.

## Persistent message attachments

On Render, configure a persistent disk and set:

```env
MESSAGING_ATTACHMENTS_DISK=driver_messages
MESSAGING_ATTACHMENTS_ROOT=/var/data/rosewell-message-files
MESSAGING_MAX_ATTACHMENT_KB=20480
```

The directory must be writable by the web process. Without persistent storage, uploaded attachments may be lost when an ephemeral container is replaced.

## Verification checklist before driver rollout

- Run `php artisan migrate:status`.
- Run `php artisan route:list --path=driver`.
- Run `php artisan route:list --path=dispatch`.
- Run `php artisan test` in an environment with `pdo_sqlite` and required PHP extensions.
- Create test driver accounts with unique display names.
- Assign a test load by selecting/entering the exact driver profile name.
- Verify one driver cannot see another driver's load detail URL.
- Enable GPS on a test phone and verify the marker appears on `/dispatch/tracking`.
- Stop GPS and verify the marker disappears after the next refresh.
- Configure and test Firebase and SMTP separately before relying on them operationally.
