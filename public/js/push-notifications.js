(() => {
    const config = window.ROSEWELL_PUSH;
    if (!config || !('serviceWorker' in navigator) || !window.firebase) return;

    let messaging;
    try {
        if (!firebase.apps.length) firebase.initializeApp(config.firebase);
        messaging = firebase.messaging();
    } catch (error) {
        console.warn('Rosewell push initialization failed.', error);
        return;
    }

    const buttons = document.querySelectorAll('[data-enable-push]');
    buttons.forEach((button) => button.addEventListener('click', async () => {
        const original = button.textContent;
        button.disabled = true;
        button.textContent = 'Enabling…';
        try {
            const permission = await Notification.requestPermission();
            if (permission !== 'granted') throw new Error('Allow notifications in your browser settings to enable push alerts.');
const workerUrl = '/service-worker.js?firebaseConfig=' +
    encodeURIComponent(JSON.stringify(config.firebase));

const registration = await navigator.serviceWorker.register(workerUrl);            const token = await messaging.getToken({
                vapidKey: config.vapidKey,
                serviceWorkerRegistration: registration
            });
            if (!token) throw new Error('Firebase did not return a device token. Check the Firebase web and VAPID configuration.');
            const response = await fetch(config.subscribeUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ token, platform: /iPhone|iPad|iPod/i.test(navigator.userAgent) ? 'ios-web' : 'web' })
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.message || 'Could not register this device.');
            button.textContent = 'Push enabled';
        } catch (error) {
            alert(error.message || 'Push notifications could not be enabled.');
            button.textContent = original;
        } finally {
            button.disabled = false;
        }
    }));

    messaging.onMessage((payload) => {
        const title = payload.notification?.title || 'Rosewell Logistics';
        const body = payload.notification?.body || 'You have a new update.';
        window.dispatchEvent(new CustomEvent('rosewell:push', { detail: payload }));
        if (Notification.permission === 'granted') {
            try { new Notification(title, { body, icon: '/images/pwa-192.png' }); } catch (_) {}
        }
    });
})();
