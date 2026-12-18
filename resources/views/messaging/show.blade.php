@extends('layouts.site')
@section('title', 'Conversation')
@push('head')<meta name="robots" content="noindex,nofollow">@endpush
@section('content')
<section class="section"><div class="wrap dispatch-wrap messaging-wrap">
    <div class="dispatch-heading"><div><p class="eyebrow">{{ $mode === 'driver' ? 'DRIVER PORTAL' : 'DISPATCH MESSENGER' }}</p><h1 class="page-title">{{ $mode === 'driver' ? 'Rosewell Dispatch' : ($conversation->driver?->driverProfile?->driver_name ?? $conversation->driver?->name ?? 'Driver') }}</h1><p class="lead">{{ $conversation->dispatchLoad?->load_number ? 'Load '.$conversation->dispatchLoad->load_number.' · ' : '' }}{{ $conversation->subject ?: 'Private conversation' }}@if($conversation->dispatchLoad) · {{ $conversation->dispatchLoad->pickup }} → {{ $conversation->dispatchLoad->delivery }}@endif</p></div><a class="btn alt" href="{{ $indexUrl }}">← All messages</a></div>

    @if (session('status'))<div class="flash success" role="status">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="flash error" role="alert">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="flash error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="chat-shell card" data-chat data-poll-url="{{ $pollUrl }}" data-last-id="{{ $messages->last()?->id ?? 0 }}" data-attachment-base="{{ route($attachmentRoute, [$conversation, '__MESSAGE__']) }}" data-download-base="{{ route($attachmentDownloadRoute, [$conversation, '__MESSAGE__']) }}" data-delete-base="{{ route($messageDeleteRoute, [$conversation, '__MESSAGE__']) }}">
        <div class="chat-topline"><div><strong>{{ $mode === 'driver' ? 'Rosewell Dispatch Team' : 'Private driver conversation' }}</strong><small>Shared dispatch conversation · each staff member has an individual read status.</small></div><button class="btn alt small" type="button" data-enable-notifications>Enable browser alerts</button></div>
        @if (auth()->check())
            <form id="bulk-message-delete" method="POST" action="{{ route($mode === 'driver' ? 'driver.messages.bulk-delete' : 'dispatch.messages.bulk-delete', $conversation) }}" data-confirm="Delete the selected messages? Attachments belonging to those messages will also be removed.">
                @csrf
                <div class="bulk-toolbar chat-bulk-toolbar">
                    <strong>Selected messages</strong>
                    <button class="btn danger small" type="submit">Delete selected</button>
                    <span class="note">Select only messages you sent, unless you are an administrator.</span>
                </div>
            </form>
        @endif
        <div class="chat-messages" data-chat-messages aria-live="polite">
            @forelse ($messages as $message)
                @php($mine = $message->sender_id === auth()->id())
                @php($readByRecipient = $message->sender_id === $conversation->driver_user_id ? $message->reads->contains(fn($read) => $read->user_id !== $conversation->driver_user_id) : $message->reads->contains('user_id', $conversation->driver_user_id))
                @php($replyPreview = $message->replyTo?->body ?: ($message->replyTo?->attachment_name ? 'Attachment: '.$message->replyTo->attachment_name : 'Original message'))
                @php($messagePreview = $message->body ?: ($message->attachment_name ? 'Attachment: '.$message->attachment_name : 'Message'))
                @php($canDelete = $mine || auth()->user()->role === 'admin')
                <article class="chat-message {{ $mine ? 'mine' : 'theirs' }}" data-message-id="{{ $message->id }}">
                    @if ($canDelete)<label class="message-select"><input type="checkbox" name="message_ids[]" value="{{ $message->id }}" form="bulk-message-delete" aria-label="Select message {{ $message->id }}"></label>@endif
                    <div class="chat-bubble">
                        <div class="chat-sender">{{ $message->sender_name }}</div>
                        @if ($message->sender?->email)<div class="chat-sender-username">Login: {{ $message->sender->email }}</div>@endif
                        @if ($message->replyTo)
                            <blockquote class="chat-reply-quote"><strong>Replying to {{ $message->replyTo->sender_name }}</strong><span>{{ \Illuminate\Support\Str::limit($replyPreview, 180) }}</span></blockquote>
                        @endif
                        @if ($message->body)<p>{{ $message->body }}</p>@endif
                        @if ($message->attachment_path)
                            @if (str_starts_with((string) $message->attachment_mime, 'image/'))<a class="chat-image-link" href="{{ route($attachmentRoute, [$conversation, $message]) }}" target="_blank" rel="noopener"><img class="chat-attachment-image" src="{{ route($attachmentRoute, [$conversation, $message]) }}" alt="{{ $message->attachment_name }}"></a>
                            @else<a class="chat-file" href="{{ route($attachmentRoute, [$conversation, $message]) }}" target="_blank" rel="noopener">📎 {{ $message->attachment_name }}</a>@endif
                        @endif
                        @if($mine && $message->deliveryAttempts->isNotEmpty())<div class="chat-delivery">@foreach($message->deliveryAttempts as $attempt)<span>{{ strtoupper($attempt->channel) }}: {{ str_replace('_', ' ', $attempt->status) }}</span>@endforeach</div>@endif
                        <div class="chat-meta"><time>{{ $message->created_at?->format('M j, g:i A') }}</time>@if($mine)<span data-read-state>{{ $readByRecipient ? 'Read' : 'Sent' }}</span>@endif</div>
                        <div class="chat-message-actions">
                            @if(filled($message->body) || filled($message->attachment_name))
                                <button type="button" class="chat-action" data-copy-message data-copy-text="{{ $message->body ?: ('Attachment: '.$message->attachment_name) }}">Copy</button>
                            @endif
                            <button type="button" class="chat-action" data-reply-message data-message-id="{{ $message->id }}" data-reply-sender="{{ $message->sender_name }}" data-reply-preview="{{ \Illuminate\Support\Str::limit($messagePreview, 180) }}">Reply</button>
                            @if($message->attachment_path)
                                <a class="chat-action" href="{{ route($attachmentDownloadRoute, [$conversation, $message]) }}">Save attachment</a>
                            @endif
                            @if($canDelete)
                                <form method="POST" action="{{ route($messageDeleteRoute, [$conversation, $message]) }}" data-delete-message-form>
                                    @csrf @method('DELETE')
                                    <button type="submit" class="chat-action danger">Delete</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="chat-empty" data-chat-empty>Start the conversation. Messages and attachments are private to this driver and dispatch team.</div>
            @endforelse
        </div>
        <form method="POST" action="{{ $sendUrl }}" enctype="multipart/form-data" class="chat-composer">@csrf
            <input type="hidden" name="reply_to_message_id" value="" data-reply-id>
            <div class="chat-reply-preview" data-reply-preview hidden>
                <div><strong>Replying to <span data-reply-sender></span></strong><p data-reply-text></p></div>
                <button type="button" class="chat-reply-cancel" data-cancel-reply aria-label="Cancel reply">×</button>
            </div>
            <label class="chat-attach-button" title="Attach a photo or PDF">📎<input type="file" name="attachment" accept="image/jpeg,image/png,image/webp,application/pdf" data-attachment-input></label>
            <textarea name="body" rows="2" maxlength="5000" placeholder="Write a message…" aria-label="Message" data-message-input>{{ old('body') }}</textarea>
            <button class="btn" type="submit">Send</button>
            <div class="chat-file-name" data-file-name></div>
            <small class="chat-composer-note">JPG, PNG, WEBP or PDF · 20 MB maximum. Photos are stored privately.</small>
        </form>
    </div>
</div></section>
@endsection
@push('scripts')<script src="{{ asset('js/messaging-chat.js') }}" defer></script>@endpush
