<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class PwaController extends Controller
{
    public function serviceWorker(): Response
    {
        $web = config('services.firebase.web', []);
        $firebaseConfigured = filled($web['api_key'] ?? null)
            && filled($web['project_id'] ?? null)
            && filled($web['messaging_sender_id'] ?? null)
            && filled($web['app_id'] ?? null);

        $firebaseScript = '';
        if ($firebaseConfigured) {
            $config = json_encode([
                'apiKey' => $web['api_key'],
                'authDomain' => $web['auth_domain'] ?? '',
                'projectId' => $web['project_id'],
                'messagingSenderId' => $web['messaging_sender_id'],
                'appId' => $web['app_id'],
            ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

            $firebaseScript = "
importScripts('https://www.gstatic.com/firebasejs/10.13.2/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.13.2/firebase-messaging-compat.js');
firebase.initializeApp({$config});
const rosewellMessaging = firebase.messaging();
rosewellMessaging.onBackgroundMessage((payload) => {
    const title = payload.notification?.title || 'Rosewell Logistics';
    const options = {
        body: payload.notification?.body || 'You have a new update.',
        icon: '/images/pwa-192.png',
        badge: '/images/pwa-192.png',
        data: payload.data || {}
    };
    self.registration.showNotification(title, options);
});
";
        }

        $script = $firebaseScript . "
const ROSEWELL_CACHE = 'rosewell-static-v1';
const ROSEWELL_ASSETS = [
    '/offline.html',
    '/css/app.css',
    '/js/site.js',
    '/images/rosewell-logo.webp',
    '/images/pwa-192.png',
    '/images/pwa-512.png',
    '/manifest.webmanifest'
];
self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(ROSEWELL_CACHE).then((cache) => cache.addAll(ROSEWELL_ASSETS)).catch(() => null));
    self.skipWaiting();
});
self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key.startsWith('rosewell-') && key !== ROSEWELL_CACHE).map((key) => caches.delete(key)))));
    self.clients.claim();
});
self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
        return;
    }
    if (ROSEWELL_ASSETS.includes(url.pathname)) {
        event.respondWith(caches.match(request).then((cached) => cached || fetch(request)));
    }
});
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = event.notification.data?.url || '/driver/';
    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
        for (const client of windows) {
            if ('focus' in client) {
                client.navigate(target);
                return client.focus();
            }
        }
        return clients.openWindow(target);
    }));
});
";

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }
}
