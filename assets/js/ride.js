/**
 * RideMatch - Live Ride Tracking & Telemetry JavaScript
 * 3-second Polling, Stepper State, Moving Driver Marker with Smooth Interpolation,
 * Multi-Vehicle Display, Voice Announcements Engine & Simulation Controls
 */

document.addEventListener('DOMContentLoaded', () => {
    // -------------------------------------------------------------------------
    // 1. Leaflet Map Initialization
    // -------------------------------------------------------------------------
    const map = L.map('live-map', {
        center: [12.3051, 76.6551],
        zoom: 14,
        zoomControl: true
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19
    }).addTo(map);

    let pickupMarker = null;
    let dropMarker = null;
    let driverMarker = null;
    let routePolyline = null;
    let previousEventsCount = 0;
    let lastSpokenStatus = null;
    let spokenReassignIds = new Set();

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
                showToast(`Voice language set to ${voiceLangSelect.options[voiceLangSelect.selectedIndex].text}`, 'info');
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
    // Custom Marker Icons & Top-Down Vehicle SVGs (Section 2)
    // -------------------------------------------------------------------------
    const pickupIcon = L.divIcon({
        className: 'custom-pin-pickup-wrap',
        html: `<div class="custom-pin-pickup"><i class="fa-solid fa-person" style="transform: rotate(45deg); font-size: 14px;"></i></div>`,
        iconSize: [32, 32],
        iconAnchor: [16, 32],
        popupAnchor: [0, -32]
    });

    const dropIcon = L.divIcon({
        className: 'custom-pin-dropoff-wrap',
        html: `<div class="custom-pin-dropoff"><i class="fa-solid fa-flag-checkered" style="transform: rotate(45deg); font-size: 13px;"></i></div>`,
        iconSize: [32, 32],
        iconAnchor: [16, 32],
        popupAnchor: [0, -32]
    });

    const VEHICLE_SVGS = {
        bike: `<svg viewBox="0 0 24 48" width="22" height="42" fill="none" xmlns="http://www.w3.org/2000/svg">
            <rect x="10" y="2" width="4" height="9" rx="2" fill="#1e293b"/>
            <rect x="3" y="10" width="18" height="3" rx="1.5" fill="#334155"/>
            <circle cx="3" cy="9" r="1.5" fill="#64748b"/>
            <circle cx="21" cy="9" r="1.5" fill="#64748b"/>
            <path d="M7 13 H17 L15 36 H9 Z" fill="#d97706"/>
            <rect x="8" y="22" width="8" height="12" rx="3" fill="#1e293b"/>
            <circle cx="12" cy="18" r="4.5" fill="#fbbf24"/>
            <rect x="10" y="37" width="4" height="9" rx="2" fill="#1e293b"/>
            <rect x="10" y="36" width="4" height="1.5" fill="#ef4444"/>
        </svg>`,
        auto: `<svg viewBox="0 0 30 50" width="26" height="44" fill="none" xmlns="http://www.w3.org/2000/svg">
            <rect x="13" y="2" width="4" height="8" rx="2" fill="#1e293b"/>
            <path d="M12 9 L4 20 L4 44 C4 46 6 48 9 48 L21 48 C24 48 26 46 26 44 L26 20 L18 9 Z" fill="#059669"/>
            <path d="M11 12 L6 22 L6 42 C6 44 8 46 10 46 L20 46 C22 46 24 44 24 42 L24 22 L19 12 Z" fill="#eab308"/>
            <path d="M11 14 L8 21 L22 21 L19 14 Z" fill="#bae6fd"/>
            <circle cx="15" cy="27" r="3.5" fill="#334155"/>
            <rect x="7" y="35" width="16" height="8" rx="2" fill="#047857"/>
            <rect x="2" y="36" width="3" height="9" rx="1" fill="#1e293b"/>
            <rect x="25" y="36" width="3" height="9" rx="1" fill="#1e293b"/>
        </svg>`,
        cab: `<svg viewBox="0 0 32 58" width="28" height="50" fill="none" xmlns="http://www.w3.org/2000/svg">
            <rect x="1" y="8" width="3" height="10" rx="1.5" fill="#0f172a"/>
            <rect x="28" y="8" width="3" height="10" rx="1.5" fill="#0f172a"/>
            <rect x="1" y="40" width="3" height="10" rx="1.5" fill="#0f172a"/>
            <rect x="28" y="40" width="3" height="10" rx="1.5" fill="#0f172a"/>
            <rect x="3" y="3" width="26" height="52" rx="6" fill="#4f46e5"/>
            <path d="M5 8 C5 5 27 5 27 8 L27 15 L5 15 Z" fill="#4338ca"/>
            <path d="M6 16 L26 16 L24 23 L8 23 Z" fill="#93c5fd"/>
            <rect x="7" y="23" width="18" height="17" rx="2" fill="#3730a3"/>
            <path d="M8 40 L24 40 L26 44 L6 44 Z" fill="#93c5fd"/>
            <rect x="5" y="3" width="5" height="2" rx="1" fill="#fef08a"/>
            <rect x="22" y="3" width="5" height="2" rx="1" fill="#fef08a"/>
            <rect x="5" y="53" width="5" height="2" rx="1" fill="#ef4444"/>
            <rect x="22" y="53" width="5" height="2" rx="1" fill="#ef4444"/>
        </svg>`,
        suv: `<svg viewBox="0 0 36 62" width="30" height="54" fill="none" xmlns="http://www.w3.org/2000/svg">
            <rect x="1" y="9" width="3.5" height="11" rx="1.5" fill="#0f172a"/>
            <rect x="31.5" y="9" width="3.5" height="11" rx="1.5" fill="#0f172a"/>
            <rect x="1" y="42" width="3.5" height="11" rx="1.5" fill="#0f172a"/>
            <rect x="31.5" y="42" width="3.5" height="11" rx="1.5" fill="#0f172a"/>
            <rect x="3.5" y="3" width="29" height="56" rx="7" fill="#7c3aed"/>
            <rect x="6" y="5" width="24" height="12" rx="3" fill="#6d28d9"/>
            <path d="M6 18 L30 18 L28 26 L8 26 Z" fill="#c4b5fd"/>
            <rect x="7" y="26" width="22" height="21" rx="2" fill="#5b21b6"/>
            <rect x="8" y="27" width="2" height="19" rx="1" fill="#3b0764"/>
            <rect x="26" y="27" width="2" height="19" rx="1" fill="#3b0764"/>
            <path d="M8 47 L28 47 L29 52 L7 52 Z" fill="#c4b5fd"/>
            <rect x="6" y="3" width="6" height="2" rx="1" fill="#fef08a"/>
            <rect x="24" y="3" width="6" height="2" rx="1" fill="#fef08a"/>
            <rect x="6" y="57" width="6" height="2" rx="1" fill="#ef4444"/>
            <rect x="24" y="57" width="6" height="2" rx="1" fill="#ef4444"/>
        </svg>`,
        ambulance: `<svg viewBox="0 0 34 60" width="28" height="52" fill="none" xmlns="http://www.w3.org/2000/svg">
            <rect x="1" y="8" width="3" height="11" rx="1.5" fill="#0f172a"/>
            <rect x="30" y="8" width="3" height="11" rx="1.5" fill="#0f172a"/>
            <rect x="1" y="41" width="3" height="11" rx="1.5" fill="#0f172a"/>
            <rect x="30" y="41" width="3" height="11" rx="1.5" fill="#0f172a"/>
            <rect x="3" y="2" width="28" height="56" rx="6" fill="#ffffff" stroke="#e2e8f0" stroke-width="1.5"/>
            <path d="M6 14 L28 14 L26 21 L8 21 Z" fill="#38bdf8"/>
            <rect x="9" y="22" width="16" height="4" rx="2" fill="#ef4444"/>
            <rect x="9" y="22" width="8" height="4" rx="2" fill="#3b82f6"/>
            <rect x="15" y="30" width="4" height="14" rx="1" fill="#dc2626"/>
            <rect x="10" y="35" width="14" height="4" rx="1" fill="#dc2626"/>
            <rect x="7" y="49" width="20" height="4" rx="1" fill="#38bdf8"/>
        </svg>`
    };

    let currentDriverHeading = 0;
    let driverTrailPoints = [];
    let trailPolyline = null;

    function calculateBearing(lat1, lon1, lat2, lon2) {
        const toRad = deg => deg * Math.PI / 180;
        const toDeg = rad => rad * 180 / Math.PI;
        const phi1 = toRad(lat1);
        const phi2 = toRad(lat2);
        const deltaLambda = toRad(lon2 - lon1);

        const y = Math.sin(deltaLambda) * Math.cos(phi2);
        const x = Math.cos(phi1) * Math.sin(phi2) - Math.sin(phi1) * Math.cos(phi2) * Math.cos(deltaLambda);
        let brng = toDeg(Math.atan2(y, x));
        return (brng + 360) % 360;
    }

    function getHaversineDistanceKm(lat1, lon1, lat2, lon2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                  Math.sin(dLon / 2) * Math.sin(dLon / 2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        return R * c;
    }

    const createTopDownDriverIcon = (vehicleType, vehicleModel, plate, etaText, headingDeg) => {
        const vType = (vehicleType || 'cab').toLowerCase();
        const svg = VEHICLE_SVGS[vType] || VEHICLE_SVGS.cab;
        const cleanPlate = plate || 'MATCHING';
        const cleanEta = etaText ? `${etaText} away` : 'Nearby';

        return L.divIcon({
            className: 'driver-topdown-div-icon',
            html: `
                <div class="driver-live-marker-wrap">
                    <div class="driver-marker-eta-badge pulse" id="marker-eta-chip">${cleanEta}</div>
                    <div class="driver-vehicle-rotator" id="marker-vehicle-rotator" style="transform: rotate(${Math.round(headingDeg)}deg);">
                        ${svg}
                    </div>
                    <div class="driver-plate-chip">${cleanPlate}</div>
                </div>
            `,
            iconSize: [90, 96],
            iconAnchor: [45, 48],
            popupAnchor: [0, -48]
        });
    };

    // -------------------------------------------------------------------------
    // Smooth Marker Animation (60fps requestAnimationFrame) + Trail Updates
    // -------------------------------------------------------------------------
    let activeAnimFrame = null;
    function animateMarkerTo(marker, newLat, newLng, newHeadingDeg, durationMs = 1400) {
        const startLatLng = marker.getLatLng();
        const startLat = startLatLng.lat;
        const startLng = startLatLng.lng;
        const deltaLat = newLat - startLat;
        const deltaLng = newLng - startLng;

        if (Math.abs(deltaLat) < 0.00001 && Math.abs(deltaLng) < 0.00001) {
            return;
        }

        // Update rotator CSS transform
        const rotator = document.getElementById('marker-vehicle-rotator');
        if (rotator) {
            rotator.style.transform = `rotate(${Math.round(newHeadingDeg)}deg)`;
        }

        if (activeAnimFrame) {
            cancelAnimationFrame(activeAnimFrame);
        }

        const startTime = performance.now();

        function step(now) {
            const elapsed = now - startTime;
            const progress = Math.min(elapsed / durationMs, 1.0);
            // Smooth ease-out cubic
            const ease = 1 - Math.pow(1 - progress, 3);

            const curLat = startLat + deltaLat * ease;
            const curLng = startLng + deltaLng * ease;

            marker.setLatLng([curLat, curLng]);

            // Append to moving trail
            if (driverTrailPoints.length === 0 || 
                Math.abs(driverTrailPoints[driverTrailPoints.length - 1][0] - curLat) > 0.00005) {
                driverTrailPoints.push([curLat, curLng]);
                if (driverTrailPoints.length > 25) {
                    driverTrailPoints.shift();
                }
                if (trailPolyline) {
                    trailPolyline.setLatLngs(driverTrailPoints);
                } else {
                    trailPolyline = L.polyline(driverTrailPoints, {
                        color: '#6366f1',
                        weight: 4,
                        opacity: 0.4,
                        lineCap: 'round'
                    }).addTo(map);
                }
            }

            if (progress < 1.0) {
                activeAnimFrame = requestAnimationFrame(step);
            }
        }

        activeAnimFrame = requestAnimationFrame(step);
    }

    // -------------------------------------------------------------------------
    // 2. Real-Time Status Polling (Every 3 Seconds)
    // -------------------------------------------------------------------------
    async function fetchRideStatus() {
        try {
            const res = await fetch(`${BASE_URL}/api/rides/status.php?id=${RIDE_ID}`);
            const data = await res.json();

            if (data.success && data.data) {
                renderRideData(data.data);
            } else if (!data.success) {
                console.error('Ride status error:', data.error);
            }
        } catch (err) {
            console.warn('Ride status polling connection issue:', err);
        }
    }

    // Initial fetch & start dynamic interval based on Demo Speed
    let demoSpeed = parseInt(localStorage.getItem('ridematch_demo_speed') || '1', 10);
    const pollMs = Math.max(750, Math.round(3000 / demoSpeed));
    fetchRideStatus();
    const pollInterval = setInterval(fetchRideStatus, pollMs);

    // -------------------------------------------------------------------------
    // 3. Render Status, Stepper, Telemetry & Voice Announcements
    // -------------------------------------------------------------------------
    function renderRideData(data) {
        const ride = data.ride;
        const driver = data.driver;
        const selectedAlloc = data.selected_allocation;
        const candidates = data.all_candidates || [];
        const events = data.events || [];
        const notifications = data.notifications || [];
        const fareBreakdown = data.fare_breakdown;

        // Check Voice Announcements on Status Change
        triggerVoiceAnnouncements(ride, driver, events);

        // Emergency Ride Banner
        const emBanner = document.getElementById('emergency-banner');
        if (emBanner) {
            if (ride.priority === 'emergency') {
                emBanner.style.display = 'flex';
                const hospEl = document.getElementById('emergency-hospital-name');
                if (hospEl) hospEl.textContent = `Destination: ${ride.drop_text}`;
            } else {
                emBanner.style.display = 'none';
            }
        }

        // Check 100m Arrival Proximity
        checkDriverArrivalProximity(driver, ride);

        // A. Update Status Badge & Stepper
        updateStatusStepper(ride.status, data.step_number, ride.vehicle_type);

        // B. Update Requested State 15s Countdown
        updateRequestedStateCard(ride, candidates, selectedAlloc, data.offer_seconds_remaining);

        // C. Update Driver Profile Card
        updateDriverCard(driver, ride);

        // Update Safety Credentials & Trip Sharing
        updateSafetyFeatures(ride, driver);
        initSafetyCheckins(ride);

        // D. Update "Why This Driver?" MCDA Breakdown Accordion
        updateAllocationAccordion(selectedAlloc, candidates, ride.vehicle_type);

        // E. Update Map Markers and Dynamic Route Lines
        updateMapTelemetry(ride, driver);

        // F. Update Events Timeline
        updateTimeline(events);

        // G. Show New Toasts for Notifications
        if (notifications.length > 0) {
            notifications.forEach(n => {
                showToast(n.message, 'info');
            });
        }

        // H. Update Completed, Cancelled & Ongoing States
        const cancelWrap = document.getElementById('cancel-action-wrap');
        const completionCard = document.getElementById('completion-card');
        const cancelledCard = document.getElementById('cancelled-state-card');
        const ongoingLockedMsg = document.getElementById('ongoing-locked-msg');

        if (ride.status === 'completed') {
            if (cancelWrap) cancelWrap.style.display = 'none';
            if (ongoingLockedMsg) ongoingLockedMsg.style.display = 'none';
            if (cancelledCard) cancelledCard.style.display = 'none';
            updateCompletedState(ride, driver, fareBreakdown);
            clearInterval(pollInterval);
        } else if (ride.status === 'cancelled') {
            if (cancelWrap) cancelWrap.style.display = 'none';
            if (completionCard) completionCard.style.display = 'none';
            if (ongoingLockedMsg) ongoingLockedMsg.style.display = 'none';
            updateCancelledState(ride);
            clearInterval(pollInterval);
        } else if (ride.status === 'ongoing') {
            if (completionCard) completionCard.style.display = 'none';
            if (cancelledCard) cancelledCard.style.display = 'none';
            if (cancelWrap) cancelWrap.style.display = 'none';
            if (ongoingLockedMsg) ongoingLockedMsg.style.display = 'block';
        } else {
            // Requested, accepted, arriving
            if (completionCard) completionCard.style.display = 'none';
            if (cancelledCard) cancelledCard.style.display = 'none';
            if (ongoingLockedMsg) ongoingLockedMsg.style.display = 'none';
            if (cancelWrap) cancelWrap.style.display = 'block';
        }
    }

    // -------------------------------------------------------------------------
    // Voice Announcement Trigger (Only speaks on actual status change)
    // -------------------------------------------------------------------------
    function triggerVoiceAnnouncements(ride, driver, events) {
        if (!window.VoiceAnnouncer) return;

        // Check for reassignment events
        events.forEach(ev => {
            if (ev.event_type === 'driver_reassigned' && !spokenReassignIds.has(ev.id)) {
                spokenReassignIds.add(ev.id);
                window.VoiceAnnouncer.speakEvent('reassignment', {});
            }
        });

        // Check for status transitions
        if (ride.status !== lastSpokenStatus) {
            const prevStatus = lastSpokenStatus;
            lastSpokenStatus = ride.status;

            // Only speak if this is not initial load of completed/cancelled ride
            if (prevStatus !== null) {
                switch (ride.status) {
                    case 'accepted':
                        window.VoiceAnnouncer.speakEvent('ride_accepted', {
                            driver_name: driver ? driver.name : 'Driver',
                            vehicle_type: ride.vehicle_type || 'cab'
                        });
                        break;
                    case 'arriving':
                        window.VoiceAnnouncer.speakEvent('driver_arriving', {
                            driver_name: driver ? driver.name : 'Driver'
                        });
                        break;
                    case 'ongoing':
                        window.VoiceAnnouncer.speakEvent('ride_started', {
                            drop_text: ride.drop_text
                        });
                        break;
                    case 'completed':
                        window.VoiceAnnouncer.speakEvent('ride_completed', {
                            fare: Math.round(parseFloat(ride.fare))
                        });
                        break;
                    case 'cancelled':
                        window.VoiceAnnouncer.speakEvent('ride_cancelled', {});
                        break;
                }
            } else {
                // Initial load: if requested, speak requested
                if (ride.status === 'requested') {
                    window.VoiceAnnouncer.speakEvent('ride_requested', {
                        vehicle_type: ride.vehicle_type || 'cab'
                    });
                }
            }
        }
    }

    // -------------------------------------------------------------------------
    // 4. Status Stepper Progress
    // -------------------------------------------------------------------------
    function updateStatusStepper(status, stepNumber, vehicleType = 'cab') {
        const statusBadge = document.getElementById('current-status-badge');
        statusBadge.className = `status-pill status-${status}`;
        statusBadge.textContent = status.toUpperCase();

        const vPill = document.getElementById('ride-vehicle-pill');
        if (vPill) {
            vPill.className = `capacity-pill badge-${vehicleType}`;
            vPill.textContent = vehicleType.toUpperCase();
        }

        const progressEl = document.getElementById('stepper-progress');

        if (status === 'cancelled') {
            progressEl.style.width = '0%';
            progressEl.style.background = 'var(--danger)';
            return;
        }

        const pct = Math.max(0, Math.min(100, (stepNumber - 1) / 4 * 100));
        progressEl.style.width = `${pct}%`;
        progressEl.style.background = 'var(--primary)';

        for (let i = 1; i <= 5; i++) {
            const stepEl = document.getElementById(`step-${i}`);
            if (i < stepNumber) {
                stepEl.className = 'step-item completed';
            } else if (i === stepNumber) {
                stepEl.className = 'step-item active';
            } else {
                stepEl.className = 'step-item';
            }
        }
    }

    // -------------------------------------------------------------------------
    // 4b. Requested State Countdown & Candidate Window
    // -------------------------------------------------------------------------
    let countdownInterval = null;
    let currentOfferSeconds = 15;

    function updateRequestedStateCard(ride, candidates, selectedAlloc, offerSecondsRemaining) {
        const reqCard = document.getElementById('requested-state-card');
        if (!reqCard) return;

        if (ride.status === 'requested') {
            reqCard.style.display = 'block';
            const vName = (ride.vehicle_type || 'cab').toUpperCase();
            const vEl = document.getElementById('requested-vehicle-name');
            if (vEl) vEl.textContent = vName;

            const countEl = document.getElementById('requested-drivers-count');
            const totalCandidates = candidates.length || 1;
            const tried = candidates.filter(c => c.status === 'rejected' || c.status === 'timeout').length + 1;
            if (countEl) countEl.textContent = `Offering candidate ${Math.min(tried, totalCandidates)} of ${totalCandidates}`;

            if (offerSecondsRemaining != null) {
                currentOfferSeconds = Math.max(1, parseInt(offerSecondsRemaining, 10));
            }

            if (!countdownInterval) {
                countdownInterval = setInterval(() => {
                    if (currentOfferSeconds > 0) {
                        currentOfferSeconds--;
                        const pct = Math.max(0, Math.min(100, (currentOfferSeconds / 15) * 100));
                        const bar = document.getElementById('offer-countdown-progress');
                        const text = document.getElementById('offer-countdown-timer');
                        if (bar) bar.style.width = `${pct}%`;
                        if (text) text.textContent = `${currentOfferSeconds}s`;
                    }
                }, 1000);
            }
        } else {
            reqCard.style.display = 'none';
            if (countdownInterval) {
                clearInterval(countdownInterval);
                countdownInterval = null;
            }
        }
    }

    // -------------------------------------------------------------------------
    // 4c. Driver 100m Arrival Proximity Alert
    // -------------------------------------------------------------------------
    let hasAlertedArrival = false;

    function checkDriverArrivalProximity(driver, ride) {
        if (hasAlertedArrival) return;
        if (ride.status !== 'accepted' && ride.status !== 'arriving') return;
        if (!driver || !driver.lat || !driver.lng) return;

        const pLat = parseFloat(ride.pickup_lat);
        const pLng = parseFloat(ride.pickup_lng);
        const dLat = parseFloat(driver.lat);
        const dLng = parseFloat(driver.lng);

        const distKm = getHaversineDistanceKm(dLat, dLng, pLat, pLng);
        if (distKm <= 0.10) { // 100 meters
            hasAlertedArrival = true;
            const banner = document.getElementById('driver-arrived-alert');
            if (banner) {
                banner.style.display = 'flex';
                const subEl = document.getElementById('driver-arrived-subtitle');
                if (subEl) subEl.textContent = `Your driver has arrived! Look for ${driver.vehicle_model} (${driver.plate}).`;
            }

            if (window.VoiceAnnouncer) {
                window.VoiceAnnouncer.speak(`Your driver has reached the pickup point. Look for ${driver.vehicle_model}, ${driver.plate}.`);
            }
            showToast(`Driver has arrived! Look for ${driver.vehicle_model} (${driver.plate})`, 'success');
        }
    }

    // -------------------------------------------------------------------------
    // 5. Driver Card Information
    // -------------------------------------------------------------------------
    function updateDriverCard(driver, ride) {
        const vType = (driver && driver.vehicle_type) ? driver.vehicle_type : (ride.vehicle_type || 'cab');
        const badgeEl = document.getElementById('driver-vehicle-badge');
        if (badgeEl) {
            badgeEl.className = `capacity-pill badge-${vType}`;
            badgeEl.textContent = vType.toUpperCase();
        }

        const btnCall = document.getElementById('btn-call-driver');
        const quickWrap = document.getElementById('driver-quick-messages-wrap');

        if (!driver) {
            document.getElementById('driver-name').textContent = 'Searching for driver...';
            document.getElementById('driver-vehicle').textContent = `RideMatch Allocator is optimizing ${vType.toUpperCase()} match`;
            document.getElementById('driver-plate').textContent = 'ALLOCATING';
            document.getElementById('driver-eta-val').textContent = '--';
            if (btnCall) btnCall.style.display = 'none';
            if (quickWrap) quickWrap.style.display = 'none';
            return;
        }

        document.getElementById('driver-name').textContent = driver.name;
        document.getElementById('driver-avatar').textContent = driver.name.charAt(0).toUpperCase();
        document.getElementById('driver-vehicle').textContent = `${driver.vehicle_model} &bull; ${driver.rides_today} rides today`;
        document.getElementById('driver-plate').textContent = driver.plate;
        document.getElementById('driver-rating').innerHTML = `<i class="fa-solid fa-star"></i> <span>${parseFloat(driver.rating).toFixed(1)}</span>`;

        const etaMin = ride.pickup_eta_min || 4;
        document.getElementById('driver-eta-val').textContent = `${etaMin}m`;

        const womenBadge = document.getElementById('driver-women-verified-badge');
        if (womenBadge) {
            womenBadge.style.display = (driver && parseInt(driver.women_verified) === 1) ? 'inline-flex' : 'none';
        }

        // Phone call button
        if (btnCall) {
            if (ride.status === 'accepted' || ride.status === 'arriving') {
                btnCall.style.display = 'inline-flex';
                btnCall.href = `tel:${driver.phone || '9876543210'}`;
                btnCall.title = `Call ${driver.name}`;
            } else {
                btnCall.style.display = 'none';
            }
        }

        // Quick message chips
        if (quickWrap) {
            if (ride.status === 'accepted' || ride.status === 'arriving') {
                quickWrap.style.display = 'block';
                initQuickMessages(driver);
            } else {
                quickWrap.style.display = 'none';
            }
        }
    }

    // -------------------------------------------------------------------------
    // Quick Messages to Driver Handler
    // -------------------------------------------------------------------------
    let quickMsgsInitialized = false;
    function initQuickMessages(driver) {
        if (quickMsgsInitialized) return;
        quickMsgsInitialized = true;

        document.querySelectorAll('.btn-quick-msg').forEach(btn => {
            btn.onclick = () => {
                const msg = btn.getAttribute('data-msg');
                const dName = driver ? driver.name : 'Driver';
                showToast(`Message sent to ${dName}: "${msg}"`, 'success');
                setTimeout(() => {
                    showToast(`${dName}: "Understood! I will be there shortly."`, 'info');
                }, 2200);
            };
        });
    }

    // -------------------------------------------------------------------------
    // Completed State, Star Rating, Tip & Receipt Modal (Section 3)
    // -------------------------------------------------------------------------
    let selectedStarRating = 5;
    let selectedTipAmount = 0;
    let ratingInitialized = false;

    function initRatingAndTip(ride, driver) {
        if (ratingInitialized) return;
        ratingInitialized = true;

        const starContainer = document.getElementById('driver-star-rating');
        const tipContainer = document.getElementById('tip-pill-group');
        const submitBtn = document.getElementById('btn-submit-rating');
        const feedbackMsg = document.getElementById('rating-feedback-msg');

        if (driver) {
            const dNameEl = document.getElementById('rating-driver-name');
            if (dNameEl) dNameEl.textContent = driver.name;
        }

        if (starContainer) {
            const stars = starContainer.querySelectorAll('i');
            const updateStarDisplay = (val) => {
                stars.forEach((s, idx) => {
                    if (idx < val) {
                        s.className = 'fa-solid fa-star active';
                    } else {
                        s.className = 'fa-regular fa-star';
                    }
                });
                if (feedbackMsg) {
                    const msgs = ['', 'Needs Improvement (1.0 ★)', 'Fair (2.0 ★)', 'Good (3.0 ★)', 'Very Good (4.0 ★)', 'Great (5.0 ★)'];
                    feedbackMsg.textContent = msgs[val] || `${val}.0 ★`;
                }
            };

            stars.forEach(s => {
                s.onmouseenter = () => updateStarDisplay(parseInt(s.getAttribute('data-rating'), 10));
                s.onmouseleave = () => updateStarDisplay(selectedStarRating);
                s.onclick = () => {
                    selectedStarRating = parseInt(s.getAttribute('data-rating'), 10);
                    updateStarDisplay(selectedStarRating);
                };
            });
        }

        if (tipContainer) {
            tipContainer.querySelectorAll('.btn-tip-pill').forEach(btn => {
                btn.onclick = () => {
                    tipContainer.querySelectorAll('.btn-tip-pill').forEach(b => b.classList.remove('selected'));
                    btn.classList.add('selected');
                    selectedTipAmount = parseFloat(btn.getAttribute('data-tip') || '0');
                };
            });
        }

        if (submitBtn) {
            submitBtn.onclick = async () => {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting...';

                try {
                    const res = await fetch(`${BASE_URL}/api/rides/rate.php`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': CSRF_TOKEN
                        },
                        body: JSON.stringify({
                            ride_id: RIDE_ID,
                            rating: selectedStarRating,
                            tip_amount: selectedTipAmount,
                            csrf_token: CSRF_TOKEN
                        })
                    });
                    const data = await res.json();
                    if (data.success) {
                        const alertEl = document.getElementById('rating-done-alert');
                        if (alertEl) alertEl.style.display = 'block';
                        submitBtn.style.display = 'none';
                        showToast('Thank you! Rating and tip successfully recorded.', 'success');
                    } else {
                        showToast(data.error || 'Failed to submit rating', 'danger');
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = '<i class="fa-solid fa-star"></i> Submit Rating &amp; Tip';
                    }
                } catch (err) {
                    showToast('Error submitting rating: ' + err.message, 'danger');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '<i class="fa-solid fa-star"></i> Submit Rating &amp; Tip';
                }
            };
        }
    }

    function initReceiptModal(ride, driver, fareBreakdown) {
        const btnReceipt = document.getElementById('btn-view-receipt-modal');
        const modal = document.getElementById('receipt-modal');
        if (!btnReceipt || !modal) return;

        btnReceipt.onclick = () => {
            const setVal = (id, val) => {
                const el = document.getElementById(id);
                if (el) el.textContent = val;
            };

            setVal('modal-receipt-id', `#${ride.id}`);
            setVal('modal-receipt-date', new Date(ride.created_at || Date.now()).toLocaleString());
            setVal('modal-receipt-vehicle', `${(ride.vehicle_type || 'cab').toUpperCase()} (${driver ? driver.vehicle_model : 'Standard'})`);
            setVal('modal-receipt-driver', driver ? `${driver.name} (${driver.plate})` : 'Assigned Driver');
            setVal('modal-receipt-pickup', ride.pickup_text);
            setVal('modal-receipt-drop', ride.drop_text);

            const bEl = document.getElementById('modal-receipt-breakdown');
            if (bEl && fareBreakdown) {
                bEl.innerHTML = `
                    <div class="fare-row"><span>Base Fare:</span><strong>₹${parseFloat(fareBreakdown.base_fare).toFixed(2)}</strong></div>
                    <div class="fare-row"><span>Distance Charge (${ride.distance_km} km):</span><strong>₹${parseFloat(fareBreakdown.distance_charge).toFixed(2)}</strong></div>
                    <div class="fare-row"><span>Time Charge (${ride.trip_eta_min} min):</span><strong>₹${parseFloat(fareBreakdown.time_charge).toFixed(2)}</strong></div>
                    ${parseFloat(fareBreakdown.surge_charge || 0) > 0 ? `<div class="fare-row"><span style="color: #dc2626;">Surge Multiplier (${ride.surge_multiplier}x):</span><strong style="color: #dc2626;">+₹${parseFloat(fareBreakdown.surge_charge).toFixed(2)}</strong></div>` : ''}
                    ${parseFloat(fareBreakdown.pool_discount || 0) > 0 ? `<div class="fare-row"><span style="color: #16a34a;">Carpool Discount (25% off):</span><strong style="color: #16a34a;">-₹${parseFloat(fareBreakdown.pool_discount).toFixed(2)}</strong></div>` : ''}
                    <div class="fare-row" style="border-top: 1.5px solid var(--slate-300); margin-top: 0.5rem; padding-top: 0.5rem; font-size: 1rem;">
                        <span>Total Fare Paid:</span><strong style="color: var(--primary);">₹${parseFloat(ride.fare).toFixed(2)}</strong>
                    </div>
                    <div style="margin-top: 0.5rem; font-size: 0.775rem; color: var(--slate-500);">
                        Payment Method: <strong>${(ride.payment_method || 'cash').toUpperCase()}</strong> (${ride.payment_status || 'paid'})
                        ${ride.payment_ref ? `<br>Transaction Reference: <code>${ride.payment_ref}</code>` : ''}
                    </div>
                `;
            }

            modal.style.display = 'flex';
        };
    }

    function updateCompletedState(ride, driver, fareBreakdown) {
        const compCard = document.getElementById('completion-card');
        if (!compCard) return;
        compCard.style.display = 'block';

        if (fareBreakdown) {
            const setVal = (id, val) => {
                const el = document.getElementById(id);
                if (el) el.textContent = val;
            };

            setVal('receipt-base-fare', `₹${parseFloat(fareBreakdown.base_fare).toFixed(2)}`);
            setVal('receipt-distance', `${ride.distance_km} km`);
            setVal('receipt-dist-fare', `₹${parseFloat(fareBreakdown.distance_charge).toFixed(2)}`);
            setVal('receipt-duration', `${ride.trip_eta_min} min`);
            setVal('receipt-time-fare', `₹${parseFloat(fareBreakdown.time_charge).toFixed(2)}`);

            const surgeRow = document.getElementById('receipt-surge-row');
            if (parseFloat(ride.surge_multiplier) > 1.0 && parseFloat(fareBreakdown.surge_charge || 0) > 0) {
                if (surgeRow) {
                    surgeRow.style.display = 'flex';
                    setVal('receipt-surge-val', `${ride.surge_multiplier}x`);
                    setVal('receipt-surge-fare', `+₹${parseFloat(fareBreakdown.surge_charge).toFixed(2)}`);
                }
            } else if (surgeRow) {
                surgeRow.style.display = 'none';
            }

            const poolRow = document.getElementById('receipt-pool-row');
            if (parseFloat(fareBreakdown.pool_discount || 0) > 0) {
                if (poolRow) {
                    poolRow.style.display = 'flex';
                    setVal('receipt-pool-fare', `-₹${parseFloat(fareBreakdown.pool_discount).toFixed(2)}`);
                }
            } else if (poolRow) {
                poolRow.style.display = 'none';
            }
        }

        const fareEl = document.getElementById('receipt-fare');
        if (fareEl) fareEl.textContent = `₹${parseFloat(ride.fare).toFixed(2)}`;

        // Payment status
        const payMethodEl = document.getElementById('receipt-pay-method');
        const payStatusEl = document.getElementById('receipt-pay-status-pill');
        const payRefWrap = document.getElementById('receipt-pay-ref-wrap');
        const payRefEl = document.getElementById('receipt-pay-ref');

        if (payMethodEl) {
            payMethodEl.textContent = (ride.payment_method === 'upi') ? 'UPI Payment (Simulated)' : 'Cash to Driver';
        }
        if (payStatusEl) {
            const isPaid = (ride.payment_status === 'paid' || ride.payment_method === 'upi');
            payStatusEl.textContent = isPaid ? 'PAID' : 'PENDING';
            payStatusEl.style.background = isPaid ? '#dcfce7' : '#fef3c7';
            payStatusEl.style.color = isPaid ? '#166534' : '#92400e';
        }
        if (payRefWrap && payRefEl) {
            if (ride.payment_ref) {
                payRefWrap.style.display = 'block';
                payRefEl.textContent = ride.payment_ref;
            } else {
                payRefWrap.style.display = 'none';
            }
        }

        // Book Again button prefill
        const btnBookAgain = document.getElementById('btn-book-again-completed');
        if (btnBookAgain) {
            btnBookAgain.href = `${BASE_URL}/passenger/book.php?pickup_lat=${ride.pickup_lat}&pickup_lng=${ride.pickup_lng}&pickup_text=${encodeURIComponent(ride.pickup_text)}&drop_lat=${ride.drop_lat}&drop_lng=${ride.drop_lng}&drop_text=${encodeURIComponent(ride.drop_text)}&vehicle_type=${ride.vehicle_type || 'cab'}`;
        }

        initRatingAndTip(ride, driver);
        initReceiptModal(ride, driver, fareBreakdown);
    }

    function updateCancelledState(ride) {
        const card = document.getElementById('cancelled-state-card');
        if (!card) return;
        card.style.display = 'block';

        const reasonEl = document.getElementById('cancelled-reason-text');
        if (reasonEl) reasonEl.textContent = ride.cancel_reason || 'This ride request has been cancelled.';

        const byEl = document.getElementById('cancelled-by-text');
        if (byEl) byEl.textContent = ride.cancelled_by ? ride.cancelled_by : 'Passenger';

        const feeEl = document.getElementById('cancellation-fee-text');
        if (feeEl) {
            const fee = parseFloat(ride.cancellation_fee || 0);
            feeEl.textContent = (fee > 0) ? `₹${fee.toFixed(2)} (Cancelled > 2 min)` : '₹0.00 (Free within 2 min)';
        }

        const btnRebook = document.getElementById('btn-rebook-cancelled');
        if (btnRebook) {
            btnRebook.href = `${BASE_URL}/passenger/book.php?pickup_lat=${ride.pickup_lat}&pickup_lng=${ride.pickup_lng}&pickup_text=${encodeURIComponent(ride.pickup_text)}&drop_lat=${ride.drop_lat}&drop_lng=${ride.drop_lng}&drop_text=${encodeURIComponent(ride.drop_text)}&vehicle_type=${ride.vehicle_type || 'cab'}`;
        }
    }

    // -------------------------------------------------------------------------
    // Safety Credentials & Live Trip Sharing
    // -------------------------------------------------------------------------
    let currentRideData = null;

    function updateSafetyFeatures(ride, driver) {
        currentRideData = ride;
        const safetyCard = document.getElementById('ride-safety-card');
        if (!safetyCard) return;

        if (ride.start_pin || parseInt(ride.women_only) === 1 || ride.share_token) {
            safetyCard.style.display = 'block';
            if (ride.start_pin) {
                const pinEl = document.getElementById('ride-start-pin');
                if (pinEl) pinEl.textContent = ride.start_pin;
            }
            if (ride.share_token) {
                const publicUrl = `${window.location.origin}${BASE_URL}/track.php?token=${ride.share_token}`;
                const shareMsg = `Tracking my RideMatch journey in Mysuru: ${publicUrl}`;
                const waBtn = document.getElementById('btn-share-whatsapp');
                const smsBtn = document.getElementById('btn-share-sms');
                const copyBtn = document.getElementById('btn-copy-track-link');
                if (waBtn) waBtn.href = `https://wa.me/?text=${encodeURIComponent(shareMsg)}`;
                if (smsBtn) smsBtn.href = `sms:?body=${encodeURIComponent(shareMsg)}`;
                if (copyBtn) {
                    copyBtn.onclick = () => {
                        navigator.clipboard.writeText(publicUrl);
                        showToast('Live tracking link copied to clipboard!', 'success');
                    };
                }
            }
        }
    }

    // -------------------------------------------------------------------------
    // Safety Check-ins (every 5 mins, or 30s in demo mode)
    // -------------------------------------------------------------------------
    let checkinIntervalId = null;
    let checkinTimeoutId = null;

    function initSafetyCheckins(ride) {
        if (checkinIntervalId) return; // already active
        currentRideData = ride;
        const hour = new Date().getHours();
        const isNight = (hour >= 20 || hour < 6);
        const isSafetyActive = (parseInt(ride.women_only) === 1 || isNight);

        if (!isSafetyActive) return;

        const demoSpeed = parseInt(localStorage.getItem('ridematch_demo_speed') || '1', 10);
        const checkinFreqMs = (demoSpeed > 1) ? 30000 : 300000;

        checkinIntervalId = setInterval(() => {
            if (currentRideData && currentRideData.status === 'ongoing') {
                window.triggerSafetyCheckinModal();
            }
        }, checkinFreqMs);
    }

    window.triggerSafetyCheckinModal = () => {
        const modal = document.getElementById('safety-checkin-modal');
        if (!modal) return;
        modal.style.display = 'flex';

        let secondsLeft = 60;
        const timerEl = document.getElementById('checkin-timer-count');
        if (timerEl) timerEl.textContent = '60';

        if (checkinTimeoutId) clearInterval(checkinTimeoutId);
        checkinTimeoutId = setInterval(() => {
            secondsLeft--;
            if (timerEl) timerEl.textContent = String(secondsLeft);
            if (secondsLeft <= 0) {
                clearInterval(checkinTimeoutId);
                modal.style.display = 'none';
                window.triggerEmergencySosFromDeviation('No response to periodic safety check-in');
            }
        }, 1000);

        const btnSafe = document.getElementById('btn-checkin-safe');
        const btnHelp = document.getElementById('btn-checkin-help');
        if (btnSafe) {
            btnSafe.onclick = () => {
                clearInterval(checkinTimeoutId);
                modal.style.display = 'none';
                showToast('Thank you for confirming your safety.', 'success');
            };
        }
        if (btnHelp) {
            btnHelp.onclick = () => {
                clearInterval(checkinTimeoutId);
                modal.style.display = 'none';
                window.triggerEmergencySosFromDeviation('Passenger requested emergency assistance');
            };
        }
    };

    window.triggerEmergencySosFromDeviation = async (reason = 'Route deviation / Safety alert') => {
        try {
            const res = await fetch(`${BASE_URL}/api/rides/emergency.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    sos_type: 'unsafe',
                    pickup_lat: (currentRideData && currentRideData.pickup_lat) ? currentRideData.pickup_lat : 12.3051,
                    pickup_lng: (currentRideData && currentRideData.pickup_lng) ? currentRideData.pickup_lng : 76.6551,
                    pickup_text: `Safety Alert Triggered (${reason})`
                })
            });
            const data = await res.json();
            if (data.success && data.data) {
                window.location.href = data.data.redirect || `${BASE_URL}/passenger/sos.php?id=${data.data.ride_id}`;
            } else {
                alert(data.error || 'Failed to trigger emergency SOS.');
            }
        } catch (e) {
            alert('Emergency dispatch error: ' + e.message);
        }
    };

    window.simulateRouteDeviation = () => {
        const banner = document.getElementById('deviation-alert-banner');
        if (banner) banner.style.display = 'flex';
        showToast('Simulated: Driver has deviated >1 km from navigation route!', 'danger');
    };

    // -------------------------------------------------------------------------
    // 6. "Why This Driver?" Accordion & Breakdown
    // -------------------------------------------------------------------------
    function updateAllocationAccordion(selectedAlloc, candidates, vehicleType) {
        if (!selectedAlloc) return;

        const totalPct = (parseFloat(selectedAlloc.total_score) * 100).toFixed(1);
        document.getElementById('score-total').textContent = `${totalPct}%`;
        document.getElementById('score-dist').textContent = `${parseFloat(selectedAlloc.distance_km).toFixed(1)} km`;
        document.getElementById('score-eta').textContent = `${parseFloat(selectedAlloc.eta_min).toFixed(0)} min`;
        document.getElementById('score-workload').textContent = `${(parseFloat(selectedAlloc.workload_score) * 100).toFixed(0)}%`;
        document.getElementById('score-acceptance').textContent = `${(parseFloat(selectedAlloc.acceptance_score) * 100).toFixed(0)}%`;
        document.getElementById('score-idle').textContent = `${(parseFloat(selectedAlloc.idle_score) * 100).toFixed(0)}%`;

        const tableWrap = document.getElementById('candidates-table-wrap');
        if (candidates.length > 0 && tableWrap.children.length === 0) {
            let html = `
                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--slate-200); color: var(--slate-500);">
                            <th style="padding: 4px;">Driver</th>
                            <th style="padding: 4px;">Type</th>
                            <th style="padding: 4px;">Dist</th>
                            <th style="padding: 4px;">ETA</th>
                            <th style="padding: 4px;">Score</th>
                            <th style="padding: 4px;">Result</th>
                        </tr>
                    </thead>
                    <tbody>
            `;
            candidates.forEach(cand => {
                const isSelected = parseInt(cand.selected) === 1;
                const score = (parseFloat(cand.total_score) * 100).toFixed(1);
                const cType = cand.vehicle_type || vehicleType || 'cab';
                html += `
                    <tr style="border-bottom: 1px solid var(--slate-100); ${isSelected ? 'background: #f0fdf4; font-weight: 700;' : ''}">
                        <td style="padding: 4px;">${cand.driver_name} (${cand.vehicle_model})</td>
                        <td style="padding: 4px; text-transform: uppercase; font-size: 0.7rem;">${cType}</td>
                        <td style="padding: 4px;">${parseFloat(cand.distance_km).toFixed(1)} km</td>
                        <td style="padding: 4px;">${parseFloat(cand.eta_min).toFixed(0)}m</td>
                        <td style="padding: 4px; color: ${isSelected ? 'var(--primary)' : 'var(--slate-600)'};">${score}%</td>
                        <td style="padding: 4px;">${isSelected ? '<span style="color: var(--success); font-weight: 700;">★ Matched</span>' : '<span style="color: var(--slate-400);">Standby</span>'}</td>
                    </tr>
                `;
            });
            html += `</tbody></table>`;
            tableWrap.innerHTML = html;
        }

        // Allocation Comparison: Nearest Driver vs Our Choice (Requirement 2)
        const compBox = document.getElementById('allocation-comparison-box');
        if (compBox && candidates.length > 0) {
            compBox.style.display = 'block';

            const ourChoice = selectedAlloc || candidates.find(c => parseInt(c.selected) === 1) || candidates[0];
            const nearestDriver = candidates.reduce((min, c) => parseFloat(c.distance_km) < parseFloat(min.distance_km) ? c : min, candidates[0]);

            const setField = (id, val) => {
                const el = document.getElementById(id);
                if (el) el.textContent = val;
            };

            setField('comp-near-name', nearestDriver.driver_name);
            setField('comp-our-name', ourChoice.driver_name);

            setField('comp-near-dist', `${parseFloat(nearestDriver.distance_km).toFixed(1)} km`);
            setField('comp-our-dist', `${parseFloat(ourChoice.distance_km).toFixed(1)} km`);

            setField('comp-near-eta', `~${parseFloat(nearestDriver.eta_min).toFixed(0)} min`);
            setField('comp-our-eta', `~${parseFloat(ourChoice.eta_min).toFixed(0)} min`);

            setField('comp-near-rides', nearestDriver.rides_today != null ? nearestDriver.rides_today : '0');
            setField('comp-our-rides', ourChoice.rides_today != null ? ourChoice.rides_today : '0');

            setField('comp-near-acc', `${parseFloat(nearestDriver.acceptance_rate || 94).toFixed(0)}%`);
            setField('comp-our-acc', `${parseFloat(ourChoice.acceptance_rate || 98).toFixed(0)}%`);

            setField('comp-near-score', `${(parseFloat(nearestDriver.total_score) * 100).toFixed(1)}%`);
            setField('comp-our-score', `${(parseFloat(ourChoice.total_score) * 100).toFixed(1)}%`);

            // One-line dynamic explanation
            const expEl = document.getElementById('comparison-explanation-text');
            if (expEl) {
                if (nearestDriver.driver_id === ourChoice.driver_id) {
                    expEl.textContent = `Optimal choice: ${ourChoice.driver_name} is the closest driver (${parseFloat(ourChoice.distance_km).toFixed(1)} km) and achieved the highest overall score across fairness, idle time, and acceptance metrics.`;
                } else {
                    const distDelta = (parseFloat(ourChoice.distance_km) - parseFloat(nearestDriver.distance_km)).toFixed(1);
                    const rideDelta = (parseInt(nearestDriver.rides_today || 0) - parseInt(ourChoice.rides_today || 0));
                    const idleDeltaMin = Math.round(Math.abs(parseFloat(ourChoice.idle_score || 0.8) - parseFloat(nearestDriver.idle_score || 0.5)) * 60);

                    let advantage = '';
                    if (rideDelta > 0) {
                        advantage = `${rideDelta} fewer rides today and ${idleDeltaMin > 0 ? idleDeltaMin + ' min more idle time' : 'higher acceptance history'}`;
                    } else {
                        advantage = 'better idle balance and higher acceptance reliability';
                    }

                    expEl.textContent = `Chose ${ourChoice.driver_name}, ${distDelta} km farther than ${nearestDriver.driver_name}, but has ${advantage}, prioritizing driver income equity.`;
                }
            }
        }
    }

    const accHeader = document.getElementById('alloc-accordion-header');
    const acc = document.getElementById('alloc-accordion');
    const accArrow = document.getElementById('accordion-arrow');

    accHeader.addEventListener('click', () => {
        acc.classList.toggle('open');
        if (acc.classList.contains('open')) {
            accArrow.className = 'fa-solid fa-chevron-up';
        } else {
            accArrow.className = 'fa-solid fa-chevron-down';
        }
    });

    // -------------------------------------------------------------------------
    // 7. Live Map Telemetry (Driver Tracking, Bearing Rotation & OSRM Routes)
    // -------------------------------------------------------------------------
    let lastRoadQuery = '';
    let roadFetchActive = false;

    async function fetchRoadRoute(fromLat, fromLng, toLat, toLng) {
        const queryKey = `${fromLat.toFixed(3)},${fromLng.toFixed(3)}->${toLat.toFixed(3)},${toLng.toFixed(3)}`;
        if (queryKey === lastRoadQuery || roadFetchActive) return;
        lastRoadQuery = queryKey;
        roadFetchActive = true;

        try {
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 2200);
            const url = `https://router.project-osrm.org/route/v1/driving/${fromLng},${fromLat};${toLng},${toLat}?overview=full&geometries=geojson`;
            const res = await fetch(url, { signal: controller.signal });
            clearTimeout(timeout);

            if (!res.ok) throw new Error('OSRM error');
            const json = await res.json();
            if (json.code === 'Ok' && json.routes && json.routes.length > 0) {
                const coords = json.routes[0].geometry.coordinates.map(c => [c[1], c[0]]);
                if (routePolyline) {
                    routePolyline.setLatLngs(coords);
                    routePolyline.setStyle({ color: '#4f46e5', weight: 5, opacity: 0.9, dashArray: null });
                } else {
                    routePolyline = L.polyline(coords, { color: '#4f46e5', weight: 5, opacity: 0.9 }).addTo(map);
                }
                return;
            }
        } catch (e) {
            // Graceful fallback to straight line
        } finally {
            roadFetchActive = false;
        }

        const fallback = [[fromLat, fromLng], [toLat, toLng]];
        if (routePolyline) {
            routePolyline.setLatLngs(fallback);
            routePolyline.setStyle({ color: '#6366f1', weight: 4, opacity: 0.75, dashArray: '6, 8' });
        } else {
            routePolyline = L.polyline(fallback, { color: '#6366f1', weight: 4, opacity: 0.75, dashArray: '6, 8' }).addTo(map);
        }
    }

    let lastDriverCoords = null;

    function updateMapTelemetry(ride, driver) {
        const pLat = parseFloat(ride.pickup_lat);
        const pLng = parseFloat(ride.pickup_lng);
        const dLat = parseFloat(ride.drop_lat);
        const dLng = parseFloat(ride.drop_lng);
        const vType = (driver && driver.vehicle_type) ? driver.vehicle_type : (ride.vehicle_type || 'cab');

        if (!pickupMarker) {
            pickupMarker = L.marker([pLat, pLng], { icon: pickupIcon }).addTo(map)
                .bindPopup(`<b>Pickup:</b> ${ride.pickup_text}`);
        }

        if (!dropMarker) {
            dropMarker = L.marker([dLat, dLng], { icon: dropIcon }).addTo(map)
                .bindPopup(`<b>Destination:</b> ${ride.drop_text}`);
        }

        if (driver && driver.lat && driver.lng) {
            const drvLat = parseFloat(driver.lat);
            const drvLng = parseFloat(driver.lng);
            const etaText = ride.pickup_eta_min ? `${ride.pickup_eta_min} min` : '3 min';

            // Calculate bearing if driver moved
            if (lastDriverCoords) {
                const distMovedKm = getHaversineDistanceKm(lastDriverCoords.lat, lastDriverCoords.lng, drvLat, drvLng);
                if (distMovedKm > 0.003) { // > 3 meters movement
                    currentDriverHeading = calculateBearing(lastDriverCoords.lat, lastDriverCoords.lng, drvLat, drvLng);
                }
            }
            lastDriverCoords = { lat: drvLat, lng: drvLng };

            if (driverMarker) {
                const etaChip = document.getElementById('marker-eta-chip');
                if (etaChip) etaChip.textContent = `${etaText} away`;
                animateMarkerTo(driverMarker, drvLat, drvLng, currentDriverHeading);
            } else {
                driverMarker = L.marker([drvLat, drvLng], {
                    icon: createTopDownDriverIcon(vType, driver.vehicle_model, driver.plate, etaText, currentDriverHeading)
                }).addTo(map).bindPopup(`<b>${driver.name}</b><br>${driver.vehicle_model} (${driver.plate})`);
            }

            if (ride.status === 'ongoing') {
                fetchRoadRoute(drvLat, drvLng, dLat, dLng);
                map.fitBounds(L.latLngBounds([[drvLat, drvLng], [dLat, dLng]]), { padding: [55, 55] });
            } else {
                fetchRoadRoute(drvLat, drvLng, pLat, pLng);
                map.fitBounds(L.latLngBounds([[drvLat, drvLng], [pLat, pLng]]), { padding: [55, 55] });
            }
        } else {
            map.fitBounds(L.latLngBounds([[pLat, pLng], [dLat, dLng]]), { padding: [50, 50] });
        }
    }

    // -------------------------------------------------------------------------
    // 8. Event Timeline Rendering
    // -------------------------------------------------------------------------
    function updateTimeline(events) {
        if (events.length === previousEventsCount) return;
        previousEventsCount = events.length;

        const container = document.getElementById('events-timeline');
        container.innerHTML = '';

        events.forEach((ev, idx) => {
            const isLatest = (idx === events.length - 1);
            const isReassign = (ev.event_type === 'driver_reassigned' || ev.event_type === 'allocation_failed');

            const item = document.createElement('div');
            item.className = 'timeline-item';

            const dotClass = isLatest ? 'timeline-dot highlight' : 'timeline-dot';
            const dotColor = isReassign ? 'border-color: var(--danger); background: var(--danger-light);' : '';

            const date = new Date(ev.created_at);
            const timeStr = date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });

            item.innerHTML = `
                <div class="${dotClass}" style="${dotColor}"></div>
                <div class="timeline-time">${timeStr} &bull; <strong style="text-transform: capitalize;">${ev.event_type.replace('_', ' ')}</strong></div>
                <div class="timeline-text" style="${isReassign ? 'color: var(--danger); font-weight: 700;' : ''}">${ev.message}</div>
            `;
            container.appendChild(item);
        });
    }

    // -------------------------------------------------------------------------
    // 9. Cancel Ride Handler
    // -------------------------------------------------------------------------
    const btnCancel = document.getElementById('btn-cancel-ride');
    btnCancel.addEventListener('click', async () => {
        if (!confirm('Are you sure you want to cancel this ride?')) {
            return;
        }

        btnCancel.disabled = true;
        btnCancel.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Cancelling...';

        try {
            const res = await fetch(`${BASE_URL}/api/rides/cancel.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN
                },
                body: JSON.stringify({
                    ride_id: RIDE_ID,
                    reason: 'Passenger requested cancellation',
                    csrf_token: CSRF_TOKEN
                })
            });

            const data = await res.json();
            if (data.success) {
                showToast('Ride has been cancelled.', 'warning');
                fetchRideStatus();
            } else {
                showToast(data.error || 'Failed to cancel ride.', 'danger');
                btnCancel.disabled = false;
                btnCancel.innerHTML = '<i class="fa-solid fa-ban"></i> Cancel Ride Request';
            }
        } catch (e) {
            showToast('Network error while cancelling: ' + e.message, 'danger');
            btnCancel.disabled = false;
        }
    });

    // -------------------------------------------------------------------------
    // 9b. Share Live Emergency Location (Simulated SMS/WhatsApp message)
    // -------------------------------------------------------------------------
    const btnShareLocation = document.getElementById('btn-share-location');
    if (btnShareLocation) {
        btnShareLocation.addEventListener('click', () => {
            const currentUrl = window.location.href;
            const dropPlaceEl = document.getElementById('emergency-hospital-name');
            const dropPlace = dropPlaceEl ? dropPlaceEl.textContent.replace('Destination: ', '') : 'Hospital';
            const driverName = document.getElementById('driver-name').textContent;
            const plate = document.getElementById('driver-plate').textContent;

            const text = `EMERGENCY ALERT: I am heading to ${dropPlace} via RideMatch Emergency Cab (${driverName}, ${plate}). Track my live journey: ${currentUrl}`;

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(() => {
                    showToast('Live emergency message copied to clipboard!', 'success');
                }).catch(() => {
                    prompt('Copy emergency message:', text);
                });
            } else {
                prompt('Copy emergency message:', text);
            }
        });
    }

    // -------------------------------------------------------------------------
    // 10. Dev Simulation Action Trigger
    // -------------------------------------------------------------------------
    window.simulateAction = async (action) => {
        let pinQuery = '';
        if ((action === 'start' || action === 'ongoing') && currentRideData && currentRideData.start_pin) {
            const entered = prompt(`Driver App Verification:\nEnter passenger's 4-digit Ride PIN to start ride\n(Correct PIN for testing: ${currentRideData.start_pin}):`, currentRideData.start_pin);
            if (entered === null) return; // user cancelled prompt
            pinQuery = `&pin=${encodeURIComponent(entered.trim())}`;
        }

        showToast(`Triggering driver simulation: ${action}...`, 'info');

        try {
            const res = await fetch(`${BASE_URL}/api/dev/simulate_driver_response.php?ride_id=${RIDE_ID}&action=${encodeURIComponent(action)}${pinQuery}`);
            const data = await res.json();

            if (data.success) {
                showToast(`Simulation Success: ${data.data.message}`, 'success');
                fetchRideStatus();
            } else {
                showToast(`Simulation Error: ${data.error}`, 'danger');
                alert(`Driver App Action Error:\n${data.error}`);
            }
        } catch (err) {
            showToast('Simulation request error: ' + err.message, 'danger');
        }
    };

    // -------------------------------------------------------------------------
    // 11. Toast Notifications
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
});
