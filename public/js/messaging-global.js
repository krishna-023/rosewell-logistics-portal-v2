(() => {
    const body = document.body;
    const feedUrl = body?.dataset.notificationsUrl;
    const readBase = body?.dataset.notificationReadBase;
    if (!feedUrl || !readBase) return;

    const badges = [...document.querySelectorAll('[data-message-count]')];
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let initialized = false;
    let knownIds = new Set();

    const setCount = (count) => {
        badges.forEach((badge) => {
            badge.textContent = count > 99 ? '99+' : (count > 0 ? String(count) : '');
            badge.hidden = count <= 0;
        });
    };

    const markRead = async (id) => {
        try {
            const response = await fetch(`${readBase}/${encodeURIComponent(id)}/read`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            if (response.ok) {
                const data = await response.json();
                setCount(data.unread_count || 0);
            }
        } catch (error) {
            // The unread badge will refresh on the next poll.
        }
    };

    let pollTimer = null;
    let pollDelay = 12000;
    let polling = false;

    const schedulePoll = (delay = pollDelay) => {
        window.clearTimeout(pollTimer);
        if (!document.hidden) pollTimer = window.setTimeout(poll, delay);
    };

    const poll = async () => {
        if (polling || document.hidden) return;
        polling = true;
        try {
            const response = await fetch(feedUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error(`Notification refresh failed (${response.status}).`);
            const data = await response.json();
            setCount(data.unread_count || 0);

            for (const item of (data.items || [])) {
                if (!initialized) {
                    knownIds.add(item.id);
                    continue;
                }
                if (knownIds.has(item.id)) continue;
                knownIds.add(item.id);
                const notificationData = item.data || {};
                if ('Notification' in window && Notification.permission === 'granted') {
                    const notice = new Notification(notificationData.title || notificationData.sender_name || 'New Rosewell update', {
                        body: notificationData.body || notificationData.preview || 'You have a new dispatch update.',
                        tag: `rosewell-${item.id}`,
                    });
                    notice.onclick = () => {
                        window.focus();
                        markRead(item.id).finally(() => {
                            if (notificationData.url) window.location.href = notificationData.url;
                        });
                        notice.close();
                    };
                }
            }
            initialized = true;
            pollDelay = 12000;
        } catch (error) {
            pollDelay = Math.min(Math.max(pollDelay * 2, 20000), 60000);
        } finally {
            polling = false;
            schedulePoll();
        }
    };

    schedulePoll(900);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            window.clearTimeout(pollTimer);
        } else {
            pollDelay = 12000;
            schedulePoll(300);
        }
    });

    document.querySelectorAll('[data-enable-notifications]').forEach((button) => {
        button.addEventListener('click', async () => {
            if (!('Notification' in window)) {
                button.textContent = 'Browser alerts unsupported';
                return;
            }
            const permission = await Notification.requestPermission();
            button.textContent = permission === 'granted' ? 'Browser alerts enabled' : 'Browser alerts not enabled';
            button.disabled = permission === 'granted';
        });
    });
})();
