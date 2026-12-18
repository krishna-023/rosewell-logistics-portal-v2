# Rosewell Logistics Portal V2 – Operations UX and Security Upgrade

This is a clean source package based on the supplied V2 project. It excludes `.env`, local SQLite databases, `vendor/`, `.git/`, and temporary cache files. Never commit production secrets.

## Included changes
- Driver directory search and status filtering.
- Safe driver deletion: revokes login by randomizing the password, disables the profile and notification opt-ins, and retains historical loads/messages. This is an archival/deactivation operation, not irreversible erasure.
- Driver message inbox search by driver/email/load/message text and filters for unread, load-linked, general, and archived conversations.
- Bulk archive/restore of conversations. Archiving hides a thread from the active staff inbox but preserves it for the driver and retains message history.
- Bulk delete of selected messages, with ownership checks (admins can moderate; other users can delete only their own messages).
- Instant load-to-message action from the dispatch row. It resolves the assigned driver's active profile and opens the unique conversation for that driver/load pair.
- Wider dispatch board and improved responsive inbox selection controls.
- Additive `archived_at` migration.

## Install safely
1. Stop the local Laravel server.
2. Back up your current project folder and database.
3. Extract this package over a COPY of your V2 project. Keep your `.env`, `database/database.sqlite`, uploaded attachments, and any local custom changes.
4. Run:
   ```powershell
   composer install
   php artisan migrate
   php artisan optimize:clear
   php artisan route:list --path=dispatch/messages
   php artisan route:list --path=driver/messages
   php artisan test
   php artisan serve
   ```
5. Verify the homepage, driver management, dispatch board, messages, and driver login.

## Message chain model
A unique conversation is keyed by `driver_user_id:dispatch_load_id`; therefore the same driver/load pair reuses one chain. A general dispatch thread uses `driver_user_id:general`. Different loads for the same driver intentionally have separate threads.

## Important operational notes
- Archive is reversible and preserves messages and attachments. This is safer than hard-deleting a shared company conversation.
- Driver "delete" revokes account access and deactivates the profile while retaining business records and audit history. This avoids breaking foreign-key references.
- Bulk message deletion permanently removes selected messages and their attached files. Use only when required and maintain database/file backups.
- Instant load messaging requires the load's `driver` text to match an active `driver_profiles.driver_name` (case-insensitive). Correct mismatches in Driver Accounts or load assignment.
- Dispatcher role retains its existing seven-day load access restriction.
- Full-width CSS expands the dispatch workspace on desktop and keeps horizontal scrolling on smaller displays.
- This package does not provision Firebase, SMTP, GPS background tracking, or external storage credentials. Configure those separately in Render.
- PWA/browser GPS cannot guarantee continuous background location when the mobile OS suspends the browser. Do not describe it as guaranteed always-on tracking.

## Production rollout
Test on the separate V2 database first. Back up PostgreSQL and persistent attachment storage before deploying. Run the additive migration once against the V2 database. Do not use `migrate:fresh`, `db:wipe`, or `migrate:reset` on production.
