/**
 * RideMatch - Passenger Booking Interface JavaScript
 * Real-time Map, Leaflet & OSRM Road Routing, Nominatim Geocoding, Geolocation,
 * 3-second Driver Telemetry with Smooth Animation, Multi-Tier Vehicle Selector & Voice Announcements
 */

document.addEventListener('DOMContentLoaded', () => {
    // -------------------------------------------------------------------------
    // 1. Map Initialization (Mysuru, Karnataka: 12.3051, 76.6551)
    // -------------------------------------------------------------------------
    const MYSURU_CENTER = [12.3051, 76.6551];
    const map = L.map('book-map', {
        center: MYSURU_CENTER,
        zoom: 13,
        zoomControl: true
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        maxZoom: 19
    }).addTo(map);

    // State Variables
    let selectionMode = 'pickup'; // 'pickup' | 'drop'
    let pickupMarker = null;
    let dropMarker = null;
    let accuracyCircle = null;
    let routeLine = null;
    let driverMarkers = {};
    let latestFareResponse = null;
    let currentRouteMetrics = null; // { distanceKm, durationMin, isRoadRoute }
    let selectedVehicleType = 'cab';
    let markerDragDebounceTimer = null;
    let routeCalculationSeq = 0;

    // -------------------------------------------------------------------------
    // Voice Announcements Controls Setup
    // -------------------------------------------------------------------------
    const voiceLangSelect = document.getElementById('voice-lang-select');
    const btnToggleVoice = document.getElementById('btn-toggle-voice');
    const voiceIcon = document.getElementById('voice-icon');

    if (window.VoiceAnnouncer) {
        if (voiceLangSelect) {
            voiceLangSelect.value = window.VoiceAnnouncer.getLanguage();
            voiceLangSelect.addEventListener('change', () => {
                window.VoiceAnnouncer.setLanguage(voiceLangSelect.value);
                showToast(`Voice announcement language set to ${voiceLangSelect.options[voiceLangSelect.selectedIndex].text}`, 'info');
            });
        }

        const updateMuteIcon = () => {
            const muted = window.VoiceAnnouncer.getMuted();
            if (muted) {
                btnToggleVoice.classList.add('muted');
                voiceIcon.className = 'fa-solid fa-volume-xmark';
                btnToggleVoice.title = 'Unmute Voice Announcements';
            } else {
                btnToggleVoice.classList.remove('muted');
                voiceIcon.className = 'fa-solid fa-volume-high';
                btnToggleVoice.title = 'Mute Voice Announcements';
            }
        };
        updateMuteIcon();

        if (btnToggleVoice) {
            btnToggleVoice.addEventListener('click', () => {
                const isNowMuted = window.VoiceAnnouncer.toggleMute();
                updateMuteIcon();
                showToast(isNowMuted ? 'Voice announcements muted' : 'Voice announcements unmuted', 'info');
            });
        }

        window.showVoiceNotice = (msg) => {
            showToast(msg, 'warning');
        };
    }

    // -------------------------------------------------------------------------
    // Custom Leaflet Pin Icons & Vehicle Specific Icons
    // -------------------------------------------------------------------------
    const createPickupIcon = () => L.divIcon({
        className: 'custom-pin-pickup-wrap',
        html: `<div class="custom-pin-pickup"><i class="fa-solid fa-person" style="transform: rotate(45deg); font-size: 14px;"></i></div>`,
        iconSize: [32, 32],
        iconAnchor: [16, 32],
        popupAnchor: [0, -32]
    });

    const createDropIcon = () => L.divIcon({
        className: 'custom-pin-dropoff-wrap',
        html: `<div class="custom-pin-dropoff"><i class="fa-solid fa-flag-checkered" style="transform: rotate(45deg); font-size: 13px;"></i></div>`,
        iconSize: [32, 32],
        iconAnchor: [16, 32],
        popupAnchor: [0, -32]
    });

    const getVehicleIconClass = (type) => {
        switch (type) {
            case 'bike': return 'fa-motorcycle';
            case 'auto': return 'fa-taxi';
            case 'suv':  return 'fa-van-shuttle';
            case 'ambulance': return 'fa-truck-medical';
            default:     return 'fa-car-side';
        }
    };

    const getVehicleColor = (type) => {
        switch (type) {
            case 'bike': return '#d97706';
            case 'auto': return '#059669';
            case 'suv':  return '#7c3aed';
            case 'ambulance': return '#dc2626';
            default:     return '#4f46e5';
        }
    };

    const createVehicleMarkerIcon = (vehicleType, vehicleModel) => {
        const iconClass = getVehicleIconClass(vehicleType);
        const iconColor = getVehicleColor(vehicleType);
        return L.divIcon({
            className: 'custom-vehicle-marker-wrap',
            html: `<div class="car-marker-icon" style="border-color:${iconColor};" title="${vehicleModel} (${vehicleType})"><i class="fa-solid ${iconClass}" style="color: ${iconColor}; font-size: 14px;"></i></div>`,
            iconSize: [32, 32],
            iconAnchor: [16, 16],
            popupAnchor: [0, -16]
        });
    };

    // -------------------------------------------------------------------------
    // Smooth Coordinate Interpolation for Driver Markers
    // -------------------------------------------------------------------------
    function animateMarkerTo(marker, newLat, newLng, durationMs = 1200) {
        const startLatLng = marker.getLatLng();
        const startLat = startLatLng.lat;
        const startLng = startLatLng.lng;
        const deltaLat = newLat - startLat;
        const deltaLng = newLng - startLng;

        if (Math.abs(deltaLat) < 0.00001 && Math.abs(deltaLng) < 0.00001) {
            return;
        }

        const startTime = performance.now();

        function step(now) {
            const elapsed = now - startTime;
            const progress = Math.min(elapsed / durationMs, 1.0);
            // Ease in out quad
            const ease = progress < 0.5 ? 2 * progress * progress : -1 + (4 - 2 * progress) * progress;

            marker.setLatLng([
                startLat + deltaLat * ease,
                startLng + deltaLng * ease
            ]);

            if (progress < 1.0) {
                requestAnimationFrame(step);
            }
        }

        requestAnimationFrame(step);
    }

    // -------------------------------------------------------------------------
    // 2. Real-Time Nearby Drivers Polling (Every 3 Seconds)
    // -------------------------------------------------------------------------
    async function pollNearbyDrivers() {
        const pLat = document.getElementById('pickup_lat').value;
        const pLng = document.getElementById('pickup_lng').value;

        let url = `${BASE_URL}/api/drivers/nearby.php`;
        const params = [];
        if (pLat && pLng) {
            params.push(`lat=${encodeURIComponent(pLat)}`, `lng=${encodeURIComponent(pLng)}`);
        }
        if (params.length > 0) {
            url += '?' + params.join('&');
        }

        try {
            const res = await fetch(url);
            const json = await res.json();

            if (json.success && json.data) {
                const drivers = json.data.drivers || [];
                const activeCountEl = document.getElementById('active-driver-count');
                if (activeCountEl) {
                    activeCountEl.textContent = json.data.count;
                }

                const currentIds = new Set();

                drivers.forEach(driver => {
                    const vType = driver.vehicle_type || 'cab';
                    
                    // Filter markers: if a vehicle type is selected, show only matching type
                    if (selectedVehicleType && vType !== selectedVehicleType) {
                        if (driverMarkers[driver.id]) {
                            map.removeLayer(driverMarkers[driver.id]);
                            delete driverMarkers[driver.id];
                        }
                        return;
                    }

                    currentIds.add(driver.id);
                    const lat = parseFloat(driver.lat);
                    const lng = parseFloat(driver.lng);

                    let popupContent = `
                        <div style="font-family: sans-serif; font-size: 12px; line-height: 1.4;">
                            <strong style="color: #1e293b; font-size: 13px;">${driver.name}</strong>
                            <span class="capacity-pill" style="margin-left: 4px; text-transform: uppercase;">${vType}</span><br>
                            <span style="color: #64748b;">${driver.vehicle_model} &bull; <b style="color: #854d0e;">${driver.plate}</b></span><br>
                            <span style="color: #d97706;">★ ${driver.rating.toFixed(1)}</span>
                    `;
                    if (driver.distance_km !== null) {
                        popupContent += ` &bull; <span style="color: #4f46e5; font-weight: 600;">${driver.distance_km.toFixed(1)} km (~${driver.pickup_eta}m)</span>`;
                    }
                    popupContent += `</div>`;

                    if (driverMarkers[driver.id]) {
                        animateMarkerTo(driverMarkers[driver.id], lat, lng);
                        driverMarkers[driver.id].setPopupContent(popupContent);
                    } else {
                        const marker = L.marker([lat, lng], {
                            icon: createVehicleMarkerIcon(vType, driver.vehicle_model)
                        }).addTo(map).bindPopup(popupContent);
                        driverMarkers[driver.id] = marker;
                    }
                });

                // Remove drivers that went offline or switched type
                Object.keys(driverMarkers).forEach(id => {
                    if (!currentIds.has(parseInt(id))) {
                        map.removeLayer(driverMarkers[id]);
                        delete driverMarkers[id];
                    }
                });
            }
        } catch (err) {
            console.warn('Driver polling issue:', err);
        }
    }

    // Dynamic Demo Speed polling loop (1x / 2x / 4x)
    let demoSpeed = parseInt(localStorage.getItem('ridematch_demo_speed') || '1', 10);
    let driverPollIntervalId = null;

    function resetDriverPolling() {
        if (driverPollIntervalId) clearInterval(driverPollIntervalId);
        const pollMs = Math.max(750, Math.round(3000 / demoSpeed));
        driverPollIntervalId = setInterval(pollNearbyDrivers, pollMs);
    }

    pollNearbyDrivers();
    resetDriverPolling();

    // -------------------------------------------------------------------------
    // 3. Selection Mode Switching (Pickup vs Drop via Map Click)
    // -------------------------------------------------------------------------
    const btnModePickup = document.getElementById('btn-mode-pickup');
    const btnModeDrop = document.getElementById('btn-mode-drop');

    btnModePickup.addEventListener('click', () => {
        selectionMode = 'pickup';
        btnModePickup.classList.add('active');
        btnModeDrop.classList.remove('active');
        showToast('Click anywhere on the map to set Pickup location.', 'info');
    });

    btnModeDrop.addEventListener('click', () => {
        selectionMode = 'drop';
        btnModeDrop.classList.add('active');
        btnModePickup.classList.remove('active');
        showToast('Click anywhere on the map to set Destination.', 'info');
    });

    // Handle Map Clicks
    map.on('click', async (e) => {
        const { lat, lng } = e.latlng;

        if (selectionMode === 'pickup') {
            await setPickupLocation(lat, lng, 'Pinned Map Location');
            if (!document.getElementById('drop_lat').value) {
                selectionMode = 'drop';
                btnModeDrop.classList.add('active');
                btnModePickup.classList.remove('active');
            }
        } else {
            await setDropLocation(lat, lng, 'Pinned Destination');
        }
    });

    // -------------------------------------------------------------------------
    // 4. Reverse Geocoding with Nominatim OSM
    // -------------------------------------------------------------------------
    async function reverseGeocode(lat, lng) {
        try {
            const url = `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&zoom=18&addressdetails=1`;
            const res = await fetch(url, { headers: { 'Accept-Language': 'en' } });
            const data = await res.json();
            if (data && data.display_name) {
                const parts = data.display_name.split(',');
                return parts.slice(0, 3).join(', ').trim();
            }
        } catch (e) {
            console.warn('Reverse geocoding failed', e);
        }
        return `Lat: ${lat.toFixed(4)}, Lng: ${lng.toFixed(4)}`;
    }

    // Haversine helper in JS
    function haversineDistance(lat1, lon1, lat2, lon2) {
        const R = 6371.0;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat/2) * Math.sin(dLat/2) +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                  Math.sin(dLon/2) * Math.sin(dLon/2);
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
    }

    // Geofence check
    function checkMysuruGeofence(lat, lng) {
        const distFromMysuru = haversineDistance(lat, lng, MYSURU_CENTER[0], MYSURU_CENTER[1]);
        const geofenceBanner = document.getElementById('geofence-banner');
        if (geofenceBanner) {
            geofenceBanner.style.display = (distFromMysuru > 30.0) ? 'flex' : 'none';
        }
    }

    // -------------------------------------------------------------------------
    // Map Viewport Management (Requirement 1: fitBounds with 60px padding, zoom 15 if single point)
    // -------------------------------------------------------------------------
    function adjustMapViewport() {
        if (pickupMarker && dropMarker) {
            const bounds = L.latLngBounds([pickupMarker.getLatLng(), dropMarker.getLatLng()]);
            map.fitBounds(bounds, {
                padding: [60, 60],
                maxZoom: 16,
                animate: true
            });
        } else if (pickupMarker) {
            map.setView(pickupMarker.getLatLng(), 15, { animate: true });
        } else if (dropMarker) {
            map.setView(dropMarker.getLatLng(), 15, { animate: true });
        } else {
            map.setView(MYSURU_CENTER, 13, { animate: true });
        }
    }

    // -------------------------------------------------------------------------
    // Draggable Marker Handlers (Requirement 5: 500ms debounce re-triggers route & fare)
    // -------------------------------------------------------------------------
    function onPickupMarkerDragEnd(e) {
        clearTimeout(markerDragDebounceTimer);
        markerDragDebounceTimer = setTimeout(async () => {
            const pos = e.target.getLatLng();
            document.getElementById('pickup_lat').value = pos.lat;
            document.getElementById('pickup_lng').value = pos.lng;
            document.getElementById('clear-pickup').style.display = 'block';

            checkMysuruGeofence(pos.lat, pos.lng);

            // Reverse geocode to update address text
            const resolvedText = await reverseGeocode(pos.lat, pos.lng);
            document.getElementById('pickup_text').value = resolvedText || `Lat: ${pos.lat.toFixed(4)}, Lng: ${pos.lng.toFixed(4)}`;

            adjustMapViewport();
            updateRouteAndFare();
            pollNearbyDrivers();
        }, 500);
    }

    function onDropMarkerDragEnd(e) {
        clearTimeout(markerDragDebounceTimer);
        markerDragDebounceTimer = setTimeout(async () => {
            const pos = e.target.getLatLng();
            document.getElementById('drop_lat').value = pos.lat;
            document.getElementById('drop_lng').value = pos.lng;
            document.getElementById('clear-drop').style.display = 'block';

            // Reverse geocode to update address text
            const resolvedText = await reverseGeocode(pos.lat, pos.lng);
            document.getElementById('drop_text').value = resolvedText || `Lat: ${pos.lat.toFixed(4)}, Lng: ${pos.lng.toFixed(4)}`;

            adjustMapViewport();
            updateRouteAndFare();
        }, 500);
    }

    // Set Pickup Location
    async function setPickupLocation(lat, lng, defaultText = '', accuracy = null) {
        document.getElementById('pickup_lat').value = lat;
        document.getElementById('pickup_lng').value = lng;
        document.getElementById('clear-pickup').style.display = 'block';

        if (pickupMarker) {
            pickupMarker.setLatLng([lat, lng]);
        } else {
            pickupMarker = L.marker([lat, lng], {
                icon: createPickupIcon(),
                draggable: true
            }).addTo(map);
            pickupMarker.on('dragend', onPickupMarkerDragEnd);
        }

        // Render accuracy circle if provided
        if (accuracyCircle) {
            map.removeLayer(accuracyCircle);
            accuracyCircle = null;
        }

        const accuracyWarningBox = document.getElementById('accuracy-warning');
        if (accuracy && accuracy > 0) {
            accuracyCircle = L.circle([lat, lng], {
                radius: accuracy,
                color: '#4f46e5',
                fillColor: '#818cf8',
                fillOpacity: 0.15,
                weight: 1.5
            }).addTo(map);

            if (accuracy > 100) {
                document.getElementById('accuracy-meters').textContent = Math.round(accuracy);
                accuracyWarningBox.style.display = 'flex';
            } else {
                accuracyWarningBox.style.display = 'none';
            }
        } else {
            accuracyWarningBox.style.display = 'none';
        }

        checkMysuruGeofence(lat, lng);

        adjustMapViewport();

        // Update text input
        const resolvedText = await reverseGeocode(lat, lng);
        document.getElementById('pickup_text').value = resolvedText || defaultText;

        updateRouteAndFare();
        pollNearbyDrivers();
    }

    // Set Destination Location
    async function setDropLocation(lat, lng, defaultText = '') {
        document.getElementById('drop_lat').value = lat;
        document.getElementById('drop_lng').value = lng;
        document.getElementById('clear-drop').style.display = 'block';

        if (dropMarker) {
            dropMarker.setLatLng([lat, lng]);
        } else {
            dropMarker = L.marker([lat, lng], {
                icon: createDropIcon(),
                draggable: true
            }).addTo(map);
            dropMarker.on('dragend', onDropMarkerDragEnd);
        }

        adjustMapViewport();

        const resolvedText = await reverseGeocode(lat, lng);
        document.getElementById('drop_text').value = resolvedText || defaultText;

        updateRouteAndFare();
    }

    // Expose assistants helpers to window
    window.setPickupFromAssistant = (lat, lng, text) => {
        setPickupLocation(lat, lng, text);
        adjustMapViewport();
        updateRouteAndFare();
    };
    window.setDropFromAssistant = (lat, lng, text) => {
        setDropLocation(lat, lng, text);
        adjustMapViewport();
        updateRouteAndFare();
    };
    window.applyPickupFromExternal = (lat, lng, text, triggerRoute = true) => {
        setPickupLocation(lat, lng, text);
        if (triggerRoute) {
            adjustMapViewport();
            updateRouteAndFare();
        }
    };
    window.applyDestinationFromExternal = (lat, lng, text, triggerRoute = true) => {
        setDropLocation(lat, lng, text);
        if (triggerRoute) {
            adjustMapViewport();
            updateRouteAndFare();
        }
    };
    window.onVehicleSelected = (vType) => {
        selectedVehicleType = vType;
        const card = document.querySelector(`.vehicle-option-card[data-type="${vType}"]`);
        if (card && !card.classList.contains('disabled')) {
            card.click();
        } else {
            pollNearbyDrivers();
        }
    };
    window.selectVehicleFromAssistant = (vType) => {
        selectedVehicleType = vType;
        const card = document.querySelector(`.vehicle-option-card[data-type="${vType}"]`);
        if (card && !card.classList.contains('disabled')) {
            card.click();
        }
    };

    // "Use demo city" handler
    document.getElementById('btn-use-demo-city').addEventListener('click', () => {
        setPickupLocation(MYSURU_CENTER[0], MYSURU_CENTER[1], 'Mysore Palace (City Centre)');
        map.setView(MYSURU_CENTER, 14);
        document.getElementById('geofence-banner').style.display = 'none';
        showToast('Reset location to Mysuru City Centre.', 'success');
    });

    // -------------------------------------------------------------------------
    // 5. Road Routing Engine via OSRM Public API (with 5s Timeout & Haversine Fallback)
    // -------------------------------------------------------------------------
    async function fetchRoadRoute(pLat, pLng, dLat, dLng) {
        // OSRM coordinates order: {lng},{lat};{lng},{lat}
        const osrmUrl = `https://router.project-osrm.org/route/v1/driving/${pLng},${pLat};${dLng},${dLat}?overview=full&geometries=geojson`;

        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 5000);

        try {
            const res = await fetch(osrmUrl, { signal: controller.signal });
            clearTimeout(timeoutId);

            if (!res.ok) {
                throw new Error(`OSRM HTTP status ${res.status}`);
            }

            const data = await res.json();
            if (data.code === 'Ok' && data.routes && data.routes.length > 0) {
                const route = data.routes[0];
                // GeoJSON coordinates are [lng, lat] -> convert to [lat, lng] for Leaflet
                const coordinates = route.geometry.coordinates.map(pt => [pt[1], pt[0]]);
                const distanceKm = parseFloat((route.distance / 1000).toFixed(2));
                const durationMin = Math.max(1, Math.round(route.duration / 60));

                return {
                    isRoadRoute: true,
                    coordinates: coordinates,
                    distanceKm: distanceKm,
                    durationMin: durationMin
                };
            } else {
                throw new Error('No routes returned by OSRM');
            }
        } catch (err) {
            clearTimeout(timeoutId);
            console.warn('OSRM routing failed or timed out (5s), falling back to straight-line Haversine route:', err.message);

            // Haversine fallback * 1.3 urban circuity factor
            const directDist = haversineDistance(pLat, pLng, dLat, dLng);
            const distanceKm = parseFloat((directDist * 1.3).toFixed(2));
            // Average speed 25 km/h
            const durationMin = Math.max(1, Math.round((distanceKm / 25.0) * 60.0 + 1.0));

            return {
                isRoadRoute: false,
                coordinates: [[pLat, pLng], [dLat, dLng]],
                distanceKm: distanceKm,
                durationMin: durationMin
            };
        }
    }

    // Clear route line and estimate summaries
    function clearRouteAndEstimates() {
        if (routeLine) {
            map.removeLayer(routeLine);
            routeLine = null;
        }
        const routeCard = document.getElementById('map-route-card');
        if (routeCard) routeCard.style.display = 'none';
        document.getElementById('vehicle-selector-wrap').style.display = 'none';
        document.getElementById('fare-box').style.display = 'none';

        const btnRequestRide = document.getElementById('btn-request-ride');
        btnRequestRide.disabled = true;
        btnRequestRide.innerHTML = '<i class="fa-solid fa-bolt"></i> Request Ride';

        currentRouteMetrics = null;
        latestFareResponse = null;
    }

    // -------------------------------------------------------------------------
    // 6. Unified Update Route & Fare Function
    // -------------------------------------------------------------------------
    async function updateRouteAndFare() {
        const pLat = parseFloat(document.getElementById('pickup_lat').value);
        const pLng = parseFloat(document.getElementById('pickup_lng').value);
        const dLat = parseFloat(document.getElementById('drop_lat').value);
        const dLng = parseFloat(document.getElementById('drop_lng').value);

        if (isNaN(pLat) || isNaN(pLng) || isNaN(dLat) || isNaN(dLng)) {
            clearRouteAndEstimates();
            return;
        }

        const seq = ++routeCalculationSeq;
        const btnRequestRide = document.getElementById('btn-request-ride');

        // Requirement 7: Show loading spinner on Request Ride button without jumping layout
        btnRequestRide.disabled = true;
        btnRequestRide.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Calculating route & fares...';

        // 1. Fetch Road Route (OSRM with 5s timeout & Haversine fallback)
        const routeResult = await fetchRoadRoute(pLat, pLng, dLat, dLng);

        // Discard if user triggered a newer calculation in the meantime
        if (seq !== routeCalculationSeq) {
            return;
        }

        // 2. Draw Leaflet Polyline
        if (routeLine) {
            map.removeLayer(routeLine);
            routeLine = null;
        }

        if (routeResult.isRoadRoute) {
            // Requirement 2: Solid, rounded Leaflet polyline
            routeLine = L.polyline(routeResult.coordinates, {
                color: '#4f46e5',
                weight: 5,
                opacity: 0.9,
                lineJoin: 'round',
                lineCap: 'round'
            }).addTo(map);
        } else {
            // Straight dashed line fallback
            routeLine = L.polyline(routeResult.coordinates, {
                color: '#6366f1',
                weight: 4,
                opacity: 0.8,
                dashArray: '6, 8',
                lineJoin: 'round',
                lineCap: 'round'
            }).addTo(map);
        }

        // Requirement 1: Call map.fitBounds() on both with padding (about 60px) and smooth animation
        adjustMapViewport();

        // Requirement 3: Update Floating Route Card on Map ("5.2 km, 14 min")
        const routeCard = document.getElementById('map-route-card');
        const routeCardDist = document.getElementById('route-card-distance');
        const routeCardEta = document.getElementById('route-card-eta');
        const routeCardBadge = document.getElementById('route-card-badge');

        if (routeCard && routeCardDist && routeCardEta && routeCardBadge) {
            routeCardDist.textContent = `${routeResult.distanceKm} km`;
            routeCardEta.textContent = `${routeResult.durationMin} min`;

            if (routeResult.isRoadRoute) {
                routeCardBadge.className = 'route-type-badge badge-osrm';
                routeCardBadge.innerHTML = '<i class="fa-solid fa-road"></i> Fastest Road Route';
            } else {
                routeCardBadge.className = 'route-type-badge badge-approx';
                routeCardBadge.innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i> Approximate Route';
            }
            routeCard.style.display = 'block';
        }

        currentRouteMetrics = routeResult;

        // 3. Call Fare API for all 4 vehicle types using OSRM distance and ETA
        const isPooled = document.getElementById('is_pooled')?.checked || false;
        const isWomenOnly = document.getElementById('women_only')?.checked ? 1 : 0;

        try {
            const res = await fetch(`${BASE_URL}/api/fare/estimate.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    pickup_lat: pLat,
                    pickup_lng: pLng,
                    drop_lat: dLat,
                    drop_lng: dLng,
                    distance_km: routeResult.distanceKm,
                    trip_eta_min: routeResult.durationMin,
                    is_pooled: isPooled,
                    women_only: isWomenOnly
                })
            });

            if (seq !== routeCalculationSeq) {
                return;
            }

            const data = await res.json();
            if (data.success && data.data) {
                latestFareResponse = data.data;
                renderVehicleSelector(latestFareResponse);
                if (window.RideActions) {
                    window.RideActions.setFareEstimate(latestFareResponse);
                }

                // Enable Request Ride button
                btnRequestRide.disabled = false;
                btnRequestRide.innerHTML = '<i class="fa-solid fa-bolt"></i> Request Ride';
            } else {
                showToast(data.error || 'Failed to estimate fare.', 'warning');
                btnRequestRide.disabled = true;
                btnRequestRide.innerHTML = '<i class="fa-solid fa-bolt"></i> Request Ride';
            }
        } catch (e) {
            if (seq === routeCalculationSeq) {
                console.error('Fare estimate error', e);
                btnRequestRide.disabled = true;
                btnRequestRide.innerHTML = '<i class="fa-solid fa-bolt"></i> Request Ride';
            }
        }
    }

    // -------------------------------------------------------------------------
    // 7. Render Vehicle Selector Cards (Feature A: Uber / Ola Style)
    // -------------------------------------------------------------------------
    function renderVehicleSelector(fareData) {
        const wrap = document.getElementById('vehicle-selector-wrap');
        const list = document.getElementById('vehicle-options-list');
        wrap.style.display = 'block';
        list.innerHTML = '';

        const surgeTag = document.getElementById('zone-surge-tag');
        if (fareData.surge_multiplier > 1.0) {
            surgeTag.innerHTML = `<i class="fa-solid fa-bolt"></i> ${fareData.surge_multiplier.toFixed(2)}x Surge (${fareData.zone_name})`;
            surgeTag.style.background = '#fef3c7';
            surgeTag.style.color = '#92400e';
        } else {
            surgeTag.innerHTML = `<i class="fa-solid fa-circle-check"></i> 1.0x Normal Fare (${fareData.zone_name})`;
            surgeTag.style.background = '#ecfdf5';
            surgeTag.style.color = '#065f46';
        }

        const isPooled = document.getElementById('is_pooled').checked;
        const types = fareData.types || {};
        const typeKeys = ['bike', 'auto', 'cab', 'suv'];

        // Determine which vehicle type should be selected initially
        let currentType = document.getElementById('selected_vehicle_type').value || 'cab';
        if (!types[currentType] || !types[currentType].is_available) {
            // Find first available type
            const firstAvail = typeKeys.find(k => types[k] && types[k].is_available);
            if (firstAvail) {
                currentType = firstAvail;
                document.getElementById('selected_vehicle_type').value = currentType;
            }
        }
        selectedVehicleType = currentType;

        typeKeys.forEach(key => {
            const opt = types[key];
            if (!opt) return;

            const isSelected = (key === selectedVehicleType && opt.is_available);
            const card = document.createElement('div');
            card.className = `vehicle-option-card ${isSelected ? 'selected' : ''} ${!opt.is_available ? 'disabled' : ''}`;
            card.dataset.type = key;

            const fareDisplayHtml = isPooled
                ? `<s style="font-size: 0.8rem; color: #94a3b8; margin-right: 4px;">₹${opt.standard_fare.toFixed(2)}</s> ₹${opt.pooled_fare.toFixed(2)}`
                : `₹${opt.standard_fare.toFixed(2)}`;

            const etaText = opt.is_available
                ? `<i class="fa-solid fa-clock"></i> ~${opt.nearest_driver_eta} min away`
                : `<span style="color: #ef4444;">No drivers nearby</span>`;

            const availBadge = opt.is_available
                ? `<span class="vehicle-avail-tag tag-available">${opt.available_drivers_count} nearby</span>`
                : `<span class="vehicle-avail-tag tag-unavailable">${opt.unavailable_reason}</span>`;

            card.innerHTML = `
                <div class="vehicle-card-left">
                    <div class="vehicle-icon-box">
                        <i class="fa-solid ${opt.icon}"></i>
                    </div>
                    <div class="vehicle-card-meta">
                        <div class="vehicle-type-name">
                            <span>${opt.label}</span>
                            <span class="capacity-pill"><i class="fa-solid fa-user"></i> ${opt.capacity}</span>
                        </div>
                        <div class="vehicle-card-eta">${etaText}</div>
                    </div>
                </div>
                <div class="vehicle-card-right">
                    <div class="vehicle-fare-amt">${fareDisplayHtml}</div>
                    ${availBadge}
                </div>
            `;

            if (opt.is_available) {
                card.addEventListener('click', () => {
                    document.querySelectorAll('.vehicle-option-card').forEach(c => c.classList.remove('selected'));
                    card.classList.add('selected');
                    selectedVehicleType = key;
                    document.getElementById('selected_vehicle_type').value = key;
                    renderFareSummary(opt, fareData);
                    pollNearbyDrivers(); // Filter map markers for selected vehicle type
                });
            }

            list.appendChild(card);
        });

        // Render summary for current selected type
        if (types[selectedVehicleType]) {
            renderFareSummary(types[selectedVehicleType], fareData);
        }
    }

    function renderFareSummary(selectedOpt, fareData) {
        document.getElementById('fare-box').style.display = 'block';
        document.getElementById('fare-distance').textContent = `${fareData.distance_km} km`;
        document.getElementById('fare-trip-eta').textContent = `~${fareData.trip_eta_min} mins`;
        document.getElementById('fare-pickup-eta').textContent = selectedOpt.nearest_driver_eta ? `~${selectedOpt.nearest_driver_eta} mins` : '--';

        const isPooled = document.getElementById('is_pooled').checked;
        const discountRow = document.getElementById('pool-discount-row');
        const finalAmount = document.getElementById('fare-final-amount');

        if (isPooled) {
            const discountAmt = selectedOpt.standard_fare - selectedOpt.pooled_fare;
            discountRow.style.display = 'flex';
            document.getElementById('fare-pool-discount').textContent = `-₹${discountAmt.toFixed(2)}`;
            finalAmount.innerHTML = `<s style="font-size: 0.9rem; color: #94a3b8; margin-right: 0.4rem;">₹${selectedOpt.standard_fare.toFixed(2)}</s> ₹${selectedOpt.pooled_fare.toFixed(2)}`;
        } else {
            discountRow.style.display = 'none';
            finalAmount.textContent = `₹${selectedOpt.standard_fare.toFixed(2)}`;
        }

        // AI Dynamic Surge Pricing Transparency Card
        const surgeCard = document.getElementById('ai-surge-transparency-card');
        if (surgeCard) {
            const mult = fareData.surge_multiplier || 1.0;
            if (mult > 1.0) {
                surgeCard.style.display = 'block';
                document.getElementById('ai-surge-badge-pill').textContent = `${mult.toFixed(2)}x Surge`;
                document.getElementById('ai-surge-reason-text').textContent = fareData.surge_reason || `High demand predicted in ${fareData.zone_name} for the next 30 minutes.`;
                const subtotal = selectedOpt.subtotal || (selectedOpt.base_fare + selectedOpt.distance_fare + selectedOpt.time_fare);
                document.getElementById('ai-fare-subtotal').textContent = `₹${subtotal.toFixed(2)}`;
                const currentFare = isPooled ? selectedOpt.pooled_fare : selectedOpt.standard_fare;
                const extra = Math.max(0, currentFare - subtotal);
                document.getElementById('ai-fare-extra').textContent = `+₹${extra.toFixed(2)}`;
            } else {
                surgeCard.style.display = 'none';
            }
        }
    }

    // Toggle pool event listener
    const poolCheckbox = document.getElementById('is_pooled');
    const poolContainer = document.getElementById('pool-toggle-container');
    poolCheckbox.addEventListener('change', () => {
        if (poolCheckbox.checked) {
            poolContainer.classList.add('active');
        } else {
            poolContainer.classList.remove('active');
        }
        if (latestFareResponse) {
            renderVehicleSelector(latestFareResponse);
        }
    });

    // Toggle Women-Only event listener
    const womenOnlyCheckbox = document.getElementById('women_only');
    const womenOnlyContainer = document.getElementById('women-only-toggle-container');
    if (womenOnlyCheckbox) {
        womenOnlyCheckbox.addEventListener('change', () => {
            if (womenOnlyCheckbox.checked) {
                if (womenOnlyContainer) womenOnlyContainer.classList.add('active');
            } else {
                if (womenOnlyContainer) womenOnlyContainer.classList.remove('active');
            }
            // Immediately re-estimate fares & update vehicle options with verified women driver availability
            if (pickupMarker && destMarker) {
                calculateRouteAndFare();
            }
        });
    }

    // -------------------------------------------------------------------------
    // 8. Address Autocomplete via Nominatim Geocoding API
    // -------------------------------------------------------------------------
    function setupAddressAutocomplete(inputId, dropdownId, onSelect) {
        const input = document.getElementById(inputId);
        const dropdown = document.getElementById(dropdownId);
        let debounceTimer;

        input.addEventListener('input', () => {
            const query = input.value.trim();
            clearTimeout(debounceTimer);

            if (query.length < 3) {
                dropdown.style.display = 'none';
                return;
            }

            debounceTimer = setTimeout(async () => {
                try {
                    const searchQuery = `${query}, Mysuru, Karnataka`;
                    const url = `https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(searchQuery)}&viewbox=76.55,12.23,76.72,12.40&bounded=0&limit=5`;

                    const res = await fetch(url, { headers: { 'Accept-Language': 'en' } });
                    const results = await res.json();

                    dropdown.innerHTML = '';
                    if (results && results.length > 0) {
                        results.forEach(item => {
                            const div = document.createElement('div');
                            div.className = 'suggestion-item';
                            div.innerHTML = `<i class="fa-solid fa-location-dot" style="color: var(--slate-400);"></i> <span>${item.display_name}</span>`;
                            div.addEventListener('click', () => {
                                input.value = item.display_name.split(',').slice(0, 3).join(', ').trim();
                                dropdown.style.display = 'none';
                                onSelect(parseFloat(item.lat), parseFloat(item.lon), input.value);
                            });
                            dropdown.appendChild(div);
                        });
                        dropdown.style.display = 'block';
                    } else {
                        dropdown.style.display = 'none';
                    }
                } catch (e) {
                    console.warn('Autocomplete fetch failed', e);
                }
            }, 350);
        });

        document.addEventListener('click', (e) => {
            if (!input.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.style.display = 'none';
            }
        });
    }

    setupAddressAutocomplete('pickup_text', 'pickup-suggestions', (lat, lng, name) => {
        setPickupLocation(lat, lng, name);
    });

    setupAddressAutocomplete('drop_text', 'drop-suggestions', (lat, lng, name) => {
        setDropLocation(lat, lng, name);
    });

    // -------------------------------------------------------------------------
    // 9. Swap Button and Clear (x) Buttons (Requirement 6)
    // -------------------------------------------------------------------------
    const btnSwapLocations = document.getElementById('btn-swap-locations');
    if (btnSwapLocations) {
        btnSwapLocations.addEventListener('click', () => {
            const pLatVal = document.getElementById('pickup_lat').value;
            const pLngVal = document.getElementById('pickup_lng').value;
            const pTextVal = document.getElementById('pickup_text').value;

            const dLatVal = document.getElementById('drop_lat').value;
            const dLngVal = document.getElementById('drop_lng').value;
            const dTextVal = document.getElementById('drop_text').value;

            if (!pLatVal && !dLatVal) {
                showToast('Set at least one location before swapping.', 'warning');
                return;
            }

            // Swap form input values
            document.getElementById('pickup_lat').value = dLatVal;
            document.getElementById('pickup_lng').value = dLngVal;
            document.getElementById('pickup_text').value = dTextVal;

            document.getElementById('drop_lat').value = pLatVal;
            document.getElementById('drop_lng').value = pLngVal;
            document.getElementById('drop_text').value = pTextVal;

            document.getElementById('clear-pickup').style.display = dLatVal ? 'block' : 'none';
            document.getElementById('clear-drop').style.display = pLatVal ? 'block' : 'none';

            // Swap Pickup Marker
            if (dLatVal && dLngVal) {
                const newPLat = parseFloat(dLatVal);
                const newPLng = parseFloat(dLngVal);
                if (pickupMarker) {
                    pickupMarker.setLatLng([newPLat, newPLng]);
                } else {
                    pickupMarker = L.marker([newPLat, newPLng], {
                        icon: createPickupIcon(),
                        draggable: true
                    }).addTo(map);
                    pickupMarker.on('dragend', onPickupMarkerDragEnd);
                }
                checkMysuruGeofence(newPLat, newPLng);
            } else if (pickupMarker) {
                map.removeLayer(pickupMarker);
                pickupMarker = null;
                document.getElementById('geofence-banner').style.display = 'none';
                if (accuracyCircle) {
                    map.removeLayer(accuracyCircle);
                    accuracyCircle = null;
                }
            }

            // Swap Drop Marker
            if (pLatVal && pLngVal) {
                const newDLat = parseFloat(pLatVal);
                const newDLng = parseFloat(pLngVal);
                if (dropMarker) {
                    dropMarker.setLatLng([newDLat, newDLng]);
                } else {
                    dropMarker = L.marker([newDLat, newDLng], {
                        icon: createDropIcon(),
                        draggable: true
                    }).addTo(map);
                    dropMarker.on('dragend', onDropMarkerDragEnd);
                }
            } else if (dropMarker) {
                map.removeLayer(dropMarker);
                dropMarker = null;
            }

            adjustMapViewport();
            updateRouteAndFare();
            pollNearbyDrivers();
            showToast('Swapped pickup and destination.', 'info');
        });
    }

    // Clear Pickup Button
    document.getElementById('clear-pickup').addEventListener('click', () => {
        document.getElementById('pickup_text').value = '';
        document.getElementById('pickup_lat').value = '';
        document.getElementById('pickup_lng').value = '';
        document.getElementById('clear-pickup').style.display = 'none';

        if (pickupMarker) {
            map.removeLayer(pickupMarker);
            pickupMarker = null;
        }
        if (accuracyCircle) {
            map.removeLayer(accuracyCircle);
            accuracyCircle = null;
        }
        document.getElementById('accuracy-warning').style.display = 'none';
        document.getElementById('geofence-banner').style.display = 'none';

        clearRouteAndEstimates();
        adjustMapViewport();
        pollNearbyDrivers();
    });

    // Clear Destination Button
    document.getElementById('clear-drop').addEventListener('click', () => {
        document.getElementById('drop_text').value = '';
        document.getElementById('drop_lat').value = '';
        document.getElementById('drop_lng').value = '';
        document.getElementById('clear-drop').style.display = 'none';

        if (dropMarker) {
            map.removeLayer(dropMarker);
            dropMarker = null;
        }

        clearRouteAndEstimates();
        adjustMapViewport();
    });

    // -------------------------------------------------------------------------
    // 10. Geolocation / "Use My Location" Button with GPS Accuracy Circle & Auto-detect
    // -------------------------------------------------------------------------
    const locateUser = () => {
        if (!navigator.geolocation || USE_REAL_GPS === false) {
            // Simulated GPS or Geolocation unavailable: Default to Mysuru center
            setPickupLocation(MYSURU_CENTER[0], MYSURU_CENTER[1], 'Mysore Palace (City Centre)', 15);
            return;
        }

        showToast('Acquiring real-time GPS location...', 'info');

        navigator.geolocation.getCurrentPosition(
            async (pos) => {
                const { latitude, longitude, accuracy } = pos.coords;
                await setPickupLocation(latitude, longitude, 'Detected GPS Location', accuracy);
                showToast(`Location acquired (Accuracy: ±${Math.round(accuracy)}m).`, 'success');
            },
            (err) => {
                // Friendly fallback message
                showToast('Location access denied or unavailable. Please pick a location on the map or type an address.', 'warning');
                setPickupLocation(MYSURU_CENTER[0], MYSURU_CENTER[1], 'Mysore Palace (City Centre)', 25);
            },
            {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 5000
            }
        );
    };

    document.getElementById('btn-locate-me').addEventListener('click', locateUser);

    // URL search params for Rebook / Book Again functionality
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('pickup_lat') && urlParams.get('pickup_lng')) {
        setPickupLocation(parseFloat(urlParams.get('pickup_lat')), parseFloat(urlParams.get('pickup_lng')), urlParams.get('pickup_text') || 'Pickup Location', null);
    } else if (!document.getElementById('pickup_lat').value) {
        setPickupLocation(MYSURU_CENTER[0], MYSURU_CENTER[1], 'Mysore Palace, Sayyaji Rao Rd', null);
    }

    if (urlParams.get('drop_lat') && urlParams.get('drop_lng')) {
        setDropLocation(parseFloat(urlParams.get('drop_lat')), parseFloat(urlParams.get('drop_lng')), urlParams.get('drop_text') || 'Destination Location');
    }

    if (urlParams.get('vehicle_type')) {
        onVehicleSelected(urlParams.get('vehicle_type'));
    }

    // Force map to recalculate container dimensions in case of flex/grid layout
    setTimeout(() => {
        if (map) map.invalidateSize();
    }, 250);

    // -------------------------------------------------------------------------
    // 11. Quick Locations Helper (Requirement 4: Same update pipeline)
    // -------------------------------------------------------------------------
    const quickCoords = {
        palace: { lat: 12.3051, lng: 76.6551, name: 'Mysore Palace, Sayyaji Rao Rd' },
        station: { lat: 12.3160, lng: 76.6450, name: 'Mysuru Junction Railway Station' },
        infosys: { lat: 12.3550, lng: 76.5940, name: 'Infosys Campus, Hebbal Industrial Area' },
        chamundi: { lat: 12.2750, lng: 76.6710, name: 'Chamundi Hill Temple Arch' }
    };

    window.setQuickLocation = async (key) => {
        const loc = quickCoords[key];
        if (!loc) return;

        if (selectionMode === 'pickup' || !document.getElementById('pickup_lat').value) {
            await setPickupLocation(loc.lat, loc.lng, loc.name);
            showToast(`Pickup set to ${loc.name}`, 'info');
            if (!document.getElementById('drop_lat').value) {
                selectionMode = 'drop';
                btnModeDrop.classList.add('active');
                btnModePickup.classList.remove('active');
            }
        } else {
            await setDropLocation(loc.lat, loc.lng, loc.name);
            showToast(`Destination set to ${loc.name}`, 'info');
        }
    };

    // -------------------------------------------------------------------------
    // 12. Booking Submission & Driver Allocation Trigger
    // -------------------------------------------------------------------------
    const bookingForm = document.getElementById('booking-form');
    const btnRequestRide = document.getElementById('btn-request-ride');

    bookingForm.addEventListener('submit', async (e) => {
        e.preventDefault();

        const pLat = parseFloat(document.getElementById('pickup_lat').value);
        const pLng = parseFloat(document.getElementById('pickup_lng').value);
        const pText = document.getElementById('pickup_text').value.trim();

        const dLat = parseFloat(document.getElementById('drop_lat').value);
        const dLng = parseFloat(document.getElementById('drop_lng').value);
        const dText = document.getElementById('drop_text').value.trim();

        const vType = document.getElementById('selected_vehicle_type').value || 'cab';
        const isPooled = document.getElementById('is_pooled').checked ? 1 : 0;
        const womenOnlyEl = document.getElementById('women_only');
        const isWomenOnly = (womenOnlyEl && womenOnlyEl.checked) ? 1 : 0;
        const safetyModeEl = document.getElementById('safety_mode');
        const isSafetyMode = (safetyModeEl && safetyModeEl.checked) ? 1 : 0;
        const csrfToken = document.getElementById('csrf_token').value;

        if (!pLat || !pLng || !pText) {
            showToast('Please specify a valid pickup point.', 'warning');
            return;
        }
        if (!dLat || !dLng || !dText) {
            showToast('Please specify a destination.', 'warning');
            return;
        }

        btnRequestRide.disabled = true;
        btnRequestRide.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Matching ${vType.toUpperCase()} driver...`;

        try {
            const res = await fetch(`${BASE_URL}/api/rides/request.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify({
                    pickup_lat: pLat,
                    pickup_lng: pLng,
                    pickup_text: pText,
                    drop_lat: dLat,
                    drop_lng: dLng,
                    drop_text: dText,
                    distance_km: currentRouteMetrics ? currentRouteMetrics.distanceKm : null,
                    trip_eta_min: currentRouteMetrics ? currentRouteMetrics.durationMin : null,
                    vehicle_type: vType,
                    is_pooled: isPooled,
                    women_only: isWomenOnly,
                    safety_mode: isSafetyMode,
                    csrf_token: csrfToken
                })
            });

            const data = await res.json();

            if (data.success && data.data) {
                // Announce ride request
                if (window.VoiceAnnouncer) {
                    window.VoiceAnnouncer.speakEvent('ride_requested', { vehicle_type: vType });
                }

                showToast('Driver matched! Redirecting to live tracking...', 'success');
                setTimeout(() => {
                    window.location.href = data.data.redirect || `${BASE_URL}/passenger/ride.php?id=${data.data.ride_id}`;
                }, 600);
            } else {
                showToast(data.error || 'Failed to request ride.', 'danger');
                btnRequestRide.disabled = false;
                btnRequestRide.innerHTML = '<i class="fa-solid fa-bolt"></i> Request Ride';
            }
        } catch (err) {
            showToast('Network error while requesting ride: ' + err.message, 'danger');
            btnRequestRide.disabled = false;
            btnRequestRide.innerHTML = '<i class="fa-solid fa-bolt"></i> Request Ride';
        }
    });

    // -------------------------------------------------------------------------
    // 13. Toast Notification Utility
    // -------------------------------------------------------------------------
    function showToast(message, type = 'info') {
        const container = document.getElementById('toast-container');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        
        let icon = '<i class="fa-solid fa-circle-info" style="color: var(--primary);"></i>';
        if (type === 'success') icon = '<i class="fa-solid fa-circle-check" style="color: var(--success);"></i>';
        if (type === 'danger')  icon = '<i class="fa-solid fa-circle-exclamation" style="color: var(--danger);"></i>';
        if (type === 'warning') icon = '<i class="fa-solid fa-triangle-exclamation" style="color: var(--warning);"></i>';

        toast.innerHTML = `
            <div style="display: flex; gap: 0.6rem; align-items: center;">
                ${icon}
                <span>${message}</span>
            </div>
            <button style="background: none; border: none; color: var(--slate-400); cursor: pointer; margin-left: 0.5rem;" onclick="this.parentElement.remove()">
                <i class="fa-solid fa-xmark"></i>
            </button>
        `;

        container.appendChild(toast);
        setTimeout(() => {
            if (toast.parentElement) toast.remove();
        }, 5000);
    }

    // -------------------------------------------------------------------------
    // 14. Feature 3: SOS Medical Emergency Modal & Workflow
    // -------------------------------------------------------------------------
    const btnOpenSos = document.getElementById('btn-open-sos');
    const sosModal = document.getElementById('sos-modal');
    const btnCloseSos = document.getElementById('btn-close-sos');
    const btnConfirmSos = document.getElementById('btn-confirm-sos');
    const sosHospitalsList = document.getElementById('sos-hospitals-list');
    let selectedHospitalId = 1;

    async function loadHospitals() {
        const pLat = document.getElementById('pickup_lat').value || MYSURU_CENTER[0];
        const pLng = document.getElementById('pickup_lng').value || MYSURU_CENTER[1];

        try {
            const res = await fetch(`${BASE_URL}/api/hospitals/index.php?lat=${pLat}&lng=${pLng}`);
            const data = await res.json();

            if (data.success && data.data && data.data.hospitals) {
                const hospitals = data.data.hospitals;
                sosHospitalsList.innerHTML = '';
                selectedHospitalId = hospitals[0].id;

                hospitals.forEach((h, index) => {
                    const card = document.createElement('div');
                    card.className = `hospital-item-card ${index === 0 ? 'selected' : ''}`;
                    card.dataset.id = h.id;

                    const distText = h.distance_km !== null ? `${h.distance_km} km (~${h.eta_min}m)` : '';

                    card.innerHTML = `
                        <div>
                            <div style="font-weight: 700; color: var(--slate-900); font-size: 0.875rem;">
                                ${h.name}
                            </div>
                            <div style="font-size: 0.75rem; color: var(--slate-500); margin-top: 2px;">
                                ${h.address}
                            </div>
                            <div style="font-size: 0.75rem; color: var(--danger); font-weight: 600; margin-top: 3px;">
                                <i class="fa-solid fa-phone"></i> ${h.phone}
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <span class="capacity-pill" style="background: #fee2e2; color: #991b1b; font-weight: 700;">
                                ${distText}
                            </span>
                        </div>
                    `;

                    card.addEventListener('click', () => {
                        document.querySelectorAll('.hospital-item-card').forEach(c => c.classList.remove('selected'));
                        card.classList.add('selected');
                        selectedHospitalId = h.id;
                    });

                    sosHospitalsList.appendChild(card);
                });
            }
        } catch (e) {
            sosHospitalsList.innerHTML = `<div style="color: var(--danger); padding: 0.5rem;">Failed to load hospitals list.</div>`;
        }
    }

    if (btnOpenSos) {
        btnOpenSos.addEventListener('click', () => {
            sosModal.style.display = 'flex';
            loadHospitals();
        });
    }

    if (btnCloseSos) {
        btnCloseSos.addEventListener('click', () => {
            sosModal.style.display = 'none';
        });
    }

    if (sosModal) {
        sosModal.addEventListener('click', (e) => {
            if (e.target === sosModal) {
                sosModal.style.display = 'none';
            }
        });
    }

    if (btnConfirmSos) {
        btnConfirmSos.addEventListener('click', async () => {
            btnConfirmSos.disabled = true;
            btnConfirmSos.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Dispatching Nearest Cab/SUV...`;

            const pLat = parseFloat(document.getElementById('pickup_lat').value) || MYSURU_CENTER[0];
            const pLng = parseFloat(document.getElementById('pickup_lng').value) || MYSURU_CENTER[1];
            const pText = document.getElementById('pickup_text').value || 'Current Location';

            try {
                const res = await fetch(`${BASE_URL}/api/rides/emergency.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        pickup_lat: pLat,
                        pickup_lng: pLng,
                        pickup_text: pText,
                        hospital_id: selectedHospitalId
                    })
                });

                const data = await res.json();
                if (data.success && data.data) {
                    showToast('Emergency ride dispatched! Redirecting...', 'success');
                    setTimeout(() => {
                        window.location.href = data.data.redirect;
                    }, 500);
                } else {
                    showToast(data.error || 'Emergency dispatch failed.', 'danger');
                    btnConfirmSos.disabled = false;
                    btnConfirmSos.innerHTML = '<i class="fa-solid fa-bolt"></i> Dispatch Nearest Emergency Cab / SUV';
                }
            } catch (err) {
                showToast('Network error during emergency dispatch: ' + err.message, 'danger');
                btnConfirmSos.disabled = false;
                btnConfirmSos.innerHTML = '<i class="fa-solid fa-bolt"></i> Dispatch Nearest Emergency Cab / SUV';
            }
        });
    }

    // -------------------------------------------------------------------------
    // 15. Feature 4: Demo Guide Checklist & Speed Selector
    // -------------------------------------------------------------------------
    const btnToggleDemoGuide = document.getElementById('btn-toggle-demo-guide');
    const demoGuideModal = document.getElementById('demo-guide-modal');
    const btnCloseDemoGuide = document.getElementById('btn-close-demo-guide');
    const demoSpeedSelect = document.getElementById('demo-speed-select');
    const btnResetDemoData = document.getElementById('btn-reset-demo-data');
    const demoGuideBadge = document.getElementById('demo-guide-badge');

    // Checklist persistence in localStorage
    function loadChecklistState() {
        const saved = JSON.parse(localStorage.getItem('ridematch_checklist') || '{}');
        let doneCount = 0;
        for (let i = 1; i <= 6; i++) {
            const chk = document.getElementById(`step-chk-${i}`);
            const item = document.getElementById(`chk-item-${i}`);
            if (chk && item) {
                if (saved[i]) {
                    chk.checked = true;
                    item.classList.add('done');
                    doneCount++;
                } else {
                    chk.checked = false;
                    item.classList.remove('done');
                }
            }
        }
        if (demoGuideBadge) {
            demoGuideBadge.textContent = `${doneCount}/6 Done`;
        }
    }

    function toggleChecklistItem(step, isDone) {
        const saved = JSON.parse(localStorage.getItem('ridematch_checklist') || '{}');
        saved[step] = isDone;
        localStorage.setItem('ridematch_checklist', JSON.stringify(saved));
        loadChecklistState();
    }

    for (let i = 1; i <= 6; i++) {
        const chk = document.getElementById(`step-chk-${i}`);
        if (chk) {
            chk.addEventListener('change', () => {
                toggleChecklistItem(i, chk.checked);
            });
        }
    }

    if (btnToggleDemoGuide) {
        btnToggleDemoGuide.addEventListener('click', () => {
            demoGuideModal.style.display = 'flex';
            loadChecklistState();
        });
    }

    if (btnCloseDemoGuide) {
        btnCloseDemoGuide.addEventListener('click', () => {
            demoGuideModal.style.display = 'none';
        });
    }

    if (demoGuideModal) {
        demoGuideModal.addEventListener('click', (e) => {
            if (e.target === demoGuideModal) {
                demoGuideModal.style.display = 'none';
            }
        });
    }

    // Demo Speed selector
    if (demoSpeedSelect) {
        demoSpeedSelect.value = String(demoSpeed);
        demoSpeedSelect.addEventListener('change', () => {
            demoSpeed = parseInt(demoSpeedSelect.value, 10);
            localStorage.setItem('ridematch_demo_speed', String(demoSpeed));
            resetDriverPolling();
            showToast(`Simulation telemetry speed set to ${demoSpeed}x`, 'info');
        });
    }

    // Reset demo data handler
    if (btnResetDemoData) {
        btnResetDemoData.addEventListener('click', async () => {
            if (!confirm('Reset prototype demo data? This will cancel active rides and restore all 15 drivers to initial seed coordinates/status.')) {
                return;
            }

            btnResetDemoData.disabled = true;
            btnResetDemoData.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Resetting demo data...`;

            try {
                const res = await fetch(`${BASE_URL}/api/demo/reset.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' }
                });
                const data = await res.json();
                if (data.success) {
                    showToast('Demo data reset successfully! Restored 15 drivers.', 'success');
                    setTimeout(() => {
                        window.location.reload();
                    }, 600);
                } else {
                    showToast(data.error || 'Failed to reset demo data.', 'danger');
                    btnResetDemoData.disabled = false;
                    btnResetDemoData.innerHTML = '<i class="fa-solid fa-rotate-left"></i> Reset Demo Data (Restore 15 Drivers)';
                }
            } catch (err) {
                showToast('Reset error: ' + err.message, 'danger');
                btnResetDemoData.disabled = false;
                btnResetDemoData.innerHTML = '<i class="fa-solid fa-rotate-left"></i> Reset Demo Data (Restore 15 Drivers)';
            }
        });
    }

    loadChecklistState();
});
