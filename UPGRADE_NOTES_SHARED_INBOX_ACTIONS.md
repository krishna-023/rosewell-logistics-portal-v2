# Rosewell Logistics — Shared Inbox & Dispatch Actions Upgrade

This update builds on the Driver Messenger edition.

## What's changed

### Dispatch board
- Replaced the wide row action button cluster with an accessible three-dot menu on both **All Loads** and **Today's Dispatch**.
- The menu contains email-chain search, Outlook compose, calendar event, desktop email, message driver, edit, copy and delete actions.
- The menu uses a fixed-position popover so it is not clipped by the horizontally scrollable table. It closes on outside click, Escape, resize and scroll.
- Dispatch board filtering, status-group counts, totals, sorting and pagination now run in SQL instead of loading every matching load into PHP memory.
- Board pagination remains 100 loads per page. Today's default SN sort uses length-first ordering so `2` sorts before `10` for ordinary numeric sequence values.
- Email summary now includes the visible page to avoid oversized mailto URLs.

### Shared Dispatch Messenger
- All admins and dispatchers share the same company-wide inbox and can open every driver's conversation, including historical load conversations.
- Each dispatch staff member receives their own unread notification and read receipt state. Opening a conversation as one staff member does not mark it read for another.
- New driver messages notify every admin and dispatcher. Messages sent by staff notify the driver and every other dispatch staff member.
- The Dispatch Messenger includes a searchable, paginated directory of all driver accounts, including inactive accounts for history.
- Driver directory cards show driver display name, login email (username), account name and active/inactive state. Only active accounts can start a new chat.
- Conversation cards and message bubbles show the driver's/login email username for easier identification.
- Driver access remains private: a driver can only open conversations assigned to their own account.

### Reliability and efficiency
- Notification persistence errors no longer turn an already-saved message into a failed send response that could be accidentally retried and duplicated.
- Attachment storage uses MIME-detected file extensions where available. If database persistence fails after upload, the stored attachment is deleted to avoid orphan files.
- Read receipts for a batch of incoming messages are inserted in one conflict-safe statement rather than one query per message.
- Chat and global-notification polling pause in background tabs and use capped backoff on failures.
- A new additive migration adds indexes for dispatch day/SN browsing, inbox ordering, per-user read lookups and conversation sender filtering.
- The existing dispatcher seven-day restriction on the dispatch board and load mutations is unchanged. The shared messaging module intentionally provides company-wide conversation visibility to dispatch staff.

## Local upgrade

1. Back up the local project folder and database.
2. Extract this ZIP and copy the contents of its inner `Rosewell_Logistics_Portal` folder over the current project.
3. Keep your existing `.env`, `.git`, `vendor`, and local database files. Do not overwrite production credentials.
4. Run:

   ```powershell
   composer install
   php artisan optimize:clear
   php artisan migrate
   php artisan serve --host=127.0.0.1 --port=8000
   ```

5. Test both dispatch indexes, the row menu, the shared staff inbox, and a driver-to-dispatch message.

## Render deployment precautions

- Back up PostgreSQL before deploying migrations.
- Keep `RUN_DATABASE_SEEDER=false` when sharing an existing database.
- Never run `php artisan migrate:fresh` or `php artisan db:wipe` against production.
- The new migration is additive; it adds indexes and does not delete dispatch, message, user or driver records.
- Keep message attachments on a Render Persistent Disk or other persistent private object storage. Do not rely on the container's ephemeral filesystem.
- Keep a separate `APP_KEY` and session cookie for the V2 web service.

## Validation performed

- PHP syntax checks passed for all PHP files in `app`, `database`, `routes` and `tests`.
- JavaScript syntax checks passed for `dispatch.js`, `messaging-chat.js` and `messaging-global.js`.
- The status-group SQL CASE and natural-sequence sort expression were syntax-checked against SQLite.
- Full Laravel feature tests were not run because this source archive does not include Composer's `vendor` directory. Run `php artisan test` locally after `composer install` before production deployment.


## Message action upgrade

- Copy: copies message text or attachment label using the browser clipboard.
- Reply: stores a relation to the message being replied to and renders a quoted preview.
- Save attachment: authenticated download response with `Content-Disposition: attachment`.
- Delete: sender can delete own message; admin can moderate all messages. Dispatcher/driver cannot remove another user's message. Associated private attachment is deleted after the database record is removed.
- New additive migration: `2026_12_18_000008_add_reply_to_message_id_to_messages.php`.
- Fixed `Conversation::lastMessage()` return type to `HasOne` for `latestOfMany()`.
