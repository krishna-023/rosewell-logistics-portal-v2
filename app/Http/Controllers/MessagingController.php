<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\DispatchLoad;
use App\Models\DriverProfile;
use App\Models\Message;
use App\Models\MessageRead;
use App\Models\User;
use App\Notifications\NewDriverMessageNotification;
use App\Services\TwilioDriverNotifier;
use App\Services\FirebasePushService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MessagingController extends Controller
{
    public function staffIndex(Request $request): View
    {
        abort_unless($request->user()?->isDispatchStaff(), 403);

        $selectedLoad = null;
        $suggestedDriverUserId = null;
        if ($request->filled('driver_user_id')) {
            $suggestedDriverUserId = DriverProfile::query()
                ->where('active', true)
                ->where('user_id', $request->integer('driver_user_id'))
                ->value('user_id');
        }
        if ($request->filled('load_id')) {
            $selectedLoad = DispatchLoad::findOrFail($request->integer('load_id'));
            if (auth()->user()->role === 'dispatcher') {
                $from = today()->subDays(6)->toDateString();
                abort_unless($selectedLoad->work_day && $selectedLoad->work_day->toDateString() >= $from && $selectedLoad->work_day->toDateString() <= today()->toDateString(), 404);
            }
            $tokens = array_map('mb_strtolower', \App\Support\LoadStatus::driverTokens($selectedLoad->driver));
            $suggestedDriverUserId ??= DriverProfile::query()
                ->where('active', true)
                ->whereIn(DB::raw('LOWER(driver_name)'), $tokens)
                ->value('user_id');
        }

        $conversationQuery = $this->staffConversationQuery();
        if ($request->input('filter') === 'archived') {
            $conversationQuery->whereNotNull('archived_at');
        } else {
            $conversationQuery->whereNull('archived_at');
        }
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $conversationQuery->where(function (Builder $query) use ($term) {
                $query->whereHas('driver', fn (Builder $driver) => $driver
                    ->where('name', 'like', $term)->orWhere('email', 'like', $term))
                    ->orWhereHas('driver.driverProfile', fn (Builder $profile) => $profile->where('driver_name', 'like', $term))
                    ->orWhereHas('dispatchLoad', fn (Builder $load) => $load
                        ->where('load_number', 'like', $term)->orWhere('company', 'like', $term))
                    ->orWhereHas('messages', fn (Builder $message) => $message->where('body', 'like', $term));
            });
        }
        if ($request->input('filter') === 'unread') {
            $conversationQuery->whereHas('messages', function ($message) {
                $message->where('sender_id', '<>', auth()->id())
                    ->whereDoesntHave('reads', fn ($read) => $read->where('user_id', auth()->id()));
            });
        } elseif ($request->input('filter') === 'load') {
            $conversationQuery->whereNotNull('dispatch_load_id');
        } elseif ($request->input('filter') === 'general') {
            $conversationQuery->whereNull('dispatch_load_id');
        }
        $conversations = $conversationQuery
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        // The shared driver directory includes inactive accounts for historical
        // conversations; only active accounts can start new conversations.
        $driverDirectoryQuery = DriverProfile::query()->with('user')->orderBy('driver_name');
        if ($request->filled('driver_search')) {
            $term = '%'.$request->string('driver_search')->toString().'%';
            $driverDirectoryQuery->where(function (Builder $query) use ($term) {
                $query->where('driver_name', 'like', $term)
                    ->orWhereHas('user', fn (Builder $userQuery) => $userQuery
                        ->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term));
            });
        }
        $driverDirectory = $driverDirectoryQuery
            ->paginate(40, ['*'], 'drivers_page')
            ->withQueryString();
        $drivers = DriverProfile::with('user')->where('active', true)->orderBy('driver_name')->get();
        $loads = DispatchLoad::query()
            ->when(auth()->user()->role === 'dispatcher', fn ($q) => $q->whereBetween('work_day', [today()->subDays(6)->toDateString(), today()->toDateString()]))
            ->orderByDesc('work_day')->orderBy('sequence')->limit(200)->get();
        if ($selectedLoad && ! $loads->contains('id', $selectedLoad->id)) {
            $loads->prepend($selectedLoad);
        }

        return view('messaging.index', [
            'mode' => 'staff',
            'conversations' => $conversations,
            'drivers' => $drivers,
            'driverDirectory' => $driverDirectory,
            'loads' => $loads,
            'selectedLoad' => $selectedLoad,
            'suggestedDriverUserId' => $suggestedDriverUserId,
        ]);
    }

    public function driverIndex(Request $request): View
    {
        abort_unless($request->user()?->isDriver(), 403);
        $conversations = Conversation::query()
            ->where('driver_user_id', $request->user()->id)
            ->with(['driver.driverProfile', 'dispatchLoad', 'lastMessage'])
            ->withCount(['messages as unread_count' => function ($query) {
                $query->whereDoesntHave('reads', fn ($readQuery) => $readQuery->where('user_id', auth()->id()))
                    ->where('sender_id', '<>', auth()->id());
            }])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(25);

        return view('messaging.index', [
            'mode' => 'driver',
            'conversations' => $conversations,
            'drivers' => collect(),
            'loads' => collect(),
            'selectedLoad' => null,
            'suggestedDriverUserId' => null,
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isDispatchStaff(), 403);
        $data = $request->validate([
            'driver_user_id' => ['required', 'integer', 'exists:users,id'],
            'dispatch_load_id' => ['nullable', 'integer', 'exists:dispatch_loads,id'],
            'subject' => ['nullable', 'string', 'max:190'],
        ]);

        $driver = User::query()->whereKey($data['driver_user_id'])->where('role', 'driver')->whereHas('driverProfile', fn (Builder $q) => $q->where('active', true))->firstOrFail();
        $load = null;
        if (! empty($data['dispatch_load_id'])) {
            $load = DispatchLoad::findOrFail($data['dispatch_load_id']);
            if ($request->user()->role === 'dispatcher') {
                $from = today()->subDays(6)->toDateString();
                abort_unless($load->work_day && $load->work_day->toDateString() >= $from && $load->work_day->toDateString() <= today()->toDateString(), 404);
            }
        }

        $conversation = DB::transaction(function () use ($data, $driver, $load, $request) {
            $conversationKey = $driver->id.':'.($load?->id ?? 'general');
            return Conversation::firstOrCreate(
                ['conversation_key' => $conversationKey],
                [
                    'driver_user_id' => $driver->id,
                    'dispatch_load_id' => $load?->id,
                    'started_by_user_id' => $request->user()->id,
                    'subject' => $data['subject'] ?? null,
                ]
            );
        });

        return redirect()->route('dispatch.messages.show', $conversation)->with('status', 'Conversation opened.');
    }

    /**
     * Open the one conversation associated with this specific driver/load pair.
     * The unique conversation_key makes repeated clicks idempotent.
     */
    public function startForLoad(Request $request, DispatchLoad $load): RedirectResponse
    {
        abort_unless($request->user()?->isDispatchStaff(), 403);
        if ($request->user()->role === 'dispatcher') {
            $from = today()->subDays(6)->toDateString();
            abort_unless($load->work_day && $load->work_day->toDateString() >= $from && $load->work_day->toDateString() <= today()->toDateString(), 404);
        }

        $tokens = array_map('mb_strtolower', \App\Support\LoadStatus::driverTokens($load->driver));
        $profile = DriverProfile::query()
            ->where('active', true)
            ->whereIn(DB::raw('LOWER(driver_name)'), $tokens)
            ->first();

        if (! $profile) {
            return redirect()->route('dispatch.messages.index', ['load_id' => $load->id])
                ->with('error', 'No active driver account matches this load. Check the driver name or assign a driver account first.');
        }

        $key = $profile->user_id.':'.$load->id;
        $conversation = Conversation::firstOrCreate(
            ['conversation_key' => $key],
            [
                'driver_user_id' => $profile->user_id,
                'dispatch_load_id' => $load->id,
                'started_by_user_id' => $request->user()->id,
                'subject' => 'Load '.$load->load_number,
            ]
        );

        return redirect()->route('dispatch.messages.show', $conversation);
    }

    /** Archive selected threads for the shared staff inbox; records remain available to drivers and audit. */
    public function bulkArchive(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isDispatchStaff(), 403);
        $data = $request->validate([
            'conversation_ids' => ['required', 'array', 'min:1', 'max:200'],
            'conversation_ids.*' => ['integer', 'distinct'],
        ]);

        $query = Conversation::query()->whereIn('id', $data['conversation_ids'])->whereNull('archived_at');
        $count = $query->count();
        $query->update(['archived_at' => now(), 'updated_at' => now()]);

        return back()->with('status', $count.' conversation(s) archived from the staff inbox. Message history is retained.');
    }

    /** Restore selected archived threads to the shared staff inbox. */
    public function bulkRestore(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $data = $request->validate([
            'conversation_ids' => ['required', 'array', 'min:1', 'max:200'],
            'conversation_ids.*' => ['integer', 'distinct'],
        ]);
        $count = Conversation::query()->whereIn('id', $data['conversation_ids'])
            ->whereNotNull('archived_at')->update(['archived_at' => null, 'updated_at' => now()]);

        return back()->with('status', $count.' conversation(s) restored.');
    }

    /** Delete selected messages only when the user owns every selected message or is an admin. */
    public function bulkDestroyMessages(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorizeConversation($request, $conversation);
        $data = $request->validate([
            'message_ids' => ['required', 'array', 'min:1', 'max:100'],
            'message_ids.*' => ['integer', 'distinct'],
        ]);

        $messages = $conversation->messages()->whereIn('id', $data['message_ids'])->get();
        abort_unless($messages->count() === count($data['message_ids']), 404);
        if (! $request->user()->isAdmin()) {
            abort_unless($messages->every(fn (Message $message) => (int) $message->sender_id === (int) $request->user()->id), 403);
        }

        $files = $messages->filter(fn (Message $m) => $m->attachment_disk && $m->attachment_path)
            ->map(fn (Message $m) => [$m->attachment_disk, $m->attachment_path])->values();

        DB::transaction(function () use ($messages, $conversation) {
            foreach ($messages as $message) {
                $message->delete();
            }
            $conversation->forceFill(['last_message_at' => $conversation->messages()->max('created_at')])->save();
        });

        foreach ($files as [$disk, $path]) {
            try { Storage::disk($disk)->delete($path); } catch (\Throwable $exception) { report($exception); }
        }

        return back()->with('status', $messages->count().' message(s) deleted.');
    }

    public function staffShow(Request $request, Conversation $conversation): View
    {
        abort_unless($request->user()?->isDispatchStaff(), 403);
        $this->authorizeConversation($request, $conversation);
        return $this->renderConversation($request, $conversation, 'staff');
    }

    public function driverShow(Request $request, Conversation $conversation): View
    {
        abort_unless($request->user()?->isDriver(), 403);
        abort_unless($conversation->driver_user_id === $request->user()->id, 404);
        abort_unless($request->user()->driverProfile?->active, 403);
        return $this->renderConversation($request, $conversation, 'driver');
    }

    private function renderConversation(Request $request, Conversation $conversation, string $mode): View
    {
        $conversation->load(['driver.driverProfile', 'dispatchLoad']);
        $messages = $conversation->messages()->with(['sender', 'reads', 'deliveryAttempts', 'replyTo.sender'])->orderByDesc('id')->limit(150)->get()->reverse()->values();
        $this->markIncomingAsRead($conversation, $request->user(), $messages);
        $this->markConversationNotificationsRead($request->user(), $conversation);

        return view('messaging.show', [
            'mode' => $mode,
            'conversation' => $conversation,
            'messages' => $messages,
            'pollUrl' => $mode === 'driver'
                ? route('driver.messages.poll', $conversation)
                : route('dispatch.messages.poll', $conversation),
            'sendUrl' => $mode === 'driver'
                ? route('driver.messages.send', $conversation)
                : route('dispatch.messages.send', $conversation),
            'indexUrl' => $mode === 'driver'
                ? route('driver.messages.index')
                : route('dispatch.messages.index'),
            'attachmentRoute' => $mode === 'driver'
                ? 'driver.messages.attachment'
                : 'dispatch.messages.attachment',
            'attachmentDownloadRoute' => $mode === 'driver'
                ? 'driver.messages.attachment.download'
                : 'dispatch.messages.attachment.download',
            'messageDeleteRoute' => $mode === 'driver'
                ? 'driver.messages.destroy'
                : 'dispatch.messages.destroy',
        ]);
    }

    public function send(Request $request, Conversation $conversation, TwilioDriverNotifier $notifier, FirebasePushService $push): RedirectResponse
    {
        $this->authorizeConversation($request, $conversation);
        abort_if($conversation->closed_at, 423, 'This conversation is closed.');

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000', 'required_without:attachment'],
            'reply_to_message_id' => ['nullable', 'integer'],
            'attachment' => ['nullable', 'file', 'max:'.config('messaging.max_attachment_kb', 20480), 'mimes:jpg,jpeg,png,webp,pdf', 'required_without:body'],
        ], [
            'attachment.max' => 'Attachments must be 20 MB or smaller.',
            'attachment.mimes' => 'Only JPG, PNG, WEBP and PDF attachments are supported.',
        ]);

        $replyTo = null;
        if (! empty($data['reply_to_message_id'])) {
            $replyTo = $conversation->messages()->whereKey($data['reply_to_message_id'])->firstOrFail();
        }

        $fileData = [];
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $disk = config('messaging.attachments_disk', 'private');
            // Prefer the MIME-detected extension over the browser-supplied name.
            $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
            $storedName = (string) \Illuminate\Support\Str::uuid().'.'.$extension;
            $path = Storage::disk($disk)->putFileAs('messages/'.$conversation->id, $file, $storedName);
            if (! $path) {
                return back()->withInput()->with('error', 'The attachment could not be saved. Check the configured private storage disk.');
            }
            $fileData = [
                'attachment_disk' => $disk,
                'attachment_path' => $path,
                'attachment_name' => mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $file->getClientOriginalName()))) ?: 'attachment', 0, 255),
                'attachment_mime' => $file->getMimeType(),
                'attachment_size' => $file->getSize(),
            ];
        }

        try {
            $message = DB::transaction(function () use ($request, $conversation, $data, $fileData, $replyTo) {
                $message = $conversation->messages()->create(array_merge([
                    'sender_id' => $request->user()->id,
                    'sender_name' => $request->user()->name,
                    'body' => $data['body'] ?? null,
                    'reply_to_message_id' => $replyTo?->id,
                ], $fileData));
                $conversation->forceFill(['last_message_at' => $message->created_at])->save();
                MessageRead::create([
                    'message_id' => $message->id,
                    'user_id' => $request->user()->id,
                    'read_at' => now(),
                ]);
                return $message;
            });
        } catch (\Throwable $exception) {
            // Remove an attachment if the database transaction failed so orphaned
            // files do not accumulate after interrupted sends.
            if (! empty($fileData['attachment_path']) && ! empty($fileData['attachment_disk'])) {
                Storage::disk($fileData['attachment_disk'])->delete($fileData['attachment_path']);
            }
            report($exception);
            return back()->withInput()->with('error', 'Message could not be saved. Your message was not sent; please retry.');
        }

        $message->load(['conversation.driver.driverProfile', 'conversation.dispatchLoad']);

        // Conversations are a company-wide shared inbox: notify every other
        // dispatch staff member, plus the driver when staff sends a message.
        // Each recipient has an independent unread state in message_reads.
        $staffRecipients = User::query()
            ->whereIn('role', ['admin', 'dispatcher'])
            ->where('id', '<>', $request->user()->id)
            ->get();
        $recipients = $staffRecipients;
        if ($request->user()->isDispatchStaff() && $conversation->driver) {
            $recipients = $recipients->push($conversation->driver);
        }

        $notificationRecipients = $recipients->filter()->unique('id')->values();
        try {
            Notification::send($notificationRecipients, new NewDriverMessageNotification($message));
        } catch (\Throwable $exception) {
            // The message is already committed; a notification failure must not
            // make the sender retry and accidentally create a duplicate message.
            report($exception);
        }
        foreach ($notificationRecipients as $recipient) {
            $targetUrl = $recipient->isDriver()
                ? route('driver.messages.show', $conversation)
                : route('dispatch.messages.show', $conversation);
            $push->sendToUser(
                $recipient,
                'New Rosewell message',
                $message->body ? mb_strimwidth($message->body, 0, 110, '…') : 'A message attachment was shared.',
                $targetUrl
            );
        }

        if ($request->user()->isDispatchStaff()) {
            try {
                $notifier->notify($message);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return redirect()->route($request->user()->isDriver() ? 'driver.messages.show' : 'dispatch.messages.show', $conversation)
            ->with('status', 'Message sent.');
    }

    public function poll(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeConversation($request, $conversation);
        $afterId = max(0, $request->integer('after_id'));
        $messages = $conversation->messages()
            ->where('id', '>', $afterId)
            ->with(['sender', 'reads', 'deliveryAttempts', 'replyTo.sender'])
            ->orderBy('id')
            ->limit(100)
            ->get();
        $this->markIncomingAsRead($conversation, $request->user(), $messages);
        $this->markConversationNotificationsRead($request->user(), $conversation);

        $readUpdates = $conversation->messages()
            ->where('sender_id', $request->user()->id)
            ->with('reads')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Message $message) => [
                'id' => $message->id,
                'read' => $message->sender_id === $conversation->driver_user_id
                    ? $message->reads->contains(fn ($read) => $read->user_id !== $conversation->driver_user_id)
                    : $message->reads->contains('user_id', $conversation->driver_user_id),
            ])->values();

        return response()->json([
            'messages' => $messages->map(fn (Message $message) => $this->serializeMessage($message, $conversation, $request))->values(),
            'read_updates' => $readUpdates,
            'unread_notifications' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function attachment(Request $request, Conversation $conversation, Message $message): StreamedResponse
    {
        $this->authorizeConversation($request, $conversation);
        abort_unless($message->conversation_id === $conversation->id && $message->attachment_path && $message->attachment_disk, 404);
        abort_unless(Storage::disk($message->attachment_disk)->exists($message->attachment_path), 404);

        $disk = Storage::disk($message->attachment_disk);
        $stream = $disk->readStream($message->attachment_path);
        abort_unless(is_resource($stream), 404);
        $filename = rawurlencode($message->attachment_name ?: 'rosewell-attachment');

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            if (is_resource($stream)) fclose($stream);
        }, 200, [
            'Content-Type' => $message->attachment_mime ?: 'application/octet-stream',
            'Content-Disposition' => "inline; filename*=UTF-8''".$filename,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadAttachment(Request $request, Conversation $conversation, Message $message): StreamedResponse
    {
        $this->authorizeConversation($request, $conversation);
        abort_unless($message->conversation_id === $conversation->id && $message->attachment_path && $message->attachment_disk, 404);

        $disk = Storage::disk($message->attachment_disk);
        abort_unless($disk->exists($message->attachment_path), 404);

        $filename = basename(str_replace('\\', '/', $message->attachment_name ?: 'rosewell-attachment'));
        $filename = preg_replace('/[\\x00-\\x1F\\x7F]/u', '', $filename) ?: 'rosewell-attachment';

        return $disk->download($message->attachment_path, $filename, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroyMessage(Request $request, Conversation $conversation, Message $message): RedirectResponse
    {
        $this->authorizeConversation($request, $conversation);
        abort_unless($message->conversation_id === $conversation->id, 404);

        // A sender may remove their own message. Admins can moderate any message;
        // dispatchers and drivers cannot delete another person's content.
        $isSender = (int) $message->sender_id === (int) $request->user()->id;
        $isAdmin = $request->user()->role === 'admin';
        abort_unless($isSender || $isAdmin, 403, 'You cannot delete another user\'s message.');

        $attachmentDisk = $message->attachment_disk;
        $attachmentPath = $message->attachment_path;

        DB::transaction(function () use ($message, $conversation): void {
            $message->delete();
            $conversation->forceFill([
                'last_message_at' => $conversation->messages()->max('created_at'),
            ])->save();
        });

        if ($attachmentDisk && $attachmentPath) {
            try {
                Storage::disk($attachmentDisk)->delete($attachmentPath);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return back()->with('status', 'Message deleted.');
    }

    public function notifications(Request $request): JsonResponse
    {
        $notifications = $request->user()->unreadNotifications()->latest()->limit(10)->get();
        return response()->json([
            'unread_count' => $request->user()->unreadNotifications()->count(),
            'items' => $notifications->map(fn ($notification) => [
                'id' => $notification->id,
                'data' => $notification->data,
                'created_at' => $notification->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function markNotificationRead(Request $request, string $notification): JsonResponse
    {
        $record = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $record->markAsRead();
        return response()->json(['ok' => true, 'unread_count' => $request->user()->unreadNotifications()->count()]);
    }

    private function authorizeConversation(Request $request, Conversation $conversation): void
    {
        $user = $request->user();
        // Dispatch conversations are shared across all authorized staff members,
        // including historical load conversations. The dispatch board itself
        // retains its separate seven-day dispatcher data restriction.
        abort_unless($user && ($user->isDispatchStaff() || ($user->isDriver() && $conversation->driver_user_id === $user->id)), 404);
    }

    private function markConversationNotificationsRead(User $user, Conversation $conversation): void
    {
        $user->unreadNotifications()->get()->each(function ($notification) use ($conversation) {
            if ((int) ($notification->data['conversation_id'] ?? 0) === $conversation->id) {
                $notification->markAsRead();
            }
        });
    }

    private function markIncomingAsRead(Conversation $conversation, User $user, $messages): void
    {
        $rows = $messages
            ->filter(fn (Message $message) => $message->sender_id !== $user->id)
            ->map(fn (Message $message) => [
                'message_id' => $message->id,
                'user_id' => $user->id,
                'read_at' => now(),
            ])->values()->all();

        if ($rows !== []) {
            // The unique (message_id, user_id) index makes this race-safe when
            // two tabs poll the same conversation at the same time.
            MessageRead::query()->insertOrIgnore($rows);
        }

        $messages->load('reads');
    }

    private function serializeMessage(Message $message, Conversation $conversation, Request $request): array
    {
        $readByRecipient = $message->sender_id === $conversation->driver_user_id
            ? $message->reads->contains(fn ($read) => $read->user_id !== $conversation->driver_user_id)
            : $message->reads->contains('user_id', $conversation->driver_user_id);

        return [
            'id' => $message->id,
            'sender_name' => $message->sender_name,
            'sender_username' => $message->sender?->email,
            'body' => $message->body,
            'sent_at' => $message->created_at?->format('M j, Y g:i A'),
            'mine' => $message->sender_id === $request->user()->id,
            'read_by_recipient' => $readByRecipient,
            'attachment_name' => $message->attachment_name,
            'attachment_mime' => $message->attachment_mime,
            'delivery_attempts' => $message->deliveryAttempts->map(fn ($attempt) => ['channel' => $attempt->channel, 'status' => $attempt->status])->values(),
            'attachment_url' => $message->attachment_path
                ? route($request->user()->isDriver() ? 'driver.messages.attachment' : 'dispatch.messages.attachment', [$conversation, $message])
                : null,
            'attachment_download_url' => $message->attachment_path
                ? route($request->user()->isDriver() ? 'driver.messages.attachment.download' : 'dispatch.messages.attachment.download', [$conversation, $message])
                : null,
            'reply_to' => $message->replyTo ? [
                'id' => $message->replyTo->id,
                'sender_name' => $message->replyTo->sender_name,
                'preview' => mb_substr($message->replyTo->body ?: ('Attachment: '.($message->replyTo->attachment_name ?: 'file')), 0, 240),
            ] : null,
            'can_delete' => ((int) $message->sender_id === (int) $request->user()->id) || $request->user()->role === 'admin',
        ];
    }

    private function staffConversationQuery(): Builder
    {
        // This is a shared communications inbox. Every admin and dispatcher sees
        // every driver's conversations regardless of the associated load date.
        return Conversation::query()
            ->with(['driver.driverProfile', 'dispatchLoad', 'lastMessage'])
            ->withCount(['messages as unread_count' => function ($query) {
                $query->whereDoesntHave('reads', fn ($readQuery) => $readQuery->where('user_id', auth()->id()))
                    ->where('sender_id', '<>', auth()->id());
            }]);
    }
}
