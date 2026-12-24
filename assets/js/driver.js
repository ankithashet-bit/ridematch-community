/**
 * RideMatch - Driver Dashboard & Live Dispatch Controller
 * Handles:
 * - Online/Offline status toggle
 * - Simulated & Real GPS position tracking (drag & watchPosition throttled to 4s)
 * - 3s Telemetry polling (/driver/api/requests)
 * - Incoming ride request popup card with 20s countdown and speech alert
 * - Accept, Reject, Timeout handling
 * - Active ride lifecycle (arriving, start, complete) with OSRM routing
 * - Cancellation with reason & reassignment
 */

document.addEventListener('DOMContentLoaded', () => {
    // -------------------------------------------------------------------------
    // 1. Audio / Speech Synthesis Alert
    // -------------------------------------------------------------------------
    let isMuted = localStorage.getItem('ridematch_driver_muted') === 'true';
    const muteBtn = document.getElementById('btn-toggle-sound');
    const muteIcon = document.getElementById('sound-icon');

    function updateMuteUI() {
        if (!muteIcon) return;
        if (isMuted) {
            muteIcon.className = 'fa-solid fa-volume-xmark';
            muteIcon.style.color = 'var(--danger)';
            if (muteBtn) muteBtn.title = 'Sound Muted (Click to Unmute)';
        } else {
            muteIcon.className = 'fa-solid fa-volume-high';
            muteIcon.style.color = '#10b981';
            if (muteBtn) muteBtn.title = 'Sound On (Click to Mute)';
        }
    }
    updateMuteUI();

    if (muteBtn) {
        muteBtn.addEventListener('click', () => {
            isMuted = !isMuted;
            localStorage.setItem('ridematch_driver_muted', isMuted);
            updateMuteUI();
            showToast(isMuted ? 'Audio alerts muted' : 'Audio alerts enabled', 'info');
        });
    }

    function speakAlert(text) {
        if (isMuted) return;
        if ('speechSynthesis' in window) {
            window.speechSynthesis.cancel();
            const utterance = new SpeechSynthesisUtterance(text);
            utterance.rate = 1.0;
            utterance.pitch = 1.0;
            window.speechSynthesis.speak(utterance);
        }
    }

    // -------------------------------------------------------------------------
    // 2. Leaflet Map Initialization
    // -------------------------------------------------------------------------
    const initialLat = parseFloat(DRIVER_DATA.lat) || 12.3051;
    const initialLng = parseFloat(DRIVER_DATA.lng) || 76.6552;

    const map = L.map('driver-map', {
        zoomControl: true,
        attributionControl: false
    }).setView([initialLat, initialLng], 14);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19
    }).addTo(map);

    // Custom Icons
    function getVehicleIcon(type) {
        let iconHtml = '<i class="fa-solid fa-car" style="color: #ffffff; font-size: 16px;"></i>';
        let bgColor = '#10b981';
        if (type === 'bike') {
            iconHtml = '<i class="fa-solid fa-motorcycle" style="color: #ffffff; font-size: 16px;"></i>';
            bgColor = '#f59e0b';
        } else if (type === 'auto') {
            iconHtml = '<i class="fa-solid fa-taxi" style="color: #ffffff; font-size: 16px;"></i>';
            bgColor = '#10b981';
        } else if (type === 'suv') {
            iconHtml = '<i class="fa-solid fa-van-shuttle" style="color: #ffffff; font-size: 16px;"></i>';
            bgColor = '#8b5cf6';
        }

        return L.divIcon({
            className: 'custom-driver-marker',
            html: `<div style="background: ${bgColor}; width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 3px solid #ffffff; box-shadow: 0 4px 10px rgba(0,0,0,0.3); cursor: grab;">
                ${iconHtml}
            </div>`,
            iconSize: [38, 38],
            iconAnchor: [19, 19]
        });
    }

    const pickupIcon = L.divIcon({
        className: 'pickup-marker-icon',
        html: `<div style="background: #10b981; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 3px solid #ffffff; box-shadow: 0 2px 6px rgba(0,0,0,0.25);">
            <i class="fa-solid fa-location-dot" style="color: #ffffff; font-size: 14px;"></i>
        </div>`,
        iconSize: [32, 32],
        iconAnchor: [16, 16]
    });

    const dropIcon = L.divIcon({
        className: 'drop-marker-icon',
        html: `<div style="background: #ef4444; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 3px solid #ffffff; box-shadow: 0 2px 6px rgba(0,0,0,0.25);">
            <i class="fa-solid fa-flag-checkered" style="color: #ffffff; font-size: 14px;"></i>
        </div>`,
        iconSize: [32, 32],
        iconAnchor: [16, 16]
    });

    let driverMarker = L.marker([initialLat, initialLng], {
        icon: getVehicleIcon(DRIVER_DATA.vehicle_type),
        draggable: true
    }).addTo(map);

    driverMarker.bindPopup(`<strong>${DRIVER_DATA.name} (${DRIVER_DATA.plate})</strong><br>Drag marker to simulate GPS position`).openPopup();

    let pickupMarker = null;
    let dropMarker = null;
    let routePolyline = null;

    // -------------------------------------------------------------------------
    // 3. GPS Position Management (Draggable Simulated vs Real GPS)
    // -------------------------------------------------------------------------
    let isRealGPSActive = false;
    let watchPositionId = null;
    let lastGpsSendTime = 0;
    const gpsBadge = document.getElementById('gps-mode-badge');
    const btnUseLocation = document.getElementById('btn-use-location');

    // Handle marker drag (Simulated GPS)
    driverMarker.on('dragend', async (e) => {
        const coord = e.target.getLatLng();
        setGpsMode('simulated');
        await updateDriverLocation(coord.lat, coord.lng, true);
    });

    function setGpsMode(mode) {
        if (!gpsBadge) return;
        if (mode === 'real') {
            isRealGPSActive = true;
            gpsBadge.className = 'badge-gps-real';
            gpsBadge.innerHTML = '<i class="fa-solid fa-satellite-dish"></i> LIVE GPS ACTIVE';
            if (btnUseLocation) {
                btnUseLocation.classList.add('active');
                btnUseLocation.innerHTML = '<i class="fa-solid fa-location-crosshairs fa-spin"></i> Tracking Live Location';
            }
        } else {
            isRealGPSActive = false;
            gpsBadge.className = 'badge-gps-sim';
            gpsBadge.innerHTML = '<i class="fa-solid fa-hand-pointer"></i> SIMULATED GPS (Draggable)';
            if (btnUseLocation) {
                btnUseLocation.classList.remove('active');
                btnUseLocation.innerHTML = '<i class="fa-solid fa-location-crosshairs"></i> Use My Real Location';
            }
        }
    }

    async function updateDriverLocation(lat, lng, isSimulated = false) {
        try {
            const res = await fetch(`${BASE_URL}/driver/api/location.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN
                },
                body: JSON.stringify({
                    lat: lat,
                    lng: lng,
                    is_simulated: isSimulated,
                    csrf_token: CSRF_TOKEN
                })
            });
            const data = await res.json();
            if (data.success) {
                showToast(`GPS Position updated: [${lat.toFixed(4)}, ${lng.toFixed(4)}]`, 'info');
            }
        } catch (err) {
            console.error('Location sync error:', err);
        }
    }

    if (btnUseLocation) {
        btnUseLocation.addEventListener('click', () => {
            if (isRealGPSActive) {
                // Stop tracking
                if (watchPositionId !== null) {
                    navigator.geolocation.clearWatch(watchPositionId);
                    watchPositionId = null;
                }
                setGpsMode('simulated');
                showToast('Switched to Simulated Draggable GPS mode.', 'info');
                return;
            }

            if (!('geolocation' in navigator)) {
                showToast('Geolocation is not supported by your browser.', 'danger');
                return;
            }

            btnUseLocation.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Acquiring GPS...';

            watchPositionId = navigator.geolocation.watchPosition(
                async (pos) => {
                    const lat = pos.coords.latitude;
                    const lng = pos.coords.longitude;
                    const now = Date.now();

                    driverMarker.setLatLng([lat, lng]);
                    map.panTo([lat, lng]);
                    setGpsMode('real');

                    // Throttle API sends to at most once every 4 seconds (Requirement 2)
                    if (now - lastGpsSendTime >= 4000) {
                        lastGpsSendTime = now;
                        await updateDriverLocation(lat, lng, false);
                    }
                },
                (err) => {
                    showToast('Could not acquire GPS: ' + err.message, 'danger');
                    setGpsMode('simulated');
                },
                {
                    enableHighAccuracy: true,
                    maximumAge: 3000,
                    timeout: 10000
                }
            );
        });
    }

    // -------------------------------------------------------------------------
    // 4. Online / Offline Status Toggle
    // -------------------------------------------------------------------------
    const statusToggleBtn = document.getElementById('btn-toggle-status');
    const driverStatusBadge = document.getElementById('driver-status-badge');
    let currentDriverStatus = DRIVER_DATA.status || 'offline';

    function updateStatusUI(status) {
        currentDriverStatus = status;
        if (!statusToggleBtn || !driverStatusBadge) return;

        if (status === 'available') {
            statusToggleBtn.className = 'btn btn-status-online';
            statusToggleBtn.innerHTML = '<i class="fa-solid fa-toggle-on"></i> <span>ONLINE (Ready)</span>';
            driverStatusBadge.className = 'status-pill status-pill-online';
            driverStatusBadge.innerHTML = '<span class="status-dot-pulse"></span> ONLINE';
        } else if (status === 'busy') {
            statusToggleBtn.className = 'btn btn-status-busy';
            statusToggleBtn.innerHTML = '<i class="fa-solid fa-car-side"></i> <span>ON A RIDE (Busy)</span>';
            driverStatusBadge.className = 'status-pill status-pill-busy';
            driverStatusBadge.innerHTML = '<span class="status-dot-pulse" style="background:#f59e0b;"></span> ON RIDE';
        } else {
            statusToggleBtn.className = 'btn btn-status-offline';
            statusToggleBtn.innerHTML = '<i class="fa-solid fa-toggle-off"></i> <span>OFFLINE (Paused)</span>';
            driverStatusBadge.className = 'status-pill status-pill-offline';
            driverStatusBadge.innerHTML = '<span class="status-dot"></span> OFFLINE';
        }
    }
    updateStatusUI(currentDriverStatus);

    if (statusToggleBtn) {
        statusToggleBtn.addEventListener('click', async () => {
            if (currentDriverStatus === 'busy') {
                showToast('Cannot go offline while on an active ride.', 'warning');
                return;
            }

            const targetStatus = (currentDriverStatus === 'available') ? 'offline' : 'available';
            statusToggleBtn.disabled = true;

            try {
                const res = await fetch(`${BASE_URL}/driver/api/status.php`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': CSRF_TOKEN
                    },
                    body: JSON.stringify({
                        status: targetStatus,
                        csrf_token: CSRF_TOKEN
                    })
                });

                const data = await res.json();
                statusToggleBtn.disabled = false;

                if (data.success) {
                    updateStatusUI(data.data.status);
                    showToast(data.data.message, 'success');
                } else {
                    showToast(data.error || 'Failed to update status', 'danger');
                }
            } catch (err) {
                statusToggleBtn.disabled = false;
                showToast('Status error: ' + err.message, 'danger');
            }
        });

        // Toggle Women-Only Mode (Feature 4 for Women Drivers)
        const womenOnlyModeToggle = document.getElementById('toggle-women-only-mode');
        if (womenOnlyModeToggle) {
            womenOnlyModeToggle.addEventListener('change', async () => {
                const isEnabled = womenOnlyModeToggle.checked ? 1 : 0;
                womenOnlyModeToggle.disabled = true;

                try {
                    const res = await fetch(`${BASE_URL}/driver/api/status.php`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': CSRF_TOKEN
                        },
                        body: JSON.stringify({
                            women_only_mode: isEnabled,
                            csrf_token: CSRF_TOKEN
                        })
                    });
                    const data = await res.json();
                    womenOnlyModeToggle.disabled = false;
                    if (data.success) {
                        showToast(data.data.message, 'success');
                    } else {
                        womenOnlyModeToggle.checked = !isEnabled;
                        showToast(data.error || 'Failed to update mode', 'danger');
                    }
                } catch (e) {
                    womenOnlyModeToggle.disabled = false;
                    womenOnlyModeToggle.checked = !isEnabled;
                    showToast('Network error: ' + e.message, 'danger');
                }
            });
        }
    }

    // -------------------------------------------------------------------------
    // 5. Polling & Incoming / Active Ride State Machine
    // -------------------------------------------------------------------------
    let activeRideId = null;
    let countdownInterval = null;
    let secondsLeft = 20;
    let currentIncomingRideId = null;

    const incomingModal = document.getElementById('incoming-ride-modal');
    const activeRideContainer = document.getElementById('active-ride-panel');
    const waitingContainer = document.getElementById('waiting-panel');

    async function pollDriverState() {
        try {
            const res = await fetch(`${BASE_URL}/driver/api/requests.php`);
            const data = await res.json();

            if (!data.success) return;

            const driver = data.data.driver;
            const activeRide = data.data.active_ride;
            const incomingRide = data.data.incoming_ride;

            // Sync driver stats on dashboard
            document.getElementById('stat-rides-today').textContent = driver.rides_today;
            document.getElementById('stat-rating').textContent = parseFloat(driver.rating).toFixed(2);
            document.getElementById('stat-acceptance').textContent = parseFloat(driver.acceptance_rate).toFixed(0) + '%';
            updateStatusUI(driver.status);

            // Handle Active Ride
            if (activeRide) {
                dismissIncomingModal();
                renderActiveRide(activeRide);
                hideRepositionCard();
            } else {
                hideActiveRide();

                // Handle Incoming Ride Request
                if (incomingRide) {
                    renderIncomingRequest(incomingRide);
                    hideRepositionCard();
                } else {
                    dismissIncomingModal();
                    // When idle & available, poll for AI proactive repositioning
                    if (driver.status === 'available') {
                        pollRepositioning();
                    } else {
                        hideRepositionCard();
                    }
                }
            }

        } catch (err) {
            console.error('Polling error:', err);
        }
    }

    // Poll every 3 seconds (Requirement 3)
    setInterval(pollDriverState, 3000);
    pollDriverState(); // Initial call

    // -------------------------------------------------------------------------
    // 6. Incoming Ride Request Popup Card & 20s Countdown
    // -------------------------------------------------------------------------
    function renderIncomingRequest(ride) {
        if (currentIncomingRideId === ride.id && incomingModal.style.display !== 'none') {
            return; // Already rendering this request
        }

        currentIncomingRideId = ride.id;
        secondsLeft = ride.seconds_remaining !== undefined ? Math.max(1, ride.seconds_remaining) : 20;

        document.getElementById('req-pickup').textContent = ride.pickup_text;
        document.getElementById('req-drop').textContent = ride.drop_text;
        document.getElementById('req-pickup-dist').textContent = ride.distance_to_pickup_km.toFixed(1) + ' km away';
        document.getElementById('req-pickup-eta').textContent = '~' + ride.calculated_pickup_eta_min + ' min pickup';
        document.getElementById('req-trip-dist').textContent = ride.distance_km.toFixed(1) + ' km trip';
        document.getElementById('req-fare').textContent = '₹' + ride.fare.toFixed(2);
        document.getElementById('req-vtype').textContent = ride.vehicle_type.toUpperCase();

        const surgeBadge = document.getElementById('req-surge-badge');
        if (ride.surge_multiplier > 1.0) {
            surgeBadge.style.display = 'inline-block';
            surgeBadge.textContent = ride.surge_multiplier.toFixed(1) + 'x Surge';
        } else {
            surgeBadge.style.display = 'none';
        }

        incomingModal.style.display = 'flex';

        // Play short sound / spoken announcement (Requirement 3)
        speakAlert(`New ride request. Pickup at ${ride.pickup_text}. Fare rupees ${Math.round(ride.fare)}.`);

        // Countdown timer (20 seconds)
        if (countdownInterval) clearInterval(countdownInterval);

        const timerText = document.getElementById('req-timer-text');
        const timerProgress = document.getElementById('req-timer-progress');

        timerText.textContent = secondsLeft + 's';
        timerProgress.style.width = ((secondsLeft / 20) * 100) + '%';

        countdownInterval = setInterval(async () => {
            secondsLeft--;
            timerText.textContent = secondsLeft + 's';
            timerProgress.style.width = ((secondsLeft / 20) * 100) + '%';

            if (secondsLeft <= 0) {
                clearInterval(countdownInterval);
                dismissIncomingModal();
                showToast('Request expired (no response). Reassigning to next driver.', 'warning');
                await respondToRide(ride.id, 'timeout');
            }
        }, 1000);
    }

    function dismissIncomingModal() {
        if (countdownInterval) clearInterval(countdownInterval);
        currentIncomingRideId = null;
        if (incomingModal) incomingModal.style.display = 'none';
    }

    // Accept & Reject button handlers
    document.getElementById('btn-accept-request').addEventListener('click', async () => {
        if (!currentIncomingRideId) return;
        const rideId = currentIncomingRideId;
        dismissIncomingModal();
        await respondToRide(rideId, 'accept');
    });

    document.getElementById('btn-reject-request').addEventListener('click', async () => {
        if (!currentIncomingRideId) return;
        const rideId = currentIncomingRideId;
        dismissIncomingModal();
        await respondToRide(rideId, 'reject');
    });

    async function respondToRide(rideId, action) {
        try {
            const res = await fetch(`${BASE_URL}/driver/api/respond.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN
                },
                body: JSON.stringify({
                    ride_id: rideId,
                    action: action,
                    csrf_token: CSRF_TOKEN
                })
            });
            const data = await res.json();
            if (data.success) {
                showToast(data.data.message || 'Response recorded.', action === 'accept' ? 'success' : 'info');
                pollDriverState();
            } else {
                showToast(data.error || 'Failed to respond', 'danger');
            }
        } catch (err) {
            showToast('Response error: ' + err.message, 'danger');
        }
    }

    // -------------------------------------------------------------------------
    // 7. Active Ride Lifecycle (Arriving -> Ongoing -> Completed)
    // -------------------------------------------------------------------------
    function renderActiveRide(ride) {
        activeRideId = ride.id;
        waitingContainer.style.display = 'none';
        activeRideContainer.style.display = 'block';

        // Update Passenger & Ride Info
        document.getElementById('active-passenger-name').textContent = ride.passenger_name;
        document.getElementById('active-passenger-phone').textContent = ride.passenger_phone;
        document.getElementById('active-passenger-phone').href = 'tel:' + ride.passenger_phone;
        document.getElementById('active-pickup').textContent = ride.pickup_text;
        document.getElementById('active-drop').textContent = ride.drop_text;
        document.getElementById('active-fare').textContent = '₹' + ride.fare.toFixed(2);
        document.getElementById('active-target-info').textContent = ride.target_name + ' (' + ride.dist_to_target.toFixed(1) + ' km away)';

        // 5-Step State Indicator
        updateStepper(ride.status);

        // Big Action Button based on Current State
        const actionBtn = document.getElementById('btn-advance-ride');
        const cancelWrap = document.getElementById('active-cancel-wrap');

        if (ride.status === 'accepted') {
            actionBtn.style.display = 'block';
            actionBtn.className = 'btn btn-primary btn-advance-large btn-arriving';
            actionBtn.innerHTML = '<i class="fa-solid fa-car-side"></i> <span>I\'M ARRIVING AT PICKUP</span>';
            actionBtn.onclick = () => advanceRide(ride.id, 'arriving');
            cancelWrap.style.display = 'block';
        } else if (ride.status === 'arriving') {
            actionBtn.style.display = 'block';
            actionBtn.className = 'btn btn-primary btn-advance-large btn-start';
            actionBtn.innerHTML = '<i class="fa-solid fa-play"></i> <span>START RIDE (Passenger Boarded)</span>';
            actionBtn.onclick = () => {
                let pin = '';
                if (ride.start_pin || ride.women_only) {
                    pin = prompt('Safety Check: Ask the passenger for the 4-digit Start PIN shown on their screen:');
                    if (pin === null) return; // user cancelled prompt
                }
                advanceRide(ride.id, 'ongoing', pin);
            };
            cancelWrap.style.display = 'block';
        } else if (ride.status === 'ongoing') {
            actionBtn.style.display = 'block';
            actionBtn.className = 'btn btn-primary btn-advance-large btn-complete';
            actionBtn.innerHTML = '<i class="fa-solid fa-flag-checkered"></i> <span>COMPLETE RIDE & COLLECT FARE</span>';
            actionBtn.onclick = () => advanceRide(ride.id, 'completed');
            cancelWrap.style.display = 'none'; // Cannot cancel ongoing ride
        } else {
            actionBtn.style.display = 'none';
            cancelWrap.style.display = 'none';
        }

        // Draw Map Route & Markers
        drawRideRoute(ride);
    }

    function hideActiveRide() {
        activeRideId = null;
        activeRideContainer.style.display = 'none';
        waitingContainer.style.display = 'block';
        clearRoute();
    }

    function updateStepper(status) {
        const steps = ['requested', 'accepted', 'arriving', 'ongoing', 'completed'];
        const currentIdx = steps.indexOf(status);

        steps.forEach((step, idx) => {
            const el = document.getElementById(`step-${step}`);
            if (!el) return;
            if (idx <= currentIdx) {
                el.classList.add('completed');
                el.classList.remove('active');
                if (idx === currentIdx) el.classList.add('active');
            } else {
                el.classList.remove('completed', 'active');
            }
        });
    }

    async function advanceRide(rideId, nextState, pin = '') {
        const actionBtn = document.getElementById('btn-advance-ride');
        actionBtn.disabled = true;
        actionBtn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Updating Ride State...';

        try {
            const res = await fetch(`${BASE_URL}/driver/api/advance.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN
                },
                body: JSON.stringify({
                    ride_id: rideId,
                    next_state: nextState,
                    pin: pin,
                    csrf_token: CSRF_TOKEN
                })
            });

            const data = await res.json();
            actionBtn.disabled = false;

            if (data.success) {
                showToast(data.data.message, 'success');

                if (nextState === 'completed') {
                    showCompletionModal(data.data.fare);
                }

                pollDriverState();
            } else {
                showToast(data.error || 'Failed to advance ride', 'danger');
            }
        } catch (err) {
            actionBtn.disabled = false;
            showToast('Advance error: ' + err.message, 'danger');
        }
    }

    // -------------------------------------------------------------------------
    // 8. OSRM Road Routing on Leaflet Map
    // -------------------------------------------------------------------------
    async function drawRideRoute(ride) {
        const pLat = parseFloat(ride.pickup_lat);
        const pLng = parseFloat(ride.pickup_lng);
        const dLat = parseFloat(ride.drop_lat);
        const dLng = parseFloat(ride.drop_lng);

        if (!pickupMarker) {
            pickupMarker = L.marker([pLat, pLng], { icon: pickupIcon }).addTo(map).bindPopup(`<strong>Pickup</strong><br>${ride.pickup_text}`);
        } else {
            pickupMarker.setLatLng([pLat, pLng]);
        }

        if (!dropMarker) {
            dropMarker = L.marker([dLat, dLng], { icon: dropIcon }).addTo(map).bindPopup(`<strong>Destination</strong><br>${ride.drop_text}`);
        } else {
            dropMarker.setLatLng([dLat, dLng]);
        }

        // Fetch OSRM Road Route between pickup and drop
        try {
            const osrmUrl = `https://router.project-osrm.org/route/v1/driving/${pLng},${pLat};${dLng},${dLat}?overview=full&geometries=geojson`;
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 4000);

            const res = await fetch(osrmUrl, { signal: controller.signal });
            clearTimeout(timeoutId);
            const data = await res.json();

            if (data.code === 'Ok' && data.routes && data.routes.length > 0) {
                const coords = data.routes[0].geometry.coordinates.map(c => [c[1], c[0]]);
                if (routePolyline) map.removeLayer(routePolyline);

                routePolyline = L.polyline(coords, {
                    color: '#10b981',
                    weight: 5,
                    opacity: 0.85,
                    lineJoin: 'round'
                }).addTo(map);

                map.fitBounds(routePolyline.getBounds(), { padding: [40, 40] });
                return;
            }
        } catch (e) {
            console.warn('OSRM routing failed, using straight-line fallback:', e);
        }

        // Fallback straight-line polyline
        if (routePolyline) map.removeLayer(routePolyline);
        routePolyline = L.polyline([[pLat, pLng], [dLat, dLng]], {
            color: '#10b981',
            weight: 4,
            dashArray: '8, 8',
            opacity: 0.8
        }).addTo(map);

        map.fitBounds([[pLat, pLng], [dLat, dLng]], { padding: [40, 40] });
    }

    function clearRoute() {
        if (pickupMarker) { map.removeLayer(pickupMarker); pickupMarker = null; }
        if (dropMarker) { map.removeLayer(dropMarker); dropMarker = null; }
        if (routePolyline) { map.removeLayer(routePolyline); routePolyline = null; }
    }

    // -------------------------------------------------------------------------
    // 9. Cancel Ride Modal & Handler
    // -------------------------------------------------------------------------
    const cancelModal = document.getElementById('cancel-ride-modal');
    const btnOpenCancel = document.getElementById('btn-open-cancel-modal');
    const btnConfirmCancel = document.getElementById('btn-confirm-cancel');
    const btnCloseCancel = document.getElementById('btn-close-cancel');

    if (btnOpenCancel) {
        btnOpenCancel.addEventListener('click', () => {
            if (cancelModal) cancelModal.style.display = 'flex';
        });
    }

    if (btnCloseCancel) {
        btnCloseCancel.addEventListener('click', () => {
            if (cancelModal) cancelModal.style.display = 'none';
        });
    }

    if (btnConfirmCancel) {
        btnConfirmCancel.addEventListener('click', async () => {
            if (!activeRideId) return;

            const reasonSelect = document.getElementById('cancel-reason-select');
            const reason = reasonSelect ? reasonSelect.value : 'Driver issue';

            btnConfirmCancel.disabled = true;
            btnConfirmCancel.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Cancelling...';

            try {
                const res = await fetch(`${BASE_URL}/driver/api/cancel.php`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': CSRF_TOKEN
                    },
                    body: JSON.stringify({
                        ride_id: activeRideId,
                        reason: reason,
                        csrf_token: CSRF_TOKEN
                    })
                });

                const data = await res.json();
                btnConfirmCancel.disabled = false;
                btnConfirmCancel.innerHTML = 'Confirm Cancellation';
                if (cancelModal) cancelModal.style.display = 'none';

                if (data.success) {
                    showToast('Ride cancelled. Reassigning passenger to another driver.', 'warning');
                    pollDriverState();
                } else {
                    showToast(data.error || 'Failed to cancel', 'danger');
                }
            } catch (err) {
                btnConfirmCancel.disabled = false;
                showToast('Cancel error: ' + err.message, 'danger');
            }
        });
    }

    // -------------------------------------------------------------------------
    // 10. Ride Completed Summary Modal
    // -------------------------------------------------------------------------
    function showCompletionModal(fare) {
        const modal = document.getElementById('completion-summary-modal');
        if (!modal) return;

        document.getElementById('completion-fare-amount').textContent = '₹' + parseFloat(fare).toFixed(2);
        modal.style.display = 'flex';

        speakAlert(`Ride completed! You earned rupees ${Math.round(fare)}. Returning to available status.`);
    }

    const btnDismissCompletion = document.getElementById('btn-dismiss-completion');
    if (btnDismissCompletion) {
        btnDismissCompletion.addEventListener('click', () => {
            const modal = document.getElementById('completion-summary-modal');
            if (modal) modal.style.display = 'none';
        });
    }

    // -------------------------------------------------------------------------
    // 12. AI Proactive Repositioning Engine (Consent-Driven Driver Guidance)
    // -------------------------------------------------------------------------
    let currentRepoRec = null;
    let repoRouteLine = null;
    let repoMarker = null;
    let lastRepoCheckTime = 0;

    function hideRepositionCard() {
        const card = document.getElementById('proactive-reposition-card');
        if (card) card.style.display = 'none';
        if (repoRouteLine) {
            map.removeLayer(repoRouteLine);
            repoRouteLine = null;
        }
        if (repoMarker) {
            map.removeLayer(repoMarker);
            repoMarker = null;
        }
    }

    async function pollRepositioning() {
        const now = Date.now();
        // Check at most every 6 seconds
        if (now - lastRepoCheckTime < 6000) return;
        lastRepoCheckTime = now;

        try {
            const res = await fetch(`${BASE_URL}/api/ai/reposition.php`);
            const data = await res.json();

            const card = document.getElementById('proactive-reposition-card');
            if (!card) return;

            if (data.success && data.has_recommendation && data.recommendation) {
                const rec = data.recommendation;
                currentRepoRec = rec;

                document.getElementById('repo-destination-title').textContent = `Move to ${rec.to_zone_name}`;
                document.getElementById('repo-reason-text').textContent = rec.reason;
                document.getElementById('repo-surge-pill').textContent = `${parseFloat(rec.surge_multiplier).toFixed(1)}x Surge`;
                document.getElementById('repo-dist').textContent = `${parseFloat(rec.distance_km).toFixed(1)} km away`;
                const estMin = Math.max(2, Math.round(parseFloat(rec.distance_km) * 2.4));
                document.getElementById('repo-eta').textContent = `~${estMin} min drive`;

                const pendingActions = document.getElementById('repo-pending-actions');
                const activeActions  = document.getElementById('repo-active-actions');

                if (rec.status === 'accepted') {
                    pendingActions.style.display = 'none';
                    activeActions.style.display = 'block';
                    drawRepoGuidance(rec);
                } else {
                    pendingActions.style.display = 'flex';
                    activeActions.style.display = 'none';
                }

                card.style.display = 'block';
            } else {
                if (currentRepoRec && currentRepoRec.status !== 'accepted') {
                    hideRepositionCard();
                    currentRepoRec = null;
                }
            }
        } catch (e) {
            console.warn('Reposition poll error:', e);
        }
    }

    function drawRepoGuidance(rec) {
        if (!rec.to_lat || !rec.to_lng) return;
        const destLatLng = [parseFloat(rec.to_lat), parseFloat(rec.to_lng)];
        const currentPos = driverMarker.getLatLng();

        if (repoRouteLine) map.removeLayer(repoRouteLine);
        if (repoMarker) map.removeLayer(repoMarker);

        repoRouteLine = L.polyline([currentPos, destLatLng], {
            color: '#7c3aed',
            weight: 4,
            dashArray: '8, 8',
            opacity: 0.85
        }).addTo(map);

        const destIcon = L.divIcon({
            className: 'custom-repo-dest',
            html: `<div style="background: #7c3aed; color: #fff; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; box-shadow: 0 2px 6px rgba(0,0,0,0.3); border: 2px solid #fff; font-size: 14px;">
                     <i class="fa-solid fa-flag-checkered"></i>
                   </div>`,
            iconSize: [32, 32],
            iconAnchor: [16, 32]
        });

        repoMarker = L.marker(destLatLng, { icon: destIcon }).addTo(map)
            .bindPopup(`<strong>Target Zone:</strong> ${rec.to_zone_name}<br><em>${rec.surge_multiplier}x Surge Bonus</em>`);

        map.fitBounds(L.latLngBounds([currentPos, destLatLng]), { padding: [50, 50] });
    }

    // Button: Accept Repositioning
    const btnAcceptRepo = document.getElementById('btn-accept-repo');
    if (btnAcceptRepo) {
        btnAcceptRepo.addEventListener('click', async () => {
            if (!currentRepoRec) return;
            btnAcceptRepo.disabled = true;

            try {
                const res = await fetch(`${BASE_URL}/api/ai/reposition.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'accept', recommendation_id: currentRepoRec.id })
                });
                const data = await res.json();
                if (data.success) {
                    currentRepoRec.status = 'accepted';
                    document.getElementById('repo-pending-actions').style.display = 'none';
                    document.getElementById('repo-active-actions').style.display = 'block';
                    drawRepoGuidance(currentRepoRec);
                    speakAlert(`Repositioning accepted. Navigating towards ${currentRepoRec.to_zone_name}.`);
                    showToast(`Route mapped! Drive towards ${currentRepoRec.to_zone_name}.`, 'success');
                } else {
                    showToast(data.error || 'Failed to accept repositioning.', 'danger');
                }
            } catch (err) {
                showToast('Network error accepting repositioning.', 'danger');
            } finally {
                btnAcceptRepo.disabled = false;
            }
        });
    }

    // Button: Dismiss Repositioning
    const btnDismissRepo = document.getElementById('btn-dismiss-repo');
    if (btnDismissRepo) {
        btnDismissRepo.addEventListener('click', async () => {
            if (!currentRepoRec) {
                hideRepositionCard();
                return;
            }
            try {
                await fetch(`${BASE_URL}/api/ai/reposition.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'dismiss', recommendation_id: currentRepoRec.id })
                });
            } catch (e) {}
            hideRepositionCard();
            currentRepoRec = null;
            showToast('Repositioning recommendation dismissed.', 'info');
        });
    }

    // Button: Complete Repositioning (Arrival confirmation)
    const btnCompleteRepo = document.getElementById('btn-complete-repo');
    if (btnCompleteRepo) {
        btnCompleteRepo.addEventListener('click', async () => {
            if (!currentRepoRec) return;
            btnCompleteRepo.disabled = true;

            try {
                const res = await fetch(`${BASE_URL}/api/ai/reposition.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'complete', recommendation_id: currentRepoRec.id })
                });
                const data = await res.json();
                if (data.success) {
                    if (data.new_location) {
                        const newPos = [data.new_location.lat, data.new_location.lng];
                        driverMarker.setLatLng(newPos);
                        map.panTo(newPos);
                    }
                    speakAlert(`Arrived at ${currentRepoRec.to_zone_name}! You are now positioned for high surge bookings.`);
                    showToast(`Positioned at ${currentRepoRec.to_zone_name}! Status available.`, 'success');
                    hideRepositionCard();
                    currentRepoRec = null;
                }
            } catch (err) {
                showToast('Failed to complete repositioning.', 'danger');
            } finally {
                btnCompleteRepo.disabled = false;
            }
        });
    }
});
