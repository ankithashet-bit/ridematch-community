/**
 * RideMatch - Driver Ride History & Earnings Analytics Controller
 * Handles:
 * - History table filtering (date preset & status)
 * - Chart.js daily earnings bar chart rendering
 * - Ride detail modal with complete fare breakdown and event timeline
 */

document.addEventListener('DOMContentLoaded', () => {
    let earningsChartInstance = null;

    // -------------------------------------------------------------------------
    // 1. Chart.js Daily Earnings Bar Chart
    // -------------------------------------------------------------------------
    function renderEarningsChart(chartData) {
        const ctx = document.getElementById('earnings-chart');
        if (!ctx) return;

        const labels = chartData.map(d => d.label);
        const earnings = chartData.map(d => d.earnings);
        const counts = chartData.map(d => d.rides);

        if (earningsChartInstance) {
            earningsChartInstance.destroy();
        }

        earningsChartInstance = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Earnings (₹)',
                    data: earnings,
                    backgroundColor: 'rgba(16, 185, 129, 0.85)',
                    hoverBackgroundColor: '#059669',
                    borderRadius: 6,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const idx = context.dataIndex;
                                const rideCount = counts[idx];
                                return ` Earnings: ₹${context.parsed.y.toFixed(2)} (${rideCount} ride${rideCount === 1 ? '' : 's'})`;
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { family: 'inherit', size: 11 } }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            font: { family: 'inherit', size: 11 },
                            callback: function(value) { return '₹' + value; }
                        },
                        grid: { color: '#f1f5f9' }
                    }
                }
            }
        });
    }

    // -------------------------------------------------------------------------
    // 2. Fetch & Render Filtered Ride History
    // -------------------------------------------------------------------------
    const dateFilter = document.getElementById('filter-date');
    const statusFilter = document.getElementById('filter-status');
    const tableBody = document.getElementById('history-table-body');
    const emptyRow = document.getElementById('history-empty-row');
    const loadingRow = document.getElementById('history-loading-row');

    async function loadHistory() {
        const dRange = dateFilter ? dateFilter.value : 'all';
        const sType = statusFilter ? statusFilter.value : 'all';

        if (loadingRow) loadingRow.style.display = 'table-row';
        if (emptyRow) emptyRow.style.display = 'none';

        try {
            const res = await fetch(`${BASE_URL}/driver/api/history.php?date_range=${encodeURIComponent(dRange)}&status=${encodeURIComponent(sType)}`);
            const data = await res.json();

            if (loadingRow) loadingRow.style.display = 'none';

            if (!data.success) {
                console.error(data.error);
                return;
            }

            // Update Summary Cards
            document.getElementById('stat-total-rides').textContent = data.data.total_rides;
            document.getElementById('stat-total-earnings').textContent = '₹' + data.data.total_earnings.toFixed(2);
            document.getElementById('stat-avg-fare').textContent = '₹' + data.data.average_fare.toFixed(2);

            // Render Chart
            if (data.data.chart_data) {
                renderEarningsChart(data.data.chart_data);
            }

            // Render Table Rows
            const rides = data.data.rides || [];
            tableBody.querySelectorAll('.ride-row').forEach(r => r.remove());

            if (rides.length === 0) {
                if (emptyRow) emptyRow.style.display = 'table-row';
                return;
            }

            rides.forEach(ride => {
                const tr = document.createElement('tr');
                tr.className = 'ride-row';

                // Status Badge
                let statusBadge = `<span class="brand-badge" style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;">Completed</span>`;
                if (ride.status === 'cancelled') {
                    statusBadge = `<span class="brand-badge" style="background:#fef2f2;color:#991b1b;border:1px solid #fecaca;">Cancelled</span>`;
                } else if (ride.status === 'ongoing') {
                    statusBadge = `<span class="brand-badge" style="background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe;">Ongoing</span>`;
                }

                // Payment Method Badge
                let paymentBadge = `<span style="font-size:0.75rem;padding:0.2rem 0.5rem;border-radius:4px;background:#f1f5f9;color:var(--slate-700);font-weight:600;"><i class="fa-solid fa-money-bill-wave"></i> Cash</span>`;
                const pm = (ride.payment_method || 'Cash').toUpperCase();
                if (pm.includes('UPI')) {
                    paymentBadge = `<span style="font-size:0.75rem;padding:0.2rem 0.5rem;border-radius:4px;background:#eef2ff;color:var(--primary);font-weight:600;"><i class="fa-solid fa-qrcode"></i> UPI</span>`;
                } else if (pm.includes('CARD')) {
                    paymentBadge = `<span style="font-size:0.75rem;padding:0.2rem 0.5rem;border-radius:4px;background:#fdf2f8;color:#be185d;font-weight:600;"><i class="fa-regular fa-credit-card"></i> Card</span>`;
                }

                // Date formatting
                const dt = new Date(ride.created_at);
                const dateStr = dt.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
                const timeStr = dt.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });

                tr.innerHTML = `
                    <td style="font-size: 0.8rem; white-space: nowrap;">
                        <strong>${dateStr}</strong><br>
                        <span style="color: var(--slate-400);">${timeStr}</span>
                    </td>
                    <td style="max-width: 200px;">
                        <span style="font-size: 0.825rem; font-weight: 600; color: var(--slate-900); display: block;" title="${ride.pickup_text}">
                            ${ride.pickup_text}
                        </span>
                        <span style="font-size: 0.725rem; color: var(--slate-400);">Passenger: ${ride.passenger_name || 'Passenger'}</span>
                    </td>
                    <td style="max-width: 200px;">
                        <span style="font-size: 0.825rem; font-weight: 600; color: var(--slate-900); display: block;" title="${ride.drop_text}">
                            ${ride.drop_text}
                        </span>
                        <span style="font-size: 0.725rem; color: var(--slate-400); text-transform: uppercase;">${ride.vehicle_type}</span>
                    </td>
                    <td style="font-size: 0.825rem; font-weight: 600; white-space: nowrap;">
                        ${parseFloat(ride.distance_km).toFixed(1)} km
                    </td>
                    <td style="font-size: 0.95rem; font-weight: 800; color: #065f46; white-space: nowrap;">
                        ₹${parseFloat(ride.fare).toFixed(2)}
                    </td>
                    <td style="font-size: 0.8rem; white-space: nowrap;">
                        ${parseFloat(ride.surge_multiplier) > 1.0 ? `<span style="color:#f59e0b;font-weight:700;">${parseFloat(ride.surge_multiplier).toFixed(1)}x</span>` : '<span style="color:var(--slate-400);">1.0x</span>'}
                    </td>
                    <td style="white-space: nowrap;">
                        ${paymentBadge}
                    </td>
                    <td style="white-space: nowrap;">
                        ${statusBadge}
                    </td>
                    <td style="white-space: nowrap; text-align: right;">
                        <button type="button" class="btn btn-secondary btn-view-detail" data-id="${ride.id}" style="padding: 0.35rem 0.65rem; font-size: 0.775rem;">
                            <i class="fa-solid fa-circle-info"></i> Details
                        </button>
                    </td>
                `;

                tableBody.appendChild(tr);
            });

            // Attach click listeners to Details buttons
            tableBody.querySelectorAll('.btn-view-detail').forEach(btn => {
                btn.addEventListener('click', () => {
                    openRideDetailModal(btn.getAttribute('data-id'));
                });
            });

        } catch (err) {
            console.error('History load error:', err);
            if (loadingRow) loadingRow.style.display = 'none';
        }
    }

    if (dateFilter) dateFilter.addEventListener('change', loadHistory);
    if (statusFilter) statusFilter.addEventListener('change', loadHistory);

    loadHistory(); // Initial load

    // -------------------------------------------------------------------------
    // 3. Ride Detail Modal (Fare Breakdown + Chronological Timeline)
    // -------------------------------------------------------------------------
    const detailModal = document.getElementById('ride-detail-modal');
    const btnCloseModal = document.getElementById('btn-close-detail-modal');

    if (btnCloseModal) {
        btnCloseModal.addEventListener('click', () => {
            if (detailModal) detailModal.style.display = 'none';
        });
    }

    async function openRideDetailModal(rideId) {
        if (!detailModal) return;

        detailModal.style.display = 'flex';
        document.getElementById('modal-loading').style.display = 'block';
        document.getElementById('modal-content').style.display = 'none';

        try {
            const res = await fetch(`${BASE_URL}/driver/api/history.php?ride_id=${rideId}`);
            const data = await res.json();

            if (!data.success) {
                alert(data.error || 'Failed to load ride details.');
                detailModal.style.display = 'none';
                return;
            }

            const ride = data.data.ride;
            const fare = data.data.fare_breakdown;
            const events = data.data.events || [];

            // Header Info
            document.getElementById('modal-ride-id').textContent = '#' + ride.id;
            document.getElementById('modal-passenger-name').textContent = ride.passenger_name || 'Passenger';
            document.getElementById('modal-passenger-phone').textContent = ride.passenger_phone || '';
            document.getElementById('modal-passenger-phone').href = 'tel:' + ride.passenger_phone;
            document.getElementById('modal-pickup').textContent = ride.pickup_text;
            document.getElementById('modal-drop').textContent = ride.drop_text;

            // Fare Breakdown
            document.getElementById('fb-base-fare').textContent = '₹' + fare.base_fare.toFixed(2);
            document.getElementById('fb-dist-val').textContent = `${fare.distance_km} km × ₹${fare.rate_per_km}/km`;
            document.getElementById('fb-dist-fare').textContent = '₹' + fare.distance_fare.toFixed(2);
            document.getElementById('fb-time-val').textContent = `${fare.trip_eta_min} min × ₹${fare.rate_per_min}/min`;
            document.getElementById('fb-time-fare').textContent = '₹' + fare.time_fare.toFixed(2);
            document.getElementById('fb-subtotal').textContent = '₹' + fare.subtotal.toFixed(2);
            document.getElementById('fb-surge').textContent = fare.surge_multiplier.toFixed(2) + 'x';
            document.getElementById('fb-payment-method').textContent = (ride.payment_method || 'Cash').toUpperCase();
            document.getElementById('fb-final-fare').textContent = '₹' + parseFloat(ride.fare).toFixed(2);

            // Timeline
            const timelineContainer = document.getElementById('modal-timeline');
            timelineContainer.innerHTML = '';

            if (events.length === 0) {
                timelineContainer.innerHTML = '<div style="font-size:0.8rem;color:var(--slate-400);padding:0.5rem 0;">No audit events recorded for this ride.</div>';
            } else {
                events.forEach(ev => {
                    const evDiv = document.createElement('div');
                    evDiv.className = 'timeline-item';

                    let iconClass = 'fa-solid fa-circle-dot';
                    let iconColor = 'var(--primary)';
                    if (ev.event_type === 'accepted') iconColor = '#10b981';
                    if (ev.event_type === 'completed') iconColor = '#059669';
                    if (ev.event_type === 'driver_rejected' || ev.event_type === 'driver_cancelled') iconColor = 'var(--danger)';

                    const timeStr = new Date(ev.created_at).toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

                    evDiv.innerHTML = `
                        <div class="timeline-dot" style="background: ${iconColor};"></div>
                        <div class="timeline-content">
                            <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 0.15rem;">
                                <strong style="font-size: 0.8rem; text-transform: uppercase; color: var(--slate-700);">${ev.event_type.replace(/_/g, ' ')}</strong>
                                <span style="font-size: 0.7rem; color: var(--slate-400);">${timeStr}</span>
                            </div>
                            <p style="font-size: 0.775rem; color: var(--slate-600); margin: 0;">${ev.message}</p>
                        </div>
                    `;
                    timelineContainer.appendChild(evDiv);
                });
            }

            document.getElementById('modal-loading').style.display = 'none';
            document.getElementById('modal-content').style.display = 'block';

        } catch (err) {
            console.error('Modal error:', err);
            detailModal.style.display = 'none';
        }
    }
});
