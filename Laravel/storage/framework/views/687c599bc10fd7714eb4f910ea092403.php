<?php $__env->startSection('content'); ?>
<div class="card" style="margin-bottom:16px;">
    <h1 class="title">Rumah Sakit Rujukan</h1>
    <p class="subtitle">Fitur ini memakai OpenStreetMap + geolokasi browser untuk mencari rumah sakit dan puskesmas secara real-time.</p>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="hospital-toolbar">
        <div class="field" style="margin-bottom:0; flex:1; min-width:220px;">
            <label class="label" for="facilityQuery">Cari fasilitas</label>
            <input class="input" id="facilityQuery" type="text" value="puskesmas hospital clinic" placeholder="contoh: puskesmas / hospital">
        </div>
        <div class="field" style="margin-bottom:0; width:170px;">
            <label class="label" for="radiusSelect">Radius</label>
            <select id="radiusSelect">
                <option value="3000">3 km</option>
                <option value="5000">5 km</option>
                <option value="10000" selected>10 km</option>
                <option value="20000">20 km</option>
                <option value="50000">50 km</option>
            </select>
        </div>
        <div class="field" style="margin-bottom:0; width:180px;">
            <label class="label" for="travelModeSelect">Mode rute</label>
            <select id="travelModeSelect">
                <option value="driving" selected>Mobil</option>
                <option value="walking">Jalan kaki</option>
                <option value="transit">Transport umum</option>
                <option value="bicycling">Sepeda</option>
            </select>
        </div>
        <div class="cta-row" style="margin-top:0;">
            <button class="btn btn-primary" id="useLocationButton" type="button">Gunakan Lokasi Saya</button>
            <button class="btn btn-secondary" id="searchButton" type="button">Cari Ulang</button>
        </div>
    </div>

    <div id="hospitalStatus" class="subtitle hospital-status" style="margin-top:8px;">Meminta akses lokasi perangkat Anda...</div>
</div>

<div class="grid grid-2">
    <div class="card" style="padding:0; overflow:hidden;">
        <div id="hospitalMap" class="map-canvas"></div>
    </div>

    <div class="card">
        <h2 style="margin-top:0; font-family:'Sora', sans-serif;">Hasil Pencarian</h2>
        <div id="hospitalList" class="hospital-list"></div>
    </div>
</div>

<link
    rel="stylesheet"
    href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
    integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY="
    crossorigin=""
/>
<script
    src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
    integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
    crossorigin=""
></script>

<script>
(() => {
    const nearbyUrl = <?php echo json_encode(route('hospitals.nearby'), 15, 512) ?>;

    const statusEl = document.getElementById('hospitalStatus');
    const listEl = document.getElementById('hospitalList');
    const queryEl = document.getElementById('facilityQuery');
    const radiusEl = document.getElementById('radiusSelect');
    const travelModeEl = document.getElementById('travelModeSelect');

    let userLat = null;
    let userLng = null;
    let gpsWatchId = null;
    let lastFetchAt = 0;
    let lastFetchLat = null;
    let lastFetchLng = null;
    let lastFetchRadius = null;
    let lastFetchQuery = '';
    let watchFetchTimer = null;

    let map = null;
    let mapReady = false;

    let userMarker = null;
    let facilityMarkers = [];

    const updateStatus = (text, isError = false) => {
        statusEl.textContent = text;
        statusEl.classList.toggle('is-error', Boolean(isError));
    };

    const getRadiusValue = () => {
        const parsed = Number.parseInt(radiusEl?.value || '10000', 10);
        if (!Number.isFinite(parsed)) {
            return 10000;
        }

        return Math.min(50000, Math.max(1000, parsed));
    };

    const ensureMap = (lat, lng) => {
        if (!mapReady) {
            map = L.map('hospitalMap').setView([lat, lng], 14);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors',
            }).addTo(map);
            mapReady = true;
        } else {
            map.setView([lat, lng], 14);
        }
    };

    const setCurrentLocation = (lat, lng) => {
        userLat = lat;
        userLng = lng;

        ensureMap(userLat, userLng);

        if (userMarker) {
            map.removeLayer(userMarker);
        }

        userMarker = L.marker([userLat, userLng]).addTo(map);
        userMarker.bindPopup('Lokasi GPS Anda').openPopup();
        map.setView([userLat, userLng], 14);
    };

    const clearFacilityMarkers = () => {
        facilityMarkers.forEach(marker => map.removeLayer(marker));
        facilityMarkers = [];
    };

    const escapeHtml = (value) => {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    };

    const sanitizePhoneForTel = (value) => {
        const raw = String(value ?? '').trim();
        return raw.replace(/[^+\d]/g, '');
    };

    const getTravelMode = () => {
        const mode = (travelModeEl?.value || 'driving').toLowerCase();
        const allowed = ['driving', 'walking', 'transit', 'bicycling'];
        return allowed.includes(mode) ? mode : 'driving';
    };

    const buildGoogleDirectionsUrl = (hospital) => {
        const params = new URLSearchParams();
        params.set('api', '1');
        params.set('destination', `${hospital.latitude},${hospital.longitude}`);
        params.set('travelmode', getTravelMode());
        params.set('dir_action', 'navigate');

        if (userLat !== null && userLng !== null) {
            params.set('origin', `${userLat},${userLng}`);
        }

        return `https://www.google.com/maps/dir/?${params.toString()}`;
    };

    const renderHospitals = (hospitals) => {
        listEl.innerHTML = '';
        clearFacilityMarkers();

        if (!hospitals || hospitals.length === 0) {
            listEl.innerHTML = '<p class="subtitle">Tidak ada fasilitas ditemukan untuk parameter ini.</p>';
            return;
        }

        hospitals.forEach((hospital) => {
            const mapsDirectionsUrl = buildGoogleDirectionsUrl(hospital);

            const marker = L.marker([hospital.latitude, hospital.longitude]).addTo(map);
            marker.bindPopup(`
                <strong>${escapeHtml(hospital.name)}</strong><br>
                ${escapeHtml(hospital.address)}<br>
                <a href="${mapsDirectionsUrl}" target="_blank" rel="noopener noreferrer">Buka rute Google Maps</a>
            `);
            facilityMarkers.push(marker);

            const safeName = escapeHtml(hospital.name);
            const safeAddress = escapeHtml(hospital.address);
            const safeTypes = escapeHtml((hospital.types || []).join(', '));
            const safePhone = escapeHtml(hospital.phone || '-');
            const phoneForTel = sanitizePhoneForTel(hospital.phone || '-');

            const card = document.createElement('div');
            card.className = 'hospital-item';
            card.innerHTML = `
                <h3>${safeName}</h3>
                <p>${safeAddress}</p>
                <div class="hospital-meta">
                    <span>${hospital.distance_km.toFixed(2)} km</span>
                    <span>${hospital.is_open_now ? 'Buka' : 'Tutup'}</span>
                    <span>${safeTypes}</span>
                </div>
                <div class="cta-row" style="margin-top:10px;">
                    <a class="btn btn-primary" target="_blank" rel="noopener noreferrer" href="${mapsDirectionsUrl}">Rute Google Maps</a>
                    ${phoneForTel !== '' ? `<a class="btn btn-secondary" href="tel:${phoneForTel}">Telepon</a>` : ''}
                </div>
            `;
            card.addEventListener('click', () => {
                map.setView([hospital.latitude, hospital.longitude], 15);
                marker.openPopup();
            });
            listEl.appendChild(card);
        });
    };

    const fetchNearby = async (force = false) => {
        if (userLat === null || userLng === null) {
            updateStatus('Lokasi belum tersedia. Izinkan akses lokasi perangkat untuk mencari fasilitas terdekat.', true);
            listEl.innerHTML = '<p class="subtitle">Akses lokasi wajib untuk menampilkan rumah sakit/puskesmas terdekat.</p>';
            return;
        }

        const rawQuery = queryEl.value.trim() || 'puskesmas hospital clinic';
        const normalizedQuery = rawQuery.toLowerCase().replace(/\s+/g, ' ').trim();
        const radiusValue = getRadiusValue();

        const now = Date.now();
        const recentlyFetched = now - lastFetchAt < 8000;
        const latDiff = lastFetchLat === null ? 999 : Math.abs(userLat - lastFetchLat);
        const lngDiff = lastFetchLng === null ? 999 : Math.abs(userLng - lastFetchLng);
        const locationAlmostSame = latDiff < 0.0008 && lngDiff < 0.0008;
        const requestUnchanged = lastFetchRadius === radiusValue && lastFetchQuery === normalizedQuery;

        if (!force && recentlyFetched && locationAlmostSame && requestUnchanged) {
            return;
        }

        const query = encodeURIComponent(rawQuery);
        const radius = encodeURIComponent(String(radiusValue));
        updateStatus('Mencari fasilitas kesehatan terdekat...');

        try {
            const url = `${nearbyUrl}?lat=${userLat}&lng=${userLng}&radius=${radius}&limit=20&q=${query}`;
            const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Gagal memuat data.');
            }

            renderHospitals(data.hospitals || []);
            lastFetchAt = Date.now();
            lastFetchLat = userLat;
            lastFetchLng = userLng;
            lastFetchRadius = radiusValue;
            lastFetchQuery = normalizedQuery;

            if (data.message) {
                updateStatus(data.message, true);
            } else {
                const sourceLabel = data.source === 'overpass'
                    ? 'Overpass API real-time'
                    : (data.source === 'nominatim' ? 'Nominatim fallback' : 'data cadangan');
                updateStatus(`Menampilkan ${data.hospitals.length} fasilitas dari ${sourceLabel} berdasarkan lokasi GPS Anda.`);
            }
        } catch (error) {
            updateStatus(`Gagal memuat data: ${error.message}`, true);
            listEl.innerHTML = '<p class="subtitle">Terjadi error saat memuat data fasilitas.</p>';
        }
    };

    const useCurrentLocation = () => {
        if (!navigator.geolocation) {
            updateStatus('Perangkat tidak mendukung geolokasi browser.', true);
            listEl.innerHTML = '<p class="subtitle">Perangkat ini tidak mendukung akses GPS browser.</p>';
            return;
        }

        updateStatus('Meminta izin akses lokasi GPS...');

        navigator.geolocation.getCurrentPosition(
            (position) => {
                setCurrentLocation(position.coords.latitude, position.coords.longitude);
                fetchNearby();

                if (gpsWatchId !== null) {
                    navigator.geolocation.clearWatch(gpsWatchId);
                    gpsWatchId = null;
                }

                gpsWatchId = navigator.geolocation.watchPosition(
                    (watchPosition) => {
                        const nextLat = watchPosition.coords.latitude;
                        const nextLng = watchPosition.coords.longitude;
                        const moved = Math.abs(nextLat - userLat) > 0.0015 || Math.abs(nextLng - userLng) > 0.0015;
                        if (moved) {
                            setCurrentLocation(nextLat, nextLng, true);
                            if (watchFetchTimer !== null) {
                                window.clearTimeout(watchFetchTimer);
                            }
                            watchFetchTimer = window.setTimeout(() => {
                                fetchNearby();
                            }, 1200);
                        }
                    },
                    () => {
                        // Silent fail for background watch updates.
                    },
                    {
                        enableHighAccuracy: true,
                        timeout: 10000,
                        maximumAge: 0,
                    }
                );
            },
            () => {
                updateStatus('Akses lokasi ditolak. Aktifkan izin lokasi browser untuk melihat fasilitas terdekat.', true);
                listEl.innerHTML = '<p class="subtitle">Akses lokasi diperlukan untuk mencari rumah sakit/puskesmas terdekat.</p>';
            },
            {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 0,
            }
        );
    };

    const autoRequestDeviceLocation = async () => {
        const isSecureContextHost = window.isSecureContext || window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1';
        if (!isSecureContextHost) {
            updateStatus('Akses GPS membutuhkan HTTPS atau localhost.', true);
            listEl.innerHTML = '<p class="subtitle">Buka aplikasi melalui HTTPS atau localhost agar izin lokasi bisa diminta.</p>';
            return;
        }

        if (!navigator.geolocation) {
            updateStatus('Perangkat tidak mendukung GPS browser.', true);
            listEl.innerHTML = '<p class="subtitle">Perangkat ini tidak mendukung geolokasi browser.</p>';
            return;
        }

        try {
            if (navigator.permissions && navigator.permissions.query) {
                const permission = await navigator.permissions.query({ name: 'geolocation' });
                if (permission.state === 'denied') {
                    updateStatus('Izin lokasi ditolak di browser. Aktifkan izin lokasi lalu refresh halaman.', true);
                    listEl.innerHTML = '<p class="subtitle">Izin lokasi saat ini ditolak. Ubah permission browser ke Allow.</p>';
                    return;
                }
            }
        } catch (error) {
            // Continue and request GPS directly even if Permissions API is unavailable.
        }

        useCurrentLocation();
    };

    document.getElementById('useLocationButton')?.addEventListener('click', useCurrentLocation);
    document.getElementById('searchButton')?.addEventListener('click', () => fetchNearby(true));
    radiusEl?.addEventListener('change', () => fetchNearby(true));
    queryEl?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            fetchNearby(true);
        }
    });

    window.addEventListener('beforeunload', () => {
        if (gpsWatchId !== null && navigator.geolocation) {
            navigator.geolocation.clearWatch(gpsWatchId);
            gpsWatchId = null;
        }
        if (watchFetchTimer !== null) {
            window.clearTimeout(watchFetchTimer);
            watchFetchTimer = null;
        }
    });

    autoRequestDeviceLocation();
})();
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', ['title' => 'Rumah Sakit'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\Users\yuwan vira\Downloads\Laravel-ready-to-run-fixed-parser (1)\Laravel\resources\views/hospitals/index.blade.php ENDPATH**/ ?>