/**
 * RideMatch - Live SOS Emergency Tracking JavaScript
 * Leaflet map, responder telemetry, siren Web Audio synthesizer, mobile vibration & stepper
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Initialize Map
    const map = L.map('sos-map').setView(PICKUP_COORDS, 14);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    // Pickup Marker
    const pickupMarker = L.marker(PICKUP_COORDS, {
        icon: L.divIcon({
            className: 'custom-pin-pickup-wrap',
            html: '<div class="custom-pin-pickup" style="background:#10b981;"><i class="fa-solid fa-person" style="transform: rotate(45deg); font-size:14px;"></i></div>',
            iconSize: [32, 32],
            iconAnchor: [16, 32]
        })
    }).addTo(map).bindPopup('Emergency Pickup Point');

    // Safe Haven / Hospital Destination Marker
    const dropMarker = L.marker(DROP_COORDS, {
        icon: L.divIcon({
            className: 'custom-pin-dropoff-wrap',
            html: '<div class="custom-pin-dropoff" style="background:#dc2626;"><i class="fa-solid fa-hospital" style="transform: rotate(45deg); font-size:14px;"></i></div>',
            iconSize: [32, 32],
            iconAnchor: [16, 32]
        })
    }).addTo(map).bindPopup('Target Safe Place / Hospital');

    // Bounds fitting
    const bounds = L.latLngBounds([PICKUP_COORDS, DROP_COORDS]);
    map.fitBounds(bounds, { padding: [60, 60], maxZoom: 16 });

    // Vehicle Marker
    let driverMarker = null;
    const isAmbulance = (VEHICLE_TYPE === 'ambulance');
    const vehicleIconHtml = isAmbulance
        ? '<div class="custom-driver-marker" style="background:#dc2626; box-shadow: 0 0 12px rgba(220,38,38,0.7);"><i class="fa-solid fa-truck-medical" style="color:white; font-size:16px;"></i></div>'
        : '<div class="custom-driver-marker" style="background:#4f46e5;"><i class="fa-solid fa-car" style="color:white; font-size:15px;"></i></div>';

    const driverIcon = L.divIcon({
        className: 'vehicle-marker-wrap',
        html: vehicleIconHtml,
        iconSize: [36, 36],
        iconAnchor: [18, 18]
    });

    // 2. Web Audio Emergency Siren Synthesizer
    let audioCtx = null;
    let sirenOsc = null;
    let sirenGain = null;
    let sirenInterval = null;
    let isSirenMuted = false;

    function startSiren() {
        if (isSirenMuted) return;
        try {
            const AudioContext = window.AudioContext || window.webkitAudioContext;
            if (!AudioContext) return;
            if (!audioCtx) audioCtx = new AudioContext();
            if (audioCtx.state === 'suspended') audioCtx.resume();

            sirenOsc = audioCtx.createOscillator();
            sirenGain = audioCtx.createGain();

            sirenOsc.type = 'sawtooth';
            sirenGain.gain.setValueAtTime(0.08, audioCtx.currentTime); // Gentle volume

            sirenOsc.connect(sirenGain);
            sirenGain.connect(audioCtx.destination);
            sirenOsc.start();

            // European two-tone emergency siren: 960Hz and 770Hz
            let high = true;
            sirenInterval = setInterval(() => {
                if (!sirenOsc || isSirenMuted) return;
                try {
                    sirenOsc.frequency.setValueAtTime(high ? 960 : 770, audioCtx.currentTime);
                    high = !high;
                } catch (e) {}
            }, 600);
        } catch (e) {
            console.warn('Web Audio siren init issue:', e);
        }
    }

    function stopSiren() {
        if (sirenInterval) {
            clearInterval(sirenInterval);
            sirenInterval = null;
        }
        if (sirenOsc) {
            try {
                sirenOsc.stop();
                sirenOsc.disconnect();
            } catch (e) {}
            sirenOsc = null;
        }
    }

    // Toggle Siren
    const btnToggleSiren = document.getElementById('btn-toggle-siren');
    const sirenIcon = document.getElementById('siren-icon');
    const sirenText = document.getElementById('siren-text');

    if (btnToggleSiren) {
        btnToggleSiren.addEventListener('click', () => {
            isSirenMuted = !isSirenMuted;
            if (isSirenMuted) {
                stopSiren();
                sirenIcon.className = 'fa-solid fa-volume-xmark';
                sirenText.textContent = 'Siren OFF';
                btnToggleSiren.style.opacity = '0.7';
            } else {
                startSiren();
                sirenIcon.className = 'fa-solid fa-volume-high';
                sirenText.textContent = 'Siren ON';
                btnToggleSiren.style.opacity = '1';
            }
        });
    }

    // Mobile Vibration
    if (navigator.vibrate) {
        navigator.vibrate([200, 100, 200, 100, 400]);
    }

    // Spoken Emergency Announcement
    if (window.VoiceAnnouncer) {
        window.VoiceAnnouncer.speak('SOS activated. Help is on the way.');
    } else {
        const u = new SpeechSynthesisUtterance('SOS activated. Help is on the way.');
        window.speechSynthesis.speak(u);
    }

    // Start audio siren after user interaction or load
    startSiren();
    // Auto silence siren after 15 seconds to avoid annoyance
    setTimeout(() => {
        if (!isSirenMuted) {
            stopSiren();
            if (sirenText) sirenText.textContent = 'Siren Muted';
            if (sirenIcon) sirenIcon.className = 'fa-solid fa-volume-xmark';
            isSirenMuted = true;
        }
    }, 15000);

    // 3. Simulated Responder Call Modal
    const btnSimCall = document.getElementById('btn-simulated-call');
    const simCallModal = document.getElementById('sim-call-modal');
    const btnCloseSimCall = document.getElementById('btn-close-sim-call');

    if (btnSimCall && simCallModal) {
        btnSimCall.addEventListener('click', () => {
            simCallModal.style.display = 'flex';
        });
    }
    if (btnCloseSimCall && simCallModal) {
        btnCloseSimCall.addEventListener('click', () => {
            simCallModal.style.display = 'none';
        });
    }

    // 4. "I'm safe, Cancel SOS" Button
    const btnCancelSos = document.getElementById('btn-cancel-sos');
    if (btnCancelSos) {
        btnCancelSos.addEventListener('click', async () => {
            if (!confirm('Are you sure you are safe and want to cancel this emergency SOS dispatch?')) {
                return;
            }

            btnCancelSos.disabled = true;
            btnCancelSos.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Cancelling SOS...';
            stopSiren();

            try {
                const res = await fetch(`${BASE_URL}/api/rides/cancel.php`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': CSRF_TOKEN
                    },
                    body: JSON.stringify({
                        ride_id: RIDE_ID,
                        reason: 'Passenger marked self as safe (SOS cancelled)',
                        csrf_token: CSRF_TOKEN
                    })
                });
                const data = await res.json();
                if (data.success) {
                    alert('SOS has been safely cancelled. Returning to booking home.');
                    window.location.href = `${BASE_URL}/passenger/book.php`;
                } else {
                    alert(data.error || 'Failed to cancel SOS.');
                    btnCancelSos.disabled = false;
                    btnCancelSos.innerHTML = '<i class="fa-solid fa-shield-check"></i> I\'m Safe, Cancel SOS';
                }
            } catch (err) {
                alert('Network error while cancelling SOS: ' + err.message);
                btnCancelSos.disabled = false;
                btnCancelSos.innerHTML = '<i class="fa-solid fa-shield-check"></i> I\'m Safe, Cancel SOS';
            }
        });
    }

    // 5. Timeline Stepper Updater
    function updateEmergencyStepper(status) {
        const step1 = document.getElementById('step-1');
        const step2 = document.getElementById('step-2');
        const step3 = document.getElementById('step-3');
        const step4 = document.getElementById('step-4');
        const step5 = document.getElementById('step-5');
        const step6 = document.getElementById('step-6');

        // Reset
        [step3, step4, step5, step6].forEach(s => {
            s.className = 'emergency-step';
        });

        if (status === 'requested') {
            step3.className = 'emergency-step active';
            step3.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
        } else if (status === 'accepted') {
            step3.className = 'emergency-step done';
            step3.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-check"></i>';

            step4.className = 'emergency-step active';
            step4.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-truck-fast"></i>';
        } else if (status === 'arriving') {
            step3.className = 'emergency-step done';
            step3.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-check"></i>';
            step4.className = 'emergency-step done';
            step4.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-check"></i>';

            step5.className = 'emergency-step active';
            step5.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-location-dot"></i>';
        } else if (status === 'ongoing') {
            step3.className = 'emergency-step done';
            step3.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-check"></i>';
            step4.className = 'emergency-step done';
            step4.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-check"></i>';
            step5.className = 'emergency-step done';
            step5.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-check"></i>';

            step6.className = 'emergency-step active';
            step6.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-hospital"></i>';
        } else if (status === 'completed') {
            [step3, step4, step5, step6].forEach(s => {
                s.className = 'emergency-step done';
                s.querySelector('.step-circle').innerHTML = '<i class="fa-solid fa-check"></i>';
            });
            stopSiren();
        }
    }

    // 6. Live Telemetry Polling (every 3 seconds)
    async function pollEmergencyStatus() {
        try {
            const res = await fetch(`${BASE_URL}/api/rides/status.php?id=${RIDE_ID}`);
            const data = await res.json();
            if (data.success && data.data) {
                const r = data.data.ride;
                const d = data.data.driver;

                // Update Stepper
                updateEmergencyStepper(r.status);

                // Update Countdown
                const countdown = document.getElementById('sos-eta-countdown');
                if (countdown) {
                    if (r.status === 'completed') {
                        countdown.textContent = 'Safely Arrived';
                    } else if (r.status === 'arriving') {
                        countdown.textContent = 'Arrived at Pickup!';
                    } else {
                        countdown.textContent = `~${r.pickup_eta_min} mins`;
                    }
                }

                // Update Driver Card details if reassigned or loaded
                if (d) {
                    const rName = document.getElementById('responder-name');
                    const rVehicle = document.getElementById('responder-vehicle');
                    const rPlate = document.getElementById('responder-plate');
                    if (rName) rName.textContent = d.name;
                    if (rVehicle) rVehicle.textContent = d.vehicle_model;
                    if (rPlate) rPlate.textContent = d.plate;

                    // Place or move driver marker
                    if (d.lat && d.lng) {
                        const driverLatLng = [parseFloat(d.lat), parseFloat(d.lng)];
                        if (!driverMarker) {
                            driverMarker = L.marker(driverLatLng, { icon: driverIcon }).addTo(map).bindPopup('Emergency Responder');
                        } else {
                            driverMarker.setLatLng(driverLatLng);
                        }
                    }
                }
            }
        } catch (e) {
            console.warn('Emergency telemetry poll error:', e);
        }
    }

    pollEmergencyStatus();
    setInterval(pollEmergencyStatus, 3000);
});
