// Handle notification clicks before loading Firebase.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const targetUrl = event.notification.data?.url || '/';

    event.waitUntil(
        self.clients.matchAll({
            type: 'window',
            includeUncontrolled: true
        }).then((clientList) => {
            for (const client of clientList) {
                if ('focus' in client) {
                    return client.focus();
                }
            }

            return self.clients.openWindow(targetUrl);
        })
    );
});

// Load Firebase Messaging.
importScripts('https://www.gstatic.com/firebasejs/10.13.2/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.13.2/firebase-messaging-compat.js');

// Read Firebase configuration passed during registration.
const params = new URL(self.location.href).searchParams;

let firebaseConfig = {};

try {
    firebaseConfig = JSON.parse(
        params.get('firebaseConfig') || '{}'
    );
} catch (error) {
    console.error('Invalid Firebase configuration:', error);
}

if (firebaseConfig.projectId) {
    firebase.initializeApp(firebaseConfig);

    const messaging = firebase.messaging();

    messaging.onBackgroundMessage((payload) => {
        const title =
            payload.notification?.title || 'Rosewell Logistics';

        const options = {
            body: payload.notification?.body || 'You have a new update.',
            icon: '/images/pwa-192.png',
            data: payload.data || {}
        };

        return self.registration.showNotification(title, options);
    });
}