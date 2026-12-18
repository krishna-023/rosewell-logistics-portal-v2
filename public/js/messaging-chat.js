(() => {
    const chat = document.querySelector('[data-chat]');
    if (!chat) return;

    const list = chat.querySelector('[data-chat-messages]');
    const pollUrl = chat.dataset.pollUrl;
    const attachmentBase = chat.dataset.attachmentBase || '';
    const downloadBase = chat.dataset.downloadBase || '';
    const deleteBase = chat.dataset.deleteBase || '';
    const sendForm = chat.querySelector('.chat-composer');
    const csrfToken = sendForm?.querySelector('input[name="_token"]')?.value || '';
    const replyId = sendForm?.querySelector('[data-reply-id]');
    const replyPreview = sendForm?.querySelector('[data-reply-preview]');
    const replySender = sendForm?.querySelector('[data-reply-sender]');
    const replyText = sendForm?.querySelector('[data-reply-text]');
    const messageInput = sendForm?.querySelector('[data-message-input]');
    let lastId = Number(chat.dataset.lastId || 0);
    const seen = new Set([...list.querySelectorAll('[data-message-id]')].map((node) => Number(node.dataset.messageId)));

    const makeElement = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    };

    const appendActions = (bubble, message) => {
        const actions = makeElement('div', 'chat-message-actions');
        const textToCopy = message.body || (message.attachment_name ? `Attachment: ${message.attachment_name}` : '');
        if (textToCopy) {
            const copy = makeElement('button', 'chat-action', 'Copy');
            copy.type = 'button';
            copy.dataset.copyMessage = '';
            copy.dataset.copyText = textToCopy;
            actions.appendChild(copy);
        }
        const reply = makeElement('button', 'chat-action', 'Reply');
        reply.type = 'button';
        reply.dataset.replyMessage = '';
        reply.dataset.messageId = String(message.id);
        reply.dataset.replySender = message.sender_name || 'Rosewell';
        reply.dataset.replyPreview = String(message.body || (message.attachment_name ? `Attachment: ${message.attachment_name}` : 'Message')).slice(0, 180);
        actions.appendChild(reply);

        if (message.attachment_download_url) {
            const save = makeElement('a', 'chat-action', 'Save attachment');
            save.href = message.attachment_download_url;
            actions.appendChild(save);
        }

        if (message.can_delete) {
            const form = makeElement('form');
            form.method = 'POST';
            form.action = deleteBase.replace('__MESSAGE__', encodeURIComponent(message.id));
            form.dataset.deleteMessageForm = '';
            const token = makeElement('input');
            token.type = 'hidden'; token.name = '_token'; token.value = csrfToken;
            const method = makeElement('input');
            method.type = 'hidden'; method.name = '_method'; method.value = 'DELETE';
            const button = makeElement('button', 'chat-action danger', 'Delete');
            button.type = 'submit';
            form.append(token, method, button);
            actions.appendChild(form);
        }
        bubble.appendChild(actions);
    };

    const appendMessage = (message) => {
        if (!message || seen.has(Number(message.id))) return;
        seen.add(Number(message.id));
        const empty = list.querySelector('[data-chat-empty]');
        if (empty) empty.remove();

        const article = makeElement('article', `chat-message ${message.mine ? 'mine' : 'theirs'}`);
        article.dataset.messageId = String(message.id);
        const bubble = makeElement('div', 'chat-bubble');
        bubble.appendChild(makeElement('div', 'chat-sender', message.sender_name || 'Rosewell'));
        if (message.sender_username) bubble.appendChild(makeElement('div', 'chat-sender-username', `Login: ${message.sender_username}`));

        if (message.reply_to) {
            const quote = makeElement('blockquote', 'chat-reply-quote');
            quote.appendChild(makeElement('strong', '', `Replying to ${message.reply_to.sender_name || 'message'}`));
            quote.appendChild(makeElement('span', '', message.reply_to.preview || 'Original message'));
            bubble.appendChild(quote);
        }
        if (message.body) bubble.appendChild(makeElement('p', '', message.body));

        if (message.attachment_url) {
            if ((message.attachment_mime || '').startsWith('image/')) {
                const link = makeElement('a', 'chat-image-link');
                link.href = message.attachment_url; link.target = '_blank'; link.rel = 'noopener';
                const image = makeElement('img', 'chat-attachment-image');
                image.src = message.attachment_url; image.alt = message.attachment_name || 'Shared image';
                link.appendChild(image); bubble.appendChild(link);
            } else {
                const link = makeElement('a', 'chat-file');
                link.href = message.attachment_url; link.target = '_blank'; link.rel = 'noopener';
                link.textContent = `📎 ${message.attachment_name || 'Open attachment'}`;
                bubble.appendChild(link);
            }
        }

        if (message.mine && Array.isArray(message.delivery_attempts) && message.delivery_attempts.length) {
            const deliveries = makeElement('div', 'chat-delivery');
            message.delivery_attempts.forEach((attempt) => deliveries.appendChild(makeElement('span', '', `${String(attempt.channel || '').toUpperCase()}: ${String(attempt.status || '').replaceAll('_', ' ')}`)));
            bubble.appendChild(deliveries);
        }
        const meta = makeElement('div', 'chat-meta');
        meta.appendChild(makeElement('time', '', message.sent_at || 'Just now'));
        if (message.mine) {
            const status = makeElement('span', '', message.read_by_recipient ? 'Read' : 'Sent');
            status.dataset.readState = ''; meta.appendChild(status);
        }
        bubble.appendChild(meta);
        appendActions(bubble, message);
        article.appendChild(bubble); list.appendChild(article); list.scrollTop = list.scrollHeight;
    };

    let pollTimer = null;
    let pollDelay = 5000;
    let polling = false;
    const schedulePoll = (delay = pollDelay) => {
        window.clearTimeout(pollTimer);
        if (!document.hidden) pollTimer = window.setTimeout(poll, delay);
    };
    const poll = async () => {
        if (polling || document.hidden) return;
        polling = true;
        try {
            const response = await fetch(`${pollUrl}?after_id=${lastId}`, {
                credentials: 'same-origin', cache: 'no-store',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error(`Message refresh failed (${response.status}).`);
            const data = await response.json();
            (data.messages || []).forEach((message) => { appendMessage(message); lastId = Math.max(lastId, Number(message.id)); });
            (data.read_updates || []).forEach((update) => {
                const state = list.querySelector(`[data-message-id="${Number(update.id)}"] [data-read-state]`);
                if (state && update.read) state.textContent = 'Read';
            });
            pollDelay = 5000;
        } catch (error) {
            pollDelay = Math.min(Math.max(pollDelay * 2, 10000), 30000);
        } finally {
            polling = false; schedulePoll();
        }
    };

    const showReply = (button) => {
        if (!replyId || !replyPreview) return;
        replyId.value = button.dataset.messageId || '';
        if (replySender) replySender.textContent = button.dataset.replySender || 'Message';
        if (replyText) replyText.textContent = button.dataset.replyPreview || '';
        replyPreview.hidden = false;
        messageInput?.focus();
    };
    const clearReply = () => {
        if (replyId) replyId.value = '';
        if (replyPreview) replyPreview.hidden = true;
        if (replySender) replySender.textContent = '';
        if (replyText) replyText.textContent = '';
    };

    const copyText = async (value) => {
        if (!value) return;
        try {
            if (navigator.clipboard?.writeText) await navigator.clipboard.writeText(value);
            else {
                const field = document.createElement('textarea');
                field.value = value; field.style.position = 'fixed'; field.style.opacity = '0';
                document.body.appendChild(field); field.select();
                const copied = document.execCommand('copy'); field.remove();
                if (!copied) throw new Error('Clipboard unavailable');
            }
            const notice = makeElement('div', 'chat-action-feedback', 'Copied to clipboard');
            chat.appendChild(notice); window.setTimeout(() => notice.remove(), 1800);
        } catch (error) {
            window.alert('Copy was blocked by the browser. Please select and copy the message manually.');
        }
    };

    list.addEventListener('click', (event) => {
        const copy = event.target.closest('[data-copy-message]');
        if (copy) { event.preventDefault(); copyText(copy.dataset.copyText || ''); return; }
        const reply = event.target.closest('[data-reply-message]');
        if (reply) { event.preventDefault(); showReply(reply); }
    });
    sendForm?.querySelector('[data-cancel-reply]')?.addEventListener('click', clearReply);
    list.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-delete-message-form]');
        if (form && !window.confirm('Delete this message and its attachment, if any? This cannot be undone.')) event.preventDefault();
    });

    list.scrollTop = list.scrollHeight;
    schedulePoll(1200);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) window.clearTimeout(pollTimer);
        else { pollDelay = 5000; schedulePoll(250); }
    });

    const fileInput = chat.querySelector('[data-attachment-input]');
    const fileName = chat.querySelector('[data-file-name]');
    fileInput?.addEventListener('change', () => { fileName.textContent = fileInput.files?.[0]?.name || ''; });
    sendForm?.addEventListener('submit', (event) => {
        const body = messageInput?.value.trim();
        const hasFile = fileInput?.files?.length > 0;
        if (!body && !hasFile) { event.preventDefault(); return; }
        const button = sendForm.querySelector('button[type="submit"]');
        if (button) { button.disabled = true; button.textContent = 'Sending…'; }
    });
})();
