(function injectPaddlePinStyles() {
    if (document.getElementById('mp-paddle-pin-style')) return;
    const style = document.createElement('style');
    style.id = 'mp-paddle-pin-style';
    style.textContent = `
        .mp-paddle-pin { background: transparent !important; border: 0 !important; }
        .mp-paddle-pin svg { display: block; transition: transform .16s ease; transform-origin: bottom center; }
        .mp-paddle-pin:hover svg { transform: scale(1.15); }
    `;
    document.head.appendChild(style);
})();

function createPaddlePinIcon(color = '#16a34a', size = 1) {
    const w = Math.round(38 * size);
    const h = Math.round(50 * size);
    const safeColor = String(color || '#16a34a');
    const svg = `
        <svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}" viewBox="0 0 38 50" style="filter:drop-shadow(0 3px 5px rgba(15,23,42,.5));">
            <rect x="6" y="3" width="26" height="28" rx="8" fill="#ffffff" stroke="${safeColor}" stroke-width="2.6"/>
            <rect x="9" y="6" width="20" height="22" rx="5.5" fill="none" stroke="#e2e8f0" stroke-width="1.2"/>
            <circle cx="15" cy="13" r="1.15" fill="#94a3b8"/>
            <circle cx="23" cy="13" r="1.15" fill="#94a3b8"/>
            <circle cx="19" cy="17" r="1.15" fill="#94a3b8"/>
            <circle cx="15" cy="21" r="1.15" fill="#94a3b8"/>
            <circle cx="23" cy="21" r="1.15" fill="#94a3b8"/>
            <path d="M13.5 31 L15.5 35 L22.5 35 L24.5 31 Z" fill="#ffffff" stroke="${safeColor}" stroke-width="1.6" stroke-linejoin="round"/>
            <rect x="15.5" y="34" width="7" height="13" rx="2.2" fill="#ffffff" stroke="#0f172a" stroke-width="1.6"/>
            <line x1="16.5" y1="37.5" x2="21.5" y2="36.5" stroke="${safeColor}" stroke-width="1.4" stroke-linecap="round"/>
            <line x1="16.5" y1="40.8" x2="21.5" y2="39.8" stroke="${safeColor}" stroke-width="1.4" stroke-linecap="round"/>
            <line x1="16.5" y1="44" x2="21.5" y2="43" stroke="${safeColor}" stroke-width="1.4" stroke-linecap="round"/>
            <circle cx="30" cy="29" r="5" fill="#ffffff" stroke="${safeColor}" stroke-width="2"/>
            <circle cx="28.6" cy="27.8" r="0.8" fill="${safeColor}"/>
            <circle cx="31.2" cy="28.1" r="0.8" fill="${safeColor}"/>
            <circle cx="29.8" cy="30.4" r="0.8" fill="${safeColor}"/>
        </svg>
    `;

    return L.divIcon({
        className: 'mp-paddle-pin',
        html: svg,
        iconSize: [w, h],
        iconAnchor: [Math.round(w / 2), h - 3],
        popupAnchor: [0, -(h - 5)]
    });
}

class MatiLiveMap {
    constructor(opts) {
        this.containerId = opts.containerId;
        this.cardId      = opts.cardId || null;
        this.role        = opts.role || 'player';
        this.bounds      = opts.bounds;
        this.center      = opts.center;
        this.onPosition  = opts.onPosition || null;
        this.onLocationError = opts.onLocationError || null;

        this.map = null;
        this.satelliteLayer = null;
        this.labelsOverlay = null;
        this.streetLayer = null;
        this.markers = [];
        this.routeLayer = null;
        this.userMarker = null;
        this.userAccuracyCircle = null;

        this.watchId = null;
        this.followMe = false;
        this.userLat = null;
        this.userLng = null;
        this.travelMode = 'driving';
        this.activeDest = null;
        this.lastCourts = [];
    }

    init() {
        if (this.map) return this.map;
        this.map = L.map(this.containerId, {
            zoomControl: false,
            scrollWheelZoom: true,
            touchZoom: true,
            doubleClickZoom: true,
            minZoom: 11,
            maxZoom: 19,
            maxBounds: this.bounds,
            maxBoundsViscosity: 0.95
        }).setView(this.center, 13);

        L.control.zoom({ position: 'topright' }).addTo(this.map);

        if (this.cardId) {
            const cardEl = document.getElementById(this.cardId);
            const self = this;
            const FS = L.Control.extend({
                options: { position: 'topright' },
                onAdd: function () {
                    const div = L.DomUtil.create('div', 'leaflet-bar');
                    const a = L.DomUtil.create('a', '', div);
                    a.href = '#';
                    a.title = 'Fullscreen Map';
                    a.innerHTML = '<i class="bi bi-arrows-fullscreen" style="font-size:1rem"></i>';
                    L.DomEvent.on(a, 'click', e => {
                        L.DomEvent.preventDefault(e);
                        cardEl.classList.toggle('map-fs');
                        setTimeout(() => self.map.invalidateSize(true), 80);
                    });
                    return div;
                }
            });
            new FS().addTo(this.map);
            $(document).on('keydown', e => {
                if (e.key === 'Escape' && cardEl.classList.contains('map-fs')) {
                    cardEl.classList.remove('map-fs');
                    setTimeout(() => self.map.invalidateSize(true), 80);
                }
            });
        }

        this.satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Imagery &copy; Esri', maxZoom: 19
        }).addTo(this.map);
        this.labelsOverlay = L.tileLayer('https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', {
            maxZoom: 19
        }).addTo(this.map);
        this.streetLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors', maxZoom: 19
        });

        setTimeout(() => this.map.invalidateSize(true), 120);
        return this.map;
    }

    setLayer(layer) {
        if (!this.map) return;
        if (layer === 'street') {
            [this.satelliteLayer, this.labelsOverlay].forEach(l => this.map.hasLayer(l) && this.map.removeLayer(l));
            if (!this.map.hasLayer(this.streetLayer)) this.streetLayer.addTo(this.map);
        } else {
            if (this.map.hasLayer(this.streetLayer)) this.map.removeLayer(this.streetLayer);
            [this.satelliteLayer, this.labelsOverlay].forEach(l => !this.map.hasLayer(l) && l.addTo(this.map));
        }
    }

    isInsideMati(lat, lng) {
        return lat >= this.bounds[0][0] && lat <= this.bounds[1][0] &&
               lng >= this.bounds[0][1] && lng <= this.bounds[1][1];
    }

    updateUserMarker(lat, lng, accuracy = 35, label = 'Your Live GPS Location') {
        if (!this.map) this.init();
        this.userLat = lat;
        this.userLng = lng;

        const blueDot = L.divIcon({
            className: '',
            html: '<div class="gps-blue-dot"></div>',
            iconSize: [18, 18],
            iconAnchor: [9, 9]
        });

        if (!this.userMarker) {
            this.userMarker = L.marker([lat, lng], { icon: blueDot, zIndexOffset: 1000 }).addTo(this.map);
        } else {
            this.userMarker.setLatLng([lat, lng]);
        }
        this.userMarker.bindPopup(`<strong><i class="bi bi-crosshair text-primary me-1"></i>${MP.esc(label)}</strong><br><small>${lat.toFixed(5)}, ${lng.toFixed(5)}</small>`);

        if (!this.userAccuracyCircle) {
            this.userAccuracyCircle = L.circle([lat, lng], {
                radius: Math.min(accuracy, 250),
                color: '#2563eb',
                fillColor: '#3b82f6',
                fillOpacity: 0.14,
                weight: 1.5
            }).addTo(this.map);
        } else {
            this.userAccuracyCircle.setLatLng([lat, lng]).setRadius(Math.min(accuracy, 250));
        }

        if (this.followMe) {
            this.map.panTo([lat, lng], { animate: true, duration: 0.5 });
        }

        if (this.activeDest && this._lastRoutePos) {
            const movedKm = MP.haversineKm(this._lastRoutePos[0], this._lastRoutePos[1], lat, lng);
            if (movedKm > 0.03) {
                this.drawRoute(this.activeDest.lat, this.activeDest.lng, this.activeDest.name, this.travelMode, true);
            }
        }
    }

    startLiveTracking(enableFollow = true, onLocated = null) {
        if (!navigator.geolocation) {
            if (this.onLocationError) this.onLocationError('unsupported');
            return;
        }
        this.followMe = enableFollow;

        if (this.watchId !== null) {
            navigator.geolocation.clearWatch(this.watchId);
            this.watchId = null;
        }

        let firstFixDone = false;
        this.watchId = navigator.geolocation.watchPosition(
            (pos) => {
                const rawLat = pos.coords.latitude;
                const rawLng = pos.coords.longitude;
                const acc    = pos.coords.accuracy || 30;
                const inMati = this.isInsideMati(rawLat, rawLng);
                const useLat = inMati ? rawLat : this.center[0];
                const useLng = inMati ? rawLng : this.center[1];
                const label  = inMati
                    ? 'Your Live GPS Position (City of Mati)'
                    : 'Outside Mati City — Anchored to Mati Center';

                this.updateUserMarker(useLat, useLng, acc, label);
                if (!firstFixDone) {
                    firstFixDone = true;
                    this.map.setView([useLat, useLng], 15, { animate: true });
                    if (typeof onLocated === 'function') onLocated({ lat: useLat, lng: useLng, inMati, rawLat, rawLng });
                }
                if (typeof this.onPosition === 'function') {
                    this.onPosition({ lat: useLat, lng: useLng, inMati, accuracy: acc });
                }
            },
            (err) => {
                this.stopLiveTracking();
                if (typeof this.onLocationError === 'function') {
                    this.onLocationError(err.code === 1 ? 'denied' : 'unavailable', err.message);
                }
            },
            { enableHighAccuracy: true, maximumAge: 2000, timeout: 12000 }
        );
    }

    stopLiveTracking() {
        if (this.watchId !== null) {
            navigator.geolocation.clearWatch(this.watchId);
            this.watchId = null;
        }
        this.followMe = false;
    }

    toggleFollowMe() {
        if (this.followMe && this.watchId !== null) {
            this.stopLiveTracking();
            return false;
        }
        this.startLiveTracking(true);
        return true;
    }

    plotCourts(courts, fitAll = false) {
        if (!this.map) this.init();
        this.lastCourts = courts || [];
        this.markers.forEach(m => this.map.removeLayer(m));
        this.markers = [];

        const bounds = [];
        this.lastCourts.forEach(c => {
            const lat = parseFloat(c.latitude);
            const lng = parseFloat(c.longitude);
            if (!Number.isFinite(lat) || !Number.isFinite(lng) || (lat === 0 && lng === 0)) return;
            bounds.push([lat, lng]);

            const ls = c.live_status || { code: c.status || 'Open', label: c.status || 'Open', pin_color: '#16a34a' };
            const pinColor = ls.pin_color || '#16a34a';
            const pinIcon = createPaddlePinIcon(pinColor);

            const photos = c.photos || [];
            const photoHtml = photos.length >= 2
                ? `<div class="popup-photos btn-open-gallery" data-court="${c.court_id}"><img src="${MP.esc(photos[0].file_path)}" alt=""><img src="${MP.esc(photos[1].file_path)}" alt=""></div>`
                : `<div class="popup-photos btn-open-gallery" data-court="${c.court_id}"><img src="${MP.esc(c.cover_photo)}" alt=""></div>`;

            const distHtml = (c.distance_km !== null && c.distance_km !== undefined)
                ? `<div class="small text-primary fw-bold mb-1"><i class="bi bi-cursor-fill me-1"></i>${c.distance_km.toFixed(2)} km away</div>` : '';

            const closedInfo = (c.closed_days && c.closed_days !== 'None')
                ? `<div class="small text-danger fw-semibold"><i class="bi bi-calendar-x me-1"></i>Closed Days: ${MP.esc(c.closed_days)}</div>`
                : `<div class="small text-muted"><i class="bi bi-calendar-check me-1"></i>Open Daily</div>`;

            let actionBtns = '';
            if (this.role === 'player') {
                actionBtns = `<div class="d-flex gap-1 mt-2">
                    <button class="btn btn-sm btn-lime flex-fill btn-open-book" data-court="${c.court_id}">Book Court</button>
                    <button class="btn btn-sm btn-navy flex-fill btn-draw-route" data-lat="${lat}" data-lng="${lng}" data-name="${MP.esc(c.court_name)}"><i class="bi bi-sign-turn-right-fill me-1"></i>Navigate</button>
                </div>`;
            } else {
                actionBtns = `<div class="d-flex gap-1 mt-2">
                    <button class="btn btn-sm btn-navy flex-fill btn-draw-route" data-lat="${lat}" data-lng="${lng}" data-name="${MP.esc(c.court_name)}"><i class="bi bi-sign-turn-right-fill me-1"></i>Route</button>
                    <a class="btn btn-sm btn-outline-dark" target="_blank" href="https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}"><i class="bi bi-map"></i></a>
                </div>`;
            }

            const marker = L.marker([lat, lng], { icon: pinIcon }).addTo(this.map)
                .bindTooltip(`${MP.esc(c.court_name)} • ${MP.esc(ls.short || ls.code)}`, {
                    permanent: false, direction: 'top', offset: [0, -48], className: 'court-map-label'
                })
                .bindPopup(`<div style="min-width:250px">
                    ${photoHtml}
                    <h6 class="fw-bold mb-1">${MP.esc(c.court_name)}</h6>
                    <div class="small fw-bold mb-1" style="color:${pinColor}">${MP.esc(ls.label)}</div>
                    ${distHtml}
                    <div class="small text-muted mb-1"><i class="bi bi-geo-alt-fill text-danger me-1"></i>Brgy. ${MP.esc(c.barangay || '')} — ${MP.esc(c.barangay_address)}</div>
                    <div class="small text-muted mb-1"><i class="bi bi-person-badge me-1"></i>Owner: <strong>${MP.esc(c.owner_name || '')}</strong></div>
                    <div class="small text-muted"><i class="bi bi-clock me-1"></i>Hours: ${MP.esc(String(c.open_time).slice(0,5))} – ${MP.esc(String(c.close_time).slice(0,5))}</div>
                    ${closedInfo}
                    <div class="small fw-semibold text-primary mt-1">${MP.peso0(c.hourly_rate)}/hr &bull; Open Play ${MP.peso0(c.open_play_fee)}</div>
                    ${actionBtns}
                </div>`);

            this.markers.push(marker);
        });

        if (fitAll && bounds.length && !this.routeLayer) {
            this.map.fitBounds(bounds, { padding: [55, 55], maxZoom: 15 });
        }
    }

    drawRoute(destLat, destLng, destName, mode = null, silent = false) {
        if (!this.map) this.init();
        if (mode) this.travelMode = mode;
        this.activeDest = { lat: destLat, lng: destLng, name: destName };

        const sLat = this.userLat !== null ? this.userLat : this.center[0];
        const sLng = this.userLng !== null ? this.userLng : this.center[1];
        this._lastRoutePos = [sLat, sLng];

        const profile = this.travelMode === 'foot' ? 'foot' : 'driving';
        const url = `https://router.project-osrm.org/route/v1/${profile}/${sLng},${sLat};${destLng},${destLat}?overview=full&geometries=geojson&steps=true`;

        setTimeout(() => {
            this.map.invalidateSize(true);
            if (this.routeLayer) { this.map.removeLayer(this.routeLayer); this.routeLayer = null; }

            $.getJSON(url, (data) => {
                if (data.routes && data.routes[0]) {
                    const rt = data.routes[0];
                    const coords = rt.geometry.coordinates.map(p => [p[1], p[0]]);
                    const km = (rt.distance / 1000).toFixed(2);
                    const mins = Math.max(1, Math.round(rt.duration / 60));

                    this.routeLayer = L.polyline(coords, {
                        color: profile === 'foot' ? '#16a34a' : '#2563eb',
                        weight: 6,
                        opacity: 0.9,
                        dashArray: profile === 'foot' ? '8, 8' : null
                    }).addTo(this.map);

                    if (!silent) {
                        this.map.fitBounds(this.routeLayer.getBounds(), { padding: [55, 55] });
                    }

                    const steps = [];
                    (rt.legs || []).forEach(leg => {
                        (leg.steps || []).forEach(st => {
                            const name = st.name || 'Road';
                            const m = st.maneuver || {};
                            const mod = m.modifier ? (' ' + m.modifier) : '';
                            const distM = st.distance >= 1000 ? (st.distance / 1000).toFixed(2) + ' km' : Math.round(st.distance) + ' m';
                            const action = m.type === 'arrive' ? `Arrive at ${destName}` : `${(m.type || 'continue').replace(/_/g, ' ')}${mod} onto ${name}`;
                            steps.push({ action, dist: distM });
                        });
                    });

                    this.renderNavDrawer(destName, km, mins, steps, destLat, destLng);
                } else {
                    this.drawStraightFallback(sLat, sLng, destLat, destLng, destName);
                }
            }).fail(() => this.drawStraightFallback(sLat, sLng, destLat, destLng, destName));
        }, 120);
    }

    drawStraightFallback(sLat, sLng, destLat, destLng, destName) {
        const km = MP.haversineKm(sLat, sLng, destLat, destLng).toFixed(2);
        this.routeLayer = L.polyline([[sLat, sLng], [destLat, destLng]], { color: '#ef4444', weight: 4, dashArray: '6, 8' }).addTo(this.map);
        this.map.fitBounds(this.routeLayer.getBounds(), { padding: [60, 60] });
        this.renderNavDrawer(destName, km, Math.max(2, Math.round(parseFloat(km) * 3)), [
            { action: `Head toward ${destName}`, dist: km + ' km' }
        ], destLat, destLng);
    }

    renderNavDrawer(destName, km, mins, steps, destLat, destLng) {
        const $drawer = $(`#${this.cardId || this.containerId} .nav-drawer`);
        if (!$drawer.length) return;
        $drawer.find('.nav-dest-title').text(destName);
        $drawer.find('.nav-dest-meta').html(`<b>${km} km</b> &bull; ~${mins} min (${this.travelMode === 'foot' ? 'Walk' : 'Drive'})`);
        $drawer.find('.nav-gmap-link').attr('href', `https://www.google.com/maps/dir/?api=1&destination=${destLat},${destLng}&travelmode=${this.travelMode === 'foot' ? 'walking' : 'driving'}`);
        $drawer.find('.nav-drawer-steps').html(steps.map((s, idx) =>
            `<div class="nav-step-row"><span class="fw-bold text-primary">${idx + 1}.</span> ${MP.esc(s.action)} <span class="text-muted float-end">${MP.esc(s.dist)}</span></div>`
        ).join(''));
        $drawer.addClass('open');
    }

    clearRoute() {
        if (this.routeLayer && this.map) {
            this.map.removeLayer(this.routeLayer);
            this.routeLayer = null;
        }
        this.activeDest = null;
        $(`#${this.cardId || this.containerId} .nav-drawer`).removeClass('open');
    }

    resetOverview() {
        this.clearRoute();
        this.plotCourts(this.lastCourts, true);
    }
}

class MatiPinpointPicker {
    constructor({ containerId, latInput, lngInput, coordsLabel, bounds, defaultCenter }) {
        this.containerId = containerId;
        this.$lat = $(latInput);
        this.$lng = $(lngInput);
        this.$lbl = $(coordsLabel);
        this.bounds = bounds;
        this.defaultCenter = defaultCenter;
        this.map = null;
        this.marker = null;
    }

    ensureInit(lat = null, lng = null) {
        const initLat = (lat !== null && !isNaN(lat)) ? lat : (parseFloat(this.$lat.val()) || this.defaultCenter[0]);
        const initLng = (lng !== null && !isNaN(lng)) ? lng : (parseFloat(this.$lng.val()) || this.defaultCenter[1]);

        if (!this.map) {
            this.map = L.map(this.containerId, {
                minZoom: 11,
                maxZoom: 19,
                maxBounds: this.bounds,
                maxBoundsViscosity: 0.95
            }).setView([initLat, initLng], 14);

            L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19 }).addTo(this.map);
            L.tileLayer('https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19 }).addTo(this.map);

            this.marker = L.marker([initLat, initLng], {
                draggable: true,
                icon: createPaddlePinIcon('#16a34a')
            }).addTo(this.map);
            this.marker.on('dragend', () => {
                const pos = this.marker.getLatLng();
                this.setPoint(pos.lat, pos.lng, false);
            });
            this.map.on('click', (e) => {
                this.setPoint(e.latlng.lat, e.latlng.lng, false);
            });
        }

        this.setPoint(initLat, initLng, true);
        setTimeout(() => this.map.invalidateSize(true), 220);
    }

    setPoint(lat, lng, pan = true) {
        const clampedLat = Math.max(this.bounds[0][0], Math.min(this.bounds[1][0], lat));
        const clampedLng = Math.max(this.bounds[0][1], Math.min(this.bounds[1][1], lng));
        this.$lat.val(clampedLat.toFixed(7));
        this.$lng.val(clampedLng.toFixed(7));
        if (this.$lbl.length) {
            this.$lbl.html(`<i class="bi bi-pin-map-fill text-danger me-1"></i>Pinned: <b>${clampedLat.toFixed(5)}, ${clampedLng.toFixed(5)}</b>`);
        }
        if (this.marker) this.marker.setLatLng([clampedLat, clampedLng]);
        if (this.map && pan) this.map.setView([clampedLat, clampedLng], Math.max(this.map.getZoom(), 15));
    }

    useMyGps() {
        if (!navigator.geolocation) {
            MP.toast('Geolocation is not supported by your browser.', false);
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (p) => {
                const lat = p.coords.latitude, lng = p.coords.longitude;
                if (lat < this.bounds[0][0] || lat > this.bounds[1][0] || lng < this.bounds[0][1] || lng > this.bounds[1][1]) {
                    MP.toast('Detected GPS is outside Mati City. Please drag the pin manually inside Mati City.', false);
                } else {
                    this.setPoint(lat, lng, true);
                    MP.toast('Pin moved to your current GPS location in Mati City!');
                }
            },
            () => MP.toast('Please enable Location permissions in your browser/device settings.', false),
            { enableHighAccuracy: true, timeout: 10000 }
        );
    }
}

window.createPaddlePinIcon = createPaddlePinIcon;
window.MatiLiveMap = MatiLiveMap;
window.MatiPinpointPicker = MatiPinpointPicker;
