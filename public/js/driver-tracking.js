(() => {
    const startButton = document.getElementById('start-location-sharing');
    const stopButton = document.getElementById('stop-location-sharing');
    const state = document.getElementById('driver-location-state');
    if (!startButton || !stopButton || !state) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const shareUrl = '/driver/location/sharing';
    const updateUrl = '/driver/location';
    let watchId = null;
    let lastSentAt = 0;
    let busy = false;

    const show = (message) => { state.textContent = message; };

    async function post(url, payload) {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload)
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || `Request failed (${response.status})`);
        return data;
    }

    async function sendPosition(position) {
        const now = Date.now();
        if (busy || now - lastSentAt < 10000) return;
        busy = true;
        try {
            const coords = position.coords;
            await post(updateUrl, {
                latitude: coords.latitude,
                longitude: coords.longitude,
                accuracy: coords.accuracy,
                heading: coords.heading,
                speed: coords.speed
            });
            lastSentAt = now;
            show(`Sharing your location. Last sent ${new Date().toLocaleTimeString()}. Accuracy ±${Math.round(coords.accuracy || 0)} m.`);
        } catch (error) {
            show(error.message);
        } finally {
            busy = false;
        }
    }

    function beginWatch() {
        if (!('geolocation' in navigator)) {
            show('This browser does not support GPS location sharing.');
            return;
        }
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = navigator.geolocation.watchPosition(
            sendPosition,
            (error) => {
                const messages = {
                    1: 'Location permission was denied. Allow location access in your browser settings to share GPS.',
                    2: 'Your device could not determine a location. Check GPS and network settings.',
                    3: 'GPS request timed out. Keep trying when you have a stronger signal.'
                };
                show(messages[error.code] || error.message || 'Unable to read your location.');
            },
            { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 }
        );
        stopButton.disabled = false;
        show('Waiting for your device GPS location…');
    }

    startButton.addEventListener('click', async () => {
        startButton.disabled = true;
        try {
            const result = await post(shareUrl, { enabled: true });
            show(result.message || 'Location sharing enabled. Requesting GPS permission…');
            beginWatch();
        } catch (error) {
            show(error.message);
        } finally {
            startButton.disabled = false;
        }
    });

    stopButton.addEventListener('click', async () => {
        stopButton.disabled = true;
        if (watchId !== null) {
            navigator.geolocation.clearWatch(watchId);
            watchId = null;
        }
        try {
            const result = await post(shareUrl, { enabled: false });
            show(result.message || 'Location sharing stopped.');
        } catch (error) {
            show(error.message);
            stopButton.disabled = false;
        }
    });

    // A page reload does not silently restart GPS. The driver must tap Start sharing.
})();
