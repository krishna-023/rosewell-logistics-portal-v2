# Rosewell Messenger Message Actions Upgrade

This upgrade adds per-message controls to the shared Dispatch Messenger and Driver Portal.

## Included actions

- **Copy** copies the message text (or the attachment label when the message contains only a file) to the clipboard.
- **Reply** adds a persistent reply reference to the selected message and shows a quoted preview in the conversation.
- **Save attachment** downloads the original attachment using an authenticated route. The file remains private; the route checks that the signed-in user belongs to the conversation.
- **Delete** permanently removes the selected message and its private attachment. The sender can delete their own message. Administrators can moderate any message. Dispatchers and drivers cannot delete another user's message.

## Upgrade an existing local project

1. Back up your project folder and local database.
2. Extract this ZIP and copy the contents of `Rosewell_Logistics_Portal` over your existing project folder.
3. Preserve your existing `.env`, `.git`, `vendor`, and database files.
4. From the project root run:

   ```powershell
   php artisan optimize:clear
   php artisan migrate
   php artisan test
   ```

5. Restart the local server and test Copy, Reply, Save attachment, and Delete with a dispatcher and a test driver.

The new migration `2026_12_18_000008_add_reply_to_message_id_to_messages.php` adds a nullable self-reference to the messages table. It does not rewrite existing messages or delete existing data.

## Render deployment

Back up PostgreSQL first. Deploy the code and run the additive migration using the normal deployment process. Keep the messaging attachment disk private and persistent. Do not run `migrate:fresh` or `db:wipe` against production.

## Delete permissions

- Message sender: may permanently delete their own message.
- Admin: may permanently delete any message for moderation.
- Dispatcher: cannot delete another user's message.
- Driver: cannot delete a dispatch staff member's message.

Deleting a message is permanent. Its attachment is deleted from the configured private disk after the database transaction succeeds. If storage cleanup fails, the failure is reported in the application log.
