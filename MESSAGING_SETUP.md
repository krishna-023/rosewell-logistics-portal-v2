# Rosewell Driver Portal & Messaging Setup

This guide configures the driver login portal, private dispatch conversations, attachments, in-app notifications, and optional Twilio SMS/WhatsApp alerts.

## 1. Roles and access

- **Admin:** creates/deactivates driver accounts, sees the entire shared driver inbox, and manages the dispatch board.
- **Dispatcher:** shares the same company-wide driver inbox as every other admin/dispatcher. The dispatch load board still keeps its separate seven-day data restriction.
- **Driver:** signs in at `/driver/login` and sees only conversations assigned to that driver account.

The admin creates each driver from **Dispatch → Drivers / Manage drivers**. Use a unique email and a temporary password of at least 12 characters. Share the credentials privately. The driver signs in at `/driver/login`.

The driver's display name should match the name used in the dispatch board so a dispatcher opening a load can get a suggested driver. Driver accounts are separate from staff accounts.

## 2. Messaging and files

- Dispatch can start a private conversation from **Messages**, the driver directory, or a load's **Message driver** action.
- All admins and dispatchers share one company inbox and can see every driver conversation, including historical load conversations. Each staff user has their own unread count/read receipts. New messages notify every other dispatch staff account.
- The staff messenger includes a searchable directory of all driver accounts, with the display name, login email (username), account name and active/inactive state.
- A conversation can be general or associated with a dispatch load.
- Drivers can reply from their portal.
- Messages support JPG, PNG, WEBP and PDF attachments, up to 20 MB each.
- Attachments are stored on a private disk and are only served through an authenticated route after checking conversation access.
- In-app unread badges are stored in PostgreSQL. Active conversations poll at five-second intervals and back off when the server/network fails; background tabs pause polling to reduce requests. The global unread badge also pauses while the tab is hidden.
- Browser alerts are optional and require the user to click **Enable browser alerts** and grant browser permission. Browser alerts require the portal to remain open.
- Read receipts are per user. A driver message is marked read for each staff member individually; a staff message is marked read when the driver opens it. External alert delivery attempts are displayed with their latest recorded state.

## 3. Render persistent attachment storage

Do not use the container's ordinary filesystem for production message photos or PDFs; Render's service filesystem is ephemeral.

For the new Render web service:

1. Open the service's **Disks** settings and add a persistent disk.
2. Set the mount path to `/var/data`.
3. Set the disk size according to expected photo/PDF volume and your Render plan.
4. Add this environment variable:

   ```dotenv
   MESSAGING_ATTACHMENTS_DISK=driver_messages
   MESSAGING_ATTACHMENTS_ROOT=/var/data/rosewell-message-files
   MESSAGING_MAX_ATTACHMENT_KB=20480
   ```

5. Save and redeploy. The application stores files under the mount at `messages/{conversation_id}/...`.

Back up the persistent disk separately from PostgreSQL. The database stores attachment metadata; the disk stores the actual file bytes. If a persistent disk is not attached, uploads may disappear when the container is replaced.

## 4. Twilio SMS setup

Create/configure a Twilio account and provision an SMS-capable sender that is permitted to message the drivers' destinations. In Render → service → **Environment**, add:

```dotenv
TWILIO_ACCOUNT_SID=ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
TWILIO_AUTH_TOKEN=your_private_auth_token
TWILIO_SMS_FROM=+1XXXXXXXXXX
```

Use the actual Account SID, Auth Token, and sender assigned to the Twilio account. Do not commit these values to GitHub or paste them into chat. Rotate the Auth Token if it is ever exposed.

Driver mobile numbers must be stored in international E.164 format, e.g. `+14165551234`. In **Manage drivers**, enter the number and enable SMS only after the driver has explicitly agreed to receive SMS notifications.

When dispatch sends a portal message, the app sends a short SMS alert with the load reference, a text preview, and a secure link to the driver's portal conversation. The message itself and any photos/PDFs remain in the portal. SMS is an alert channel, not a two-way inbound SMS chat integration; replies to the SMS number are not imported into the portal.

## 5. Twilio WhatsApp setup

Configure an approved WhatsApp Business sender in Twilio. Add:

```dotenv
TWILIO_ACCOUNT_SID=ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
TWILIO_AUTH_TOKEN=your_private_auth_token
TWILIO_WHATSAPP_FROM=+1XXXXXXXXXX
TWILIO_WHATSAPP_CONTENT_SID=HXxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

`TWILIO_WHATSAPP_FROM` is the WhatsApp-enabled Twilio sender number. `TWILIO_WHATSAPP_CONTENT_SID` is the approved Content Template SID for the notification template.

Create an approved WhatsApp template with four variables, in this exact order:

1. Driver name
2. Load number (or `Dispatch` for a general conversation)
3. Short message preview
4. Secure driver-portal conversation URL

Suggested template wording (submit through Twilio/Meta for approval; actual approval is controlled by Meta):

> Hello {{1}}, Rosewell Logistics has a new message about {{2}}: {{3}}. Sign in to respond: {{4}}

The app sends this template when a dispatcher sends a portal message and the driver has explicitly opted in to WhatsApp alerts. WhatsApp business-initiated notifications require an approved template outside the 24-hour customer-service window. This implementation sends notifications only; inbound WhatsApp replies are not automatically converted into portal chat messages.

## 6. Driver notification consent

The driver directory includes separate SMS and WhatsApp consent checkboxes. Keep both unchecked until consent has actually been obtained. Add the relevant phone number before enabling its channel. Unchecking a channel stops new notifications through that channel.

The application does not send external messages to drivers who have not opted in. Twilio accepted/failed/not-configured attempts are logged in `message_delivery_attempts`. An `accepted` response means the provider accepted the request, not that a handset received or displayed it.

## 7. Environment and shared-database precautions

This project may share a PostgreSQL database with the existing Rosewell website. Keep these settings:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOUR-NEW-SERVICE.onrender.com
SESSION_DRIVER=database
SESSION_COOKIE=rosewell_portal_v2_session
SESSION_SECURE_COOKIE=true
RUN_DATABASE_SEEDER=false
MESSAGING_ATTACHMENTS_DISK=driver_messages
MESSAGING_ATTACHMENTS_ROOT=/var/data/rosewell-message-files
```

Use a separate, stable `APP_KEY` for this service. Do not copy or change the existing website's APP_KEY. Do not run `migrate:fresh`, `db:wipe`, or the database seeder against the shared production database. The Render entrypoint runs `php artisan migrate --force` and intentionally does not seed by default. Back up PostgreSQL before the first deployment that applies the new messaging migrations.

The messaging migrations add driver profiles, conversations, messages, read receipts, delivery attempts, and Laravel notifications. They are designed to be additive. The app's default `RUN_DATABASE_SEEDER=false` avoids changing an existing admin password/role through `updateOrCreate`.

Use a separate session cookie name for the V2 service so its browser login does not collide with the original website.

## 8. Local setup

1. Copy the updated source files into the local Laravel project, keeping your `.env`, `.git`, and any local database files.
2. Install dependencies if needed:

   ```powershell
   composer install
   ```

3. Configure local database settings in `.env`.
4. Run:

   ```powershell
   php artisan optimize:clear
   php artisan migrate
   php artisan serve --host=127.0.0.1 --port=8000
   ```

5. Sign in as an admin, open **Manage drivers**, and create a test driver with an email and a 12+ character temporary password.
6. Open `/driver/login` in a private/incognito browser window and sign in as the test driver.
7. From the staff account, open Messages, start a conversation, send a text and attach a test image/PDF. Confirm the driver can see and reply, then confirm the staff unread badge and read receipt.

Twilio environment values are optional for local portal testing. Without them, portal messaging and in-app notifications still work, while external notification attempts are logged as `not_configured` when the driver has opted in.

## 9. Dispatch table actions and performance

- Each load row on **All Loads** and **Today's Dispatch** has a three-dot actions menu. It keeps email-chain search, Outlook compose, calendar, desktop email, driver messaging, edit, copy and delete actions in one compact place.
- The load board applies filters, status groups, sorting, totals and pagination in SQL instead of loading the entire historical load table into application memory. The page size is 100 loads.
- The Outlook summary action now composes a summary of the currently visible page to avoid creating an oversized email URL from a multi-year dataset.
- Messaging driver directory and conversations are paginated. Additional indexes support inbox ordering, per-user read receipts and conversation message queries.


## Message actions (new)

Each message now includes Copy and Reply actions. Messages with files also include a **Save attachment** action that downloads through an authenticated, private route. The sender can delete their own message; administrators can moderate any message. Dispatchers and drivers cannot delete another user's message. Deleting a message removes its private attachment after the database transaction completes.

Replies are stored using `messages.reply_to_message_id`, added by migration `2026_12_18_000008_add_reply_to_message_id_to_messages.php`. Run `php artisan migrate` after deploying this version. No existing message or attachment is rewritten by the migration.
