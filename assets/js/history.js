/**
 * RideMatch - Passenger Ride History JavaScript
 * Filtering, Modal Details & Audit Timeline
 */

document.addEventListener('DOMContentLoaded', () => {
    let ridesData = [];

    const tableBody = document.getElementById('history-table-body');
    const filterStatus = document.getElementById('filter-status');
    const modal = document.getElementById('ride-modal');
    const modalClose = document.getElementById('modal-close');

    // -------------------------------------------------------------------------
    // 1. Fetch History from API
    // -------------------------------------------------------------------------
    async function loadHistory(status = '') {
        tableBody.innerHTML = `
            <tr>
                <td colspan="9" style="text-align: center; padding: 2rem; color: var(--slate-500);">
                    <i class="fa-solid fa-spinner fa-spin" style="margin-right: 0.5rem;"></i> Loading ride history...
                </td>
            </tr>
        `;

        try {
            const url = `${BASE_URL}/api/rides/history.php?status=${encodeURIComponent(status)}`;
            const res = await fetch(url);
            const json = await res.json();

            if (json.success && json.data) {
                ridesData = json.data.rides || [];
                renderTable(ridesData);
            } else {
                tableBody.innerHTML = `<tr><td colspan="9" style="text-align: center; color: var(--danger); padding: 1.5rem;">Failed to load history: ${json.error}</td></tr>`;
            }
        } catch (err) {
            tableBody.innerHTML = `<tr><td colspan="9" style="text-align: center; color: var(--danger); padding: 1.5rem;">Network error: ${err.message}</td></tr>`;
        }
    }

    // -------------------------------------------------------------------------
    // 2. Render Table
    // -------------------------------------------------------------------------
    function renderTable(rides) {
        if (!rides || rides.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="9" style="text-align: center; padding: 2.5rem; color: var(--slate-400);">
                        <i class="fa-solid fa-car" style="font-size: 2rem; margin-bottom: 0.5rem; display: block;"></i>
                        No rides found matching the selected filter.
                    </td>
                </tr>
            `;
            return;
        }

        let html = '';
        rides.forEach(ride => {
            const date = new Date(ride.created_at);
            const dateStr = date.toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' });
            const timeStr = date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

            const fareAmt = parseFloat(ride.fare).toFixed(2);
            const surge = parseFloat(ride.surge_multiplier).toFixed(2);
            const isPooled = parseInt(ride.is_pooled) === 1;
            const isEmergency = (ride.priority === 'emergency');
            const isWomenOnly = (parseInt(ride.women_only) === 1);
            const vType = (ride.vehicle_type || 'cab').toLowerCase();

            const driverText = ride.driver_name 
                ? `<strong>${ride.driver_name}</strong><br><span style="font-size: 0.75rem; color: var(--slate-500);">${ride.vehicle_model}</span>`
                : '<span style="color: var(--slate-400);">Not assigned</span>';

            let typeBadges = `<span class="capacity-pill badge-${vType}" style="font-weight: 700; text-transform: uppercase;">${vType}</span>`;
            if (isEmergency) {
                typeBadges += `<br><span class="emergency-badge" style="background:#dc2626; color:white; font-size:0.65rem; padding:0.1rem 0.4rem; border-radius:4px; font-weight:800; display:inline-block; margin-top:2px;"><i class="fa-solid fa-triangle-exclamation"></i> SOS</span>`;
            }
            if (isWomenOnly) {
                typeBadges += `<br><span class="capacity-pill" style="background:#fce7f3; color:#9d174d; font-size:0.65rem; padding:0.1rem 0.4rem; border-radius:4px; font-weight:800; display:inline-block; margin-top:2px;"><i class="fa-solid fa-venus"></i> Women</span>`;
            }

            html += `
                <tr>
                    <td>
                        <strong style="color: var(--slate-900);">#${ride.id}</strong><br>
                        <span style="font-size: 0.75rem; color: var(--slate-500);">${dateStr} ${timeStr}</span>
                    </td>
                    <td>
                        ${typeBadges}
                    </td>
                    <td>
                        <span title="${ride.pickup_text}" style="max-width: 160px; display: inline-block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                            <i class="fa-solid fa-circle-dot" style="color: var(--success); font-size: 0.75rem;"></i> ${ride.pickup_text}
                        </span>
                    </td>
                    <td>
                        <span title="${ride.drop_text}" style="max-width: 160px; display: inline-block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                            <i class="fa-solid fa-flag-checkered" style="color: var(--danger); font-size: 0.75rem;"></i> ${ride.drop_text}
                        </span>
                    </td>
                    <td>${parseFloat(ride.distance_km).toFixed(1)} km</td>
                    <td>
                        <strong style="color: var(--slate-900);">₹${fareAmt}</strong>
                        ${isPooled ? '<br><span style="font-size: 0.7rem; color: var(--success); font-weight: 700;">POOL (25% off)</span>' : ''}
                    </td>
                    <td>
                        ${surge > 1.0 ? `<span class="surge-badge" style="font-size: 0.7rem;"><i class="fa-solid fa-bolt"></i> ${surge}x</span>` : '<span style="color: var(--slate-400); font-size: 0.8rem;">1.0x</span>'}
                    </td>
                    <td>
                        <span class="status-pill status-${ride.status}">${ride.status}</span>
                    </td>
                    <td>${driverText}</td>
                    <td>
                        <button type="button" class="btn btn-secondary" style="padding: 0.35rem 0.7rem; font-size: 0.8rem; width: auto;" onclick="openRideModal(${ride.id})">
                            <i class="fa-solid fa-eye"></i> Details
                        </button>
                    </td>
                </tr>
            `;
        });

        tableBody.innerHTML = html;
    }

    // -------------------------------------------------------------------------
    // 3. Filter Change Listener
    // -------------------------------------------------------------------------
    filterStatus.addEventListener('change', () => {
        loadHistory(filterStatus.value);
    });

    // -------------------------------------------------------------------------
    // 4. Modal Details & Timeline Loading
    // -------------------------------------------------------------------------
    window.openRideModal = async (rideId) => {
        const ride = ridesData.find(r => parseInt(r.id) === rideId);
        if (!ride) return;

        document.getElementById('modal-title').textContent = `Ride #${ride.id}`;
        document.getElementById('modal-date').textContent = new Date(ride.created_at).toLocaleString();
        document.getElementById('modal-pickup').textContent = ride.pickup_text;
        document.getElementById('modal-drop').textContent = ride.drop_text;
        document.getElementById('modal-distance').textContent = `${parseFloat(ride.distance_km).toFixed(2)} km`;
        document.getElementById('modal-surge').textContent = `${parseFloat(ride.surge_multiplier).toFixed(2)}x`;
        document.getElementById('modal-pool').textContent = (parseInt(ride.is_pooled) === 1) ? 'Yes (25% Sharing Discount)' : 'No (Solo Trip)';
        document.getElementById('modal-fare').textContent = `₹${parseFloat(ride.fare).toFixed(2)}`;
        const modalVehicle = document.getElementById('modal-vehicle');
        if (modalVehicle) {
            modalVehicle.textContent = (ride.vehicle_type || 'cab').toUpperCase();
        }

        // Driver Box
        const driverBox = document.getElementById('modal-driver-box');
        if (ride.driver_name) {
            driverBox.style.display = 'block';
            document.getElementById('modal-driver-name').textContent = ride.driver_name;
            document.getElementById('modal-driver-vehicle').textContent = `${ride.vehicle_model} &bull; ★ ${ride.driver_rating || '5.0'}`;
            document.getElementById('modal-driver-plate').textContent = ride.plate || 'KA-09';
        } else {
            driverBox.style.display = 'none';
        }

        // Fetch Timeline Events
        const timelineEl = document.getElementById('modal-timeline');
        timelineEl.innerHTML = '<div style="color: var(--slate-400); font-size: 0.8rem;"><i class="fa-solid fa-spinner fa-spin"></i> Loading timeline...</div>';

        modal.classList.add('open');

        try {
            const res = await fetch(`${BASE_URL}/api/rides/status.php?id=${ride.id}`);
            const data = await res.json();

            if (data.success && data.data && data.data.events) {
                const events = data.data.events;
                if (events.length === 0) {
                    timelineEl.innerHTML = '<div style="font-size: 0.8rem; color: var(--slate-400);">No audit events recorded.</div>';
                } else {
                    let tHtml = '';
                    events.forEach(ev => {
                        const date = new Date(ev.created_at);
                        const time = date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                        tHtml += `
                            <div class="timeline-item">
                                <div class="timeline-dot"></div>
                                <div class="timeline-time">${time} &bull; <strong>${ev.event_type.replace('_', ' ').toUpperCase()}</strong></div>
                                <div class="timeline-text">${ev.message}</div>
                            </div>
                        `;
                    });
                    timelineEl.innerHTML = tHtml;
                }
            } else {
                timelineEl.innerHTML = '<div style="font-size: 0.8rem; color: var(--slate-400);">Could not load timeline events.</div>';
            }
        } catch (e) {
            timelineEl.innerHTML = `<div style="font-size: 0.8rem; color: var(--danger);">Error loading events: ${e.message}</div>`;
        }
    };

    modalClose.addEventListener('click', () => {
        modal.classList.remove('open');
    });

    modal.addEventListener('click', (e) => {
        if (e.target === modal) {
            modal.classList.remove('open');
        }
    });

    // Initial load
    loadHistory();
});
