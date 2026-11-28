import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

const panel = document.querySelector('[data-delivery-tracking]');

if (panel) {
    const map = L.map(panel.querySelector('[data-tracking-map]')).setView([25.2, 85.75], 11);
    const status = panel.querySelector('[data-tracking-status]');
    const updated = panel.querySelector('[data-location-updated]');
    const error = panel.querySelector('[data-tracking-error]');
    const canShare = panel.dataset.canShare === 'true';
    const path = L.polyline([], { color: '#1d5b3b', weight: 5, opacity: 0.8 }).addTo(map);
    const driverIcon = L.icon({
        iconUrl: markerIcon,
        iconRetinaUrl: markerIcon2x,
        shadowUrl: markerShadow,
        iconSize: [25, 41],
        iconAnchor: [12, 41],
        popupAnchor: [1, -34],
        shadowSize: [41, 41],
    });

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(map);

    let driverMarker = null;
    let watchId = null;
    let lastSentAt = 0;
    let isRefreshing = false;

    const clearError = () => {
        error.hidden = true;
        error.textContent = '';
    };

    const showError = (message) => {
        error.textContent = message;
        error.hidden = false;
    };

    const request = async (url, method = 'GET', body = null) => {
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        const options = { method, headers, credentials: 'same-origin' };

        if (body !== null) {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = panel.dataset.csrfToken;
            options.body = JSON.stringify(body);
        }

        const response = await fetch(url, options);
        const result = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(result.message || `Tracking request failed (${response.status}).`);
        }

        return result;
    };

    const updateNavigation = (latitude, longitude) => {
        const link = panel.querySelector('[data-live-navigation]');
        if (!canShare || !link) return;

        const url = new URL(link.href);
        url.searchParams.set('origin', `${latitude},${longitude}`);
        url.searchParams.set('destination', panel.dataset.destination);
        url.searchParams.set('travelmode', 'driving');
        link.href = url.toString();
    };

    const stopLocationWatch = () => {
        if (watchId !== null && navigator.geolocation) {
            navigator.geolocation.clearWatch(watchId);
            watchId = null;
        }
    };

    const renderLocations = (data) => {
        const locations = data.locations || [];
        const points = locations.map((location) => [
            Number(location.latitude),
            Number(location.longitude),
        ]);
        const latest = locations[locations.length - 1];

        if (points.length > 0) {
            path.setLatLngs(points);
            if (!driverMarker) {
                driverMarker = L.marker(points[points.length - 1], { icon: driverIcon })
                    .addTo(map)
                    .bindPopup('Assigned driver');
            } else {
                driverMarker.setLatLng(points[points.length - 1]);
            }
            map.panTo(points[points.length - 1]);

            const recordedAt = new Date(latest.recorded_at);
            updated.textContent = `Last location update: ${recordedAt.toLocaleString()} · ±${Math.round(Number(latest.accuracy_m || 0))} m`;
            updateNavigation(points[points.length - 1][0], points[points.length - 1][1]);
        } else {
            updated.textContent = 'Waiting for the driver to start sharing.';
        }

        status.textContent = data.tracking_active
            ? 'Live tracking is on'
            : (points.length ? 'Sharing is stopped · last location shown' : 'Waiting for driver location');

        if (canShare && !data.tracking_active) {
            stopLocationWatch();
        }
    };

    const refresh = async () => {
        if (isRefreshing) return;
        isRefreshing = true;
        try {
            renderLocations(await request(panel.dataset.trackingUrl));
        } catch (requestError) {
            showError(requestError.message);
        } finally {
            isRefreshing = false;
        }
    };

    const sendLocation = async (position, endpoint) => {
        const { latitude, longitude, accuracy } = position.coords;
        await request(endpoint, 'POST', {
            latitude,
            longitude,
            accuracy_m: Math.min(500, accuracy || 0),
        });
        lastSentAt = Date.now();
        clearError();
        refresh();
    };

    const startLocationWatch = () => {
        stopLocationWatch();
        lastSentAt = Date.now();
        watchId = navigator.geolocation.watchPosition((position) => {
            if (Date.now() - lastSentAt < 10000) return;
            sendLocation(position, panel.dataset.locationUrl).catch((requestError) => {
                showError(requestError.message);
                if (requestError.message.includes('(409)')) stopLocationWatch();
            });
        }, (geoError) => {
            showError(`Could not read your location: ${geoError.message}`);
            stopLocationWatch();
        }, { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
    };

    if (canShare) {
        const consent = panel.querySelector('[data-tracking-consent]');
        const startButton = panel.querySelector('[data-tracking-start]');
        const stopButton = panel.querySelector('[data-tracking-stop]');

        startButton.addEventListener('click', () => {
            clearError();
            if (!consent.checked) {
                showError('Please agree to share your location before starting.');
                return;
            }
            if (!navigator.geolocation) {
                showError('This browser does not support location sharing.');
                return;
            }

            startButton.disabled = true;
            navigator.geolocation.getCurrentPosition(async (position) => {
                try {
                    await request(panel.dataset.startUrl, 'POST', {
                        consent: true,
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                        accuracy_m: Math.min(500, position.coords.accuracy || 0),
                    });
                    lastSentAt = Date.now();
                    updateNavigation(position.coords.latitude, position.coords.longitude);
                    startLocationWatch();
                    await refresh();
                } catch (requestError) {
                    showError(requestError.message);
                } finally {
                    startButton.disabled = false;
                }
            }, (geoError) => {
                showError(`Could not read your location: ${geoError.message}`);
                startButton.disabled = false;
            }, { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
        });

        stopButton.addEventListener('click', async () => {
            clearError();
            stopLocationWatch();
            stopButton.disabled = true;
            try {
                await request(panel.dataset.stopUrl, 'POST', {});
                await refresh();
            } catch (requestError) {
                showError(requestError.message);
            } finally {
                stopButton.disabled = false;
            }
        });
    }

    refresh();
    window.setInterval(refresh, 8000);
}
