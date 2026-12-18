(() => {
    const mapElement = document.getElementById('driver-tracking-map');
    if (!mapElement || typeof L === 'undefined') return;

    const url = mapElement.dataset.locationsUrl;
    const count = document.getElementById('tracking-count');
    const list = document.getElementById('tracking-driver-list');
    const refresh = document.getElementById('refresh-driver-map');
    const map = L.map(mapElement).setView([43.65, -79.9], 8);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(map);

    const markers = L.layerGroup().addTo(map);
    let hasFitted = false;

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[char]));

    async function loadLocations() {
        if (refresh) refresh.disabled = true;
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!response.ok) throw new Error(`Unable to load locations (${response.status})`);
            const data = await response.json();
            const locations = data.locations || [];
            markers.clearLayers();
            list.innerHTML = '';

            const bounds = [];
            locations.forEach((driver) => {
                const point = [Number(driver.latitude), Number(driver.longitude)];
                if (!Number.isFinite(point[0]) || !Number.isFinite(point[1])) return;
                bounds.push(point);

                const age = driver.age_seconds == null ? 'Unknown' :
                    driver.age_seconds < 60 ? `${driver.age_seconds}s ago` : `${Math.floor(driver.age_seconds / 60)}m ago`;
                const color = driver.stale ? '#8a8f98' : '#16834a';
                const marker = L.circleMarker(point, {
                    radius: 9, color, fillColor: color, fillOpacity: 0.85, weight: 2
                });
                const load = driver.load
                    ? `<p><b>Load:</b> ${escapeHtml(driver.load.number || 'Unnumbered')} · ${escapeHtml(driver.load.status || '')}</p><p><b>Route:</b> ${escapeHtml(driver.load.pickup || '—')} → ${escapeHtml(driver.load.delivery || '—')}</p>`
                    : '<p>No load currently linked to this driver.</p>';
                marker.bindPopup(`<strong>${escapeHtml(driver.driver)}</strong><p>${driver.stale ? 'Stale GPS update' : 'Live GPS update'} · ${escapeHtml(age)}</p>${load}`);
                marker.addTo(markers);

                const card = document.createElement('article');
                card.className = `tracking-driver-card${driver.stale ? ' is-stale' : ''}`;
                card.innerHTML = `<div><strong>${escapeHtml(driver.driver)}</strong><span>${driver.stale ? 'Stale location' : 'Sharing location'} · ${escapeHtml(age)}</span></div><div class="tracking-driver-route">${driver.load ? `${escapeHtml(driver.load.number || 'Load')} · ${escapeHtml(driver.load.pickup || '—')} → ${escapeHtml(driver.load.delivery || '—')}` : 'No assigned load'}</div>`;
                card.addEventListener('click', () => {
                    map.setView(point, 14);
                    marker.openPopup();
                });
                list.appendChild(card);
            });

            count.textContent = `${locations.length} driver(s) currently sharing location`;
            if (bounds.length && !hasFitted) {
                map.fitBounds(bounds, { padding: [30, 30], maxZoom: 11 });
                hasFitted = true;
            }
            if (!locations.length) {
                list.innerHTML = '<div class="card empty-state">No active GPS locations. Drivers must sign in and tap “Start sharing” to appear here.</div>';
            }
        } catch (error) {
            count.textContent = error.message;
        } finally {
            if (refresh) refresh.disabled = false;
        }
    }

    refresh?.addEventListener('click', loadLocations);
    loadLocations();
    window.setInterval(loadLocations, 15000);
})();
