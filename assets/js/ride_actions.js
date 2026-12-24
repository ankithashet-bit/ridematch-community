/**
 * RideMatch - Shared Client-Side RideActions Module
 * Bridges the Booking Page, Live Ride Tracker, and Chatbot Assistant
 * so that state updates (pickup, dropoff, vehicle, options, payment, booking)
 * are always synchronized and visible across the UI in real time.
 */

(function () {
    'use strict';

    const listeners = [];

    const state = {
        pickup: null,          // { lat, lng, name }
        destination: null,     // { lat, lng, name }
        vehicle_type: 'cab',   // 'bike' | 'auto' | 'cab' | 'suv'
        is_pooled: false,
        women_only: false,
        safety_mode: false,
        payment_method: 'Cash',// 'Cash' | 'UPI'
        payment_status: 'pending', // 'pending' | 'paid'
        payment_ref: null,
        fare_estimate: null,
        active_ride_id: null
    };

    function notifyStateChange(changedKey) {
        listeners.forEach(fn => {
            try { fn(state, changedKey); } catch (e) { console.error('RideActions listener error:', e); }
        });
    }

    const RideActions = {
        getState: function () {
            return { ...state };
        },

        subscribe: function (fn) {
            if (typeof fn === 'function') listeners.push(fn);
        },

        setPickup: function (lat, lng, name, triggerRoute = true) {
            state.pickup = { lat: parseFloat(lat), lng: parseFloat(lng), name: name || 'Selected Location' };
            
            // Sync with page DOM if on booking page
            const latInput = document.getElementById('pickup_lat');
            const lngInput = document.getElementById('pickup_lng');
            const textInput = document.getElementById('pickup_text');
            if (latInput) latInput.value = state.pickup.lat;
            if (lngInput) lngInput.value = state.pickup.lng;
            if (textInput) textInput.value = state.pickup.name;

            // Call window handler in book.js if available
            if (typeof window.applyPickupFromExternal === 'function') {
                window.applyPickupFromExternal(state.pickup.lat, state.pickup.lng, state.pickup.name, triggerRoute);
            }

            notifyStateChange('pickup');
            return state.pickup;
        },

        setDestination: function (lat, lng, name, triggerRoute = true) {
            state.destination = { lat: parseFloat(lat), lng: parseFloat(lng), name: name || 'Selected Destination' };
            
            // Sync with page DOM
            const latInput = document.getElementById('drop_lat');
            const lngInput = document.getElementById('drop_lng');
            const textInput = document.getElementById('drop_text');
            if (latInput) latInput.value = state.destination.lat;
            if (lngInput) lngInput.value = state.destination.lng;
            if (textInput) textInput.value = state.destination.name;

            // Call window handler in book.js if available
            if (typeof window.applyDestinationFromExternal === 'function') {
                window.applyDestinationFromExternal(state.destination.lat, state.destination.lng, state.destination.name, triggerRoute);
            }

            notifyStateChange('destination');
            return state.destination;
        },

        setVehicle: function (vType) {
            vType = (vType || 'cab').toLowerCase();
            if (!['bike', 'auto', 'cab', 'suv'].includes(vType)) vType = 'cab';
            state.vehicle_type = vType;

            const vInput = document.getElementById('selected_vehicle_type');
            if (vInput) vInput.value = vType;

            // Highlight card on page
            const cards = document.querySelectorAll('.vehicle-option-card');
            cards.forEach(card => {
                if (card.dataset.type === vType) {
                    card.classList.add('selected');
                } else {
                    card.classList.remove('selected');
                }
            });

            // Trigger fare update if callback exists
            if (typeof window.onVehicleSelected === 'function') {
                window.onVehicleSelected(vType);
            }

            notifyStateChange('vehicle_type');
            return state.vehicle_type;
        },

        setOptions: function (options = {}) {
            if (typeof options.is_pooled === 'boolean') {
                state.is_pooled = options.is_pooled;
                const poolChk = document.getElementById('is_pooled');
                if (poolChk) {
                    poolChk.checked = state.is_pooled;
                    poolChk.dispatchEvent(new Event('change'));
                }
            }
            if (typeof options.women_only === 'boolean') {
                state.women_only = options.women_only;
                const womenChk = document.getElementById('women_only');
                if (womenChk) {
                    womenChk.checked = state.women_only;
                    womenChk.dispatchEvent(new Event('change'));
                }
            }
            if (typeof options.safety_mode === 'boolean') {
                state.safety_mode = options.safety_mode;
                const safetyChk = document.getElementById('safety_mode');
                if (safetyChk) {
                    safetyChk.checked = state.safety_mode;
                    safetyChk.dispatchEvent(new Event('change'));
                }
            }
            notifyStateChange('options');
        },

        setPayment: function (method, status = 'pending', ref = null) {
            state.payment_method = (method === 'UPI' || method === 'upi') ? 'UPI' : 'Cash';
            state.payment_status = status;
            state.payment_ref = ref;
            notifyStateChange('payment');
        },

        setFareEstimate: function (fareData) {
            state.fare_estimate = fareData;
            notifyStateChange('fare_estimate');
        },

        requestRide: async function (overrides = {}) {
            const baseUrl = typeof BASE_URL !== 'undefined' ? BASE_URL : '';
            const csrf = document.getElementById('csrf_token')?.value || (typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : '');

            const p = state.pickup;
            const d = state.destination;

            if (!p || !d) {
                throw new Error('Pickup and destination must be set before booking.');
            }

            const payload = {
                pickup_lat: p.lat,
                pickup_lng: p.lng,
                pickup_text: p.name,
                drop_lat: d.lat,
                drop_lng: d.lng,
                drop_text: d.name,
                vehicle_type: overrides.vehicle_type || state.vehicle_type,
                is_pooled: overrides.is_pooled !== undefined ? overrides.is_pooled : state.is_pooled,
                women_only: overrides.women_only !== undefined ? overrides.women_only : state.women_only,
                safety_mode: overrides.safety_mode !== undefined ? overrides.safety_mode : state.safety_mode,
                payment_method: overrides.payment_method || state.payment_method,
                payment_status: overrides.payment_status || state.payment_status,
                payment_ref: overrides.payment_ref || state.payment_ref,
                csrf_token: csrf
            };

            const resp = await fetch(`${baseUrl}/api/rides/request.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify(payload)
            });

            const data = await resp.json();
            if (!data.success) {
                throw new Error(data.error || 'Failed to request ride.');
            }

            state.active_ride_id = data.data.ride_id;
            notifyStateChange('active_ride_id');
            return data.data;
        },

        cancelRide: async function (rideId, reason = 'Changed my plans') {
            const baseUrl = typeof BASE_URL !== 'undefined' ? BASE_URL : '';
            const csrf = document.getElementById('csrf_token')?.value || (typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : '');
            
            const rId = rideId || state.active_ride_id;
            if (!rId) throw new Error('No active ride to cancel.');

            const resp = await fetch(`${baseUrl}/api/rides/cancel.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({
                    ride_id: rId,
                    reason: reason,
                    csrf_token: csrf
                })
            });

            const data = await resp.json();
            if (!data.success) {
                throw new Error(data.error || 'Failed to cancel ride.');
            }

            state.active_ride_id = null;
            notifyStateChange('ride_cancelled');
            return data.data || data;
        },

        rateDriver: async function (rideId, rating, tip = 0) {
            const baseUrl = typeof BASE_URL !== 'undefined' ? BASE_URL : '';
            const csrf = document.getElementById('csrf_token')?.value || (typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : '');
            
            const resp = await fetch(`${baseUrl}/api/rides/rate.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({
                    ride_id: rideId,
                    rating: parseInt(rating),
                    tip: parseFloat(tip) || 0,
                    csrf_token: csrf
                })
            });

            const data = await resp.json();
            if (!data.success) {
                throw new Error(data.error || 'Failed to submit rating.');
            }
            return data.data || data;
        }
    };

    window.RideActions = RideActions;
})();
