<?php
/**
 * RideMatch - AI Demand & Zone Intelligence Control Center
 * /admin/index.php
 *
 * Dedicated admin dashboard for:
 * 1. Predictive Demand Forecasting across 12 Mysuru zones (Gradient Boosting Regressor)
 * 2. Color-coded Demand-Supply Heatmap (Red: High, Yellow: Medium, Green: Low)
 * 3. Dynamic Surge Pricing Transparency & Safety Controls
 * 4. Proactive Driver Repositioning Vectors & Fleet Queue
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/fare.php';

$base_url = get_base_url();
$pdo = get_db_connection();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Demand & Zone Intelligence - RideMatch Admin</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🧠</text></svg>">
    
    <!-- Design System & Icons -->
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Leaflet Map CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    
    <style>
        :root {
            --ai-purple: #7c3aed;
            --ai-indigo: #4f46e5;
            --ai-cyan: #06b6d4;
            --bg-card: #ffffff;
            --text-main: #0f172a;
        }

        body {
            background-color: #f8fafc;
            color: var(--text-main);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            margin: 0;
            padding: 0;
        }

        .admin-navbar {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.75rem 2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }

        .admin-brand {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            text-decoration: none;
            color: #0f172a;
            font-weight: 800;
            font-size: 1.15rem;
        }

        .admin-brand-badge {
            background: linear-gradient(135deg, #7c3aed, #4f46e5);
            color: #fff;
            padding: 0.2rem 0.6rem;
            border-radius: 9999px;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }

        .admin-nav-links {
            display: flex;
            align-items: center;
            gap: 1.25rem;
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .admin-nav-links a {
            text-decoration: none;
            color: #475569;
            font-weight: 600;
            font-size: 0.875rem;
            padding: 0.4rem 0.75rem;
            border-radius: 6px;
            transition: all 0.2s ease;
        }

        .admin-nav-links a:hover, .admin-nav-links a.active {
            color: #4f46e5;
            background: #eef2ff;
        }

        .admin-container {
            max-width: 1440px;
            margin: 1.5rem auto;
            padding: 0 1.5rem;
        }

        /* Top Simulation & AI Banner */
        .ai-banner-strip {
            background: linear-gradient(135deg, #1e1b4b, #312e81);
            color: #ffffff;
            padding: 1.1rem 1.5rem;
            border-radius: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
        }

        .ai-controls {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .btn-horizon {
            background: rgba(255, 255, 255, 0.15);
            color: #ffffff;
            border: 1px solid rgba(255, 255, 255, 0.3);
            padding: 0.4rem 0.85rem;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-horizon.active {
            background: #ffffff;
            color: #312e81;
            border-color: #ffffff;
        }

        .btn-ai-refresh {
            background: #10b981;
            color: #ffffff;
            border: none;
            padding: 0.45rem 1rem;
            border-radius: 6px;
            font-weight: 700;
            font-size: 0.85rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            transition: background 0.2s;
        }

        .btn-ai-refresh:hover {
            background: #059669;
        }

        /* KPI Cards */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1.1rem;
            box-shadow: 0 1px 2px rgba(0,0,0,0.04);
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
        }

        .kpi-label {
            font-size: 0.775rem;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 0.35rem;
        }

        .kpi-value {
            font-size: 1.75rem;
            font-weight: 800;
            color: #0f172a;
        }

        .kpi-sub {
            font-size: 0.75rem;
            color: #64748b;
            margin-top: 0.25rem;
        }

        .kpi-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }

        /* Main Workspace: Map + Side Panel */
        .workspace-grid {
            display: grid;
            grid-template-columns: 1fr 380px;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        @media (max-width: 1024px) {
            .workspace-grid {
                grid-template-columns: 1fr;
            }
        }

        .map-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            display: flex;
            flex-direction: column;
        }

        .map-header {
            padding: 0.85rem 1.25rem;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #ffffff;
        }

        .map-header h3 {
            margin: 0;
            font-size: 0.975rem;
            font-weight: 700;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .legend-strip {
            display: flex;
            align-items: center;
            gap: 1rem;
            font-size: 0.775rem;
            color: #475569;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 0.35rem;
        }

        .legend-color {
            width: 12px;
            height: 12px;
            border-radius: 3px;
        }

        #admin-zone-map {
            width: 100%;
            height: 520px;
            z-index: 10;
        }

        /* Repositioning Side Panel */
        .reposition-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            display: flex;
            flex-direction: column;
            max-height: 580px;
        }

        .reposition-header {
            padding: 0.85rem 1.25rem;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .reposition-header h3 {
            margin: 0;
            font-size: 0.975rem;
            font-weight: 700;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .reposition-list {
            padding: 0.75rem;
            overflow-y: auto;
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .repo-item {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.75rem;
            background: #f8fafc;
            border-left: 4px solid #4f46e5;
            font-size: 0.8rem;
        }

        .repo-route {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 0.35rem;
        }

        .repo-badge {
            background: #ede9fe;
            color: #6d28d9;
            padding: 0.15rem 0.45rem;
            border-radius: 4px;
            font-size: 0.7rem;
            font-weight: 700;
        }

        .repo-meta {
            color: #64748b;
            font-size: 0.75rem;
            margin-bottom: 0.35rem;
            line-height: 1.4;
        }

        /* Table */
        .table-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .table-header {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .zone-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.825rem;
            text-align: left;
        }

        .zone-table th {
            background: #f8fafc;
            color: #475569;
            padding: 0.75rem 1rem;
            font-weight: 700;
            border-bottom: 1px solid #e2e8f0;
        }

        .zone-table td {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid #f1f5f9;
            color: #1e293b;
        }

        .badge-status {
            display: inline-block;
            padding: 0.2rem 0.5rem;
            border-radius: 9999px;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
        }

        .badge-shortage { background: #fee2e2; color: #991b1b; }
        .badge-surplus { background: #dcfce7; color: #166534; }
        .badge-balanced { background: #f1f5f9; color: #475569; }

        .badge-surge {
            background: #fef3c7;
            color: #92400e;
            font-weight: 700;
            padding: 0.2rem 0.5rem;
            border-radius: 4px;
        }
    </style>
</head>
<body>

    <!-- Admin Navigation Bar -->
    <nav class="admin-navbar">
        <a href="<?php echo $base_url; ?>/admin/index.php" class="admin-brand">
            <i class="fa-solid fa-taxi" style="color: #4f46e5;"></i>
            <span>RideMatch</span>
            <span class="admin-brand-badge">AI Intelligence</span>
        </a>

        <ul class="admin-nav-links">
            <li><a href="<?php echo $base_url; ?>/admin/index.php" class="active"><i class="fa-solid fa-brain"></i> AI Demand & Zones</a></li>
            <li><a href="<?php echo $base_url; ?>/passenger/book.php"><i class="fa-solid fa-user"></i> Passenger App</a></li>
            <li><a href="<?php echo $base_url; ?>/driver/index.php"><i class="fa-solid fa-tower-broadcast"></i> Driver Radar</a></li>
            <li><a href="<?php echo $base_url; ?>/passenger/impact.php"><i class="fa-solid fa-chart-line"></i> Impact Analytics</a></li>
        </ul>

        <div style="display: flex; align-items: center; gap: 0.5rem;">
            <span style="display: inline-flex; width: 8px; height: 8px; border-radius: 50%; background: #10b981;"></span>
            <span style="font-size: 0.8rem; font-weight: 600; color: #10b981;" id="model-indicator">GBDT Regressor Online</span>
        </div>
    </nav>

    <div class="admin-container">

        <!-- Top AI Control Strip -->
        <div class="ai-banner-strip">
            <div>
                <div style="font-size: 1.15rem; font-weight: 800; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fa-solid fa-wand-magic-sparkles" style="color: #a78bfa;"></i>
                    Predictive Demand Forecasting & Proactive Dispatch Engine
                </div>
                <div style="font-size: 0.8rem; color: #c7d2fe; margin-top: 0.25rem;">
                    Gradient Boosting Regressor predicts trip demand 15-30 mins forward & greedily repositions idle drivers before requests arrive.
                    <span style="background: rgba(255,255,255,0.2); padding: 0.1rem 0.4rem; border-radius: 4px; margin-left: 0.5rem;">
                        <i class="fa-solid fa-database"></i> Simulated 30-Day Mysuru Training Data
                    </span>
                </div>
            </div>

            <div class="ai-controls">
                <div style="display: flex; align-items: center; gap: 0.25rem;">
                    <span style="font-size: 0.775rem; color: #c7d2fe; font-weight: 600;">Window:</span>
                    <button type="button" class="btn-horizon active" id="btn-horizon-30" onclick="switchHorizon(30)">30 Min</button>
                    <button type="button" class="btn-horizon" id="btn-horizon-15" onclick="switchHorizon(15)">15 Min</button>
                </div>

                <button type="button" class="btn-ai-refresh" id="btn-refresh" onclick="refreshForecast(true)">
                    <i class="fa-solid fa-rotate"></i>
                    <span>Run AI Forecast</span>
                </button>
            </div>
        </div>

        <!-- Metric KPI Cards -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div>
                    <div class="kpi-label">Forecast Demand</div>
                    <div class="kpi-value" id="kpi-total-demand">--</div>
                    <div class="kpi-sub" id="kpi-horizon-text">Next 30 min window</div>
                </div>
                <div class="kpi-icon" style="background: #eef2ff; color: #4f46e5;">
                    <i class="fa-solid fa-chart-pie"></i>
                </div>
            </div>

            <div class="kpi-card">
                <div>
                    <div class="kpi-label">Available Fleet</div>
                    <div class="kpi-value" id="kpi-fleet">--</div>
                    <div class="kpi-sub">Idle drivers online</div>
                </div>
                <div class="kpi-icon" style="background: #ecfdf5; color: #10b981;">
                    <i class="fa-solid fa-car"></i>
                </div>
            </div>

            <div class="kpi-card">
                <div>
                    <div class="kpi-label">Shortage Zones</div>
                    <div class="kpi-value" id="kpi-shortage" style="color: #ef4444;">--</div>
                    <div class="kpi-sub">Demand &gt; Supply (Surge Active)</div>
                </div>
                <div class="kpi-icon" style="background: #fef2f2; color: #ef4444;">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
            </div>

            <div class="kpi-card">
                <div>
                    <div class="kpi-label">Surplus Zones</div>
                    <div class="kpi-value" id="kpi-surplus" style="color: #10b981;">--</div>
                    <div class="kpi-sub">Excess idle drivers</div>
                </div>
                <div class="kpi-icon" style="background: #ecfdf5; color: #10b981;">
                    <i class="fa-solid fa-users-viewfinder"></i>
                </div>
            </div>

            <div class="kpi-card">
                <div>
                    <div class="kpi-label">Avg Surge Multiplier</div>
                    <div class="kpi-value" id="kpi-avg-surge">1.00x</div>
                    <div class="kpi-sub">Clamped safety cap: 2.0x</div>
                </div>
                <div class="kpi-icon" style="background: #fffbeb; color: #f59e0b;">
                    <i class="fa-solid fa-bolt"></i>
                </div>
            </div>
        </div>

        <!-- Main Workspace: Heatmap & Repositioning Vectors -->
        <div class="workspace-grid">
            
            <!-- Map Card -->
            <div class="map-card">
                <div class="map-header">
                    <h3>
                        <i class="fa-solid fa-map-location-dot" style="color: #4f46e5;"></i>
                        Zone Demand Heatmap & Directed Repositioning Vectors
                    </h3>

                    <div class="legend-strip">
                        <div class="legend-item">
                            <span class="legend-color" style="background: #ef4444;"></span>
                            <span>High Demand (Ratio &ge; 2.0)</span>
                        </div>
                        <div class="legend-item">
                            <span class="legend-color" style="background: #f59e0b;"></span>
                            <span>Medium Demand (1.0 - 2.0)</span>
                        </div>
                        <div class="legend-item">
                            <span class="legend-color" style="background: #10b981;"></span>
                            <span>Low / Surplus (&lt; 1.0)</span>
                        </div>
                        <div class="legend-item">
                            <span style="display:inline-block; width:16px; height:2px; background:#6366f1; border-top: 2px dashed #6366f1;"></span>
                            <span>Dispatch Vector</span>
                        </div>
                    </div>
                </div>

                <div id="admin-zone-map"></div>
            </div>

            <!-- Side Repositioning Panel -->
            <div class="reposition-card">
                <div class="reposition-header">
                    <h3>
                        <i class="fa-solid fa-route" style="color: #7c3aed;"></i>
                        Proactive Dispatch Queue
                    </h3>
                    <span class="repo-badge" id="repo-count-badge">0 Actions</span>
                </div>

                <div class="reposition-list" id="reposition-list">
                    <div style="text-align: center; color: #94a3b8; padding: 2rem;">
                        <i class="fa-solid fa-spinner fa-spin" style="font-size: 1.5rem;"></i>
                        <p style="margin-top: 0.5rem; font-size: 0.85rem;">Calculating greedy allocations...</p>
                    </div>
                </div>
            </div>

        </div>

        <!-- Detailed Zone Analytics Table -->
        <div class="table-card">
            <div class="table-header">
                <div>
                    <h3 style="margin: 0; font-size: 1rem; font-weight: 700; color: #0f172a;">
                        <i class="fa-solid fa-table-list" style="color: #4f46e5; margin-right: 0.5rem;"></i>
                        12-Zone Intelligence Matrix & Dynamic Surge Breakdown
                    </h3>
                    <div style="font-size: 0.775rem; color: #64748b; margin-top: 0.2rem;">
                        Demand-Supply Ratio = Predicted Demand / Available Drivers. Pricing: &lt;1.0 &rarr; 1.0x | 1.0-2.0 &rarr; 1.2x | 2.0-4.0 &rarr; 1.5x | &gt;4.0 &rarr; 1.8x
                    </div>
                </div>
            </div>

            <div style="overflow-x: auto;">
                <table class="zone-table">
                    <thead>
                        <tr>
                            <th>Zone ID</th>
                            <th>Zone Name</th>
                            <th>Predicted Demand</th>
                            <th>Idle Drivers</th>
                            <th>Demand-Supply Ratio</th>
                            <th>Dynamic Surge</th>
                            <th>Status</th>
                            <th>AI Recommendation & Strategy</th>
                        </tr>
                    </thead>
                    <tbody id="zone-table-body">
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 2rem; color: #94a3b8;">
                                <i class="fa-solid fa-spinner fa-spin"></i> Loading AI Zone Matrix...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <script>
        const baseUrl = <?php echo json_encode($base_url); ?>;
        let currentHorizon = 30;
        let map = null;
        let zoneLayers = [];
        let vectorLayers = [];

        // Initialize Leaflet Map Centered on Mysuru
        function initMap() {
            map = L.map('admin-zone-map', {
                center: [12.2958, 76.6400],
                zoom: 13,
                zoomControl: true
            });

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 18,
                attribution: '&copy; OpenStreetMap contributors | RideMatch AI Engine'
            }).addTo(map);
        }

        function switchHorizon(mins) {
            currentHorizon = mins;
            document.getElementById('btn-horizon-30').classList.toggle('active', mins === 30);
            document.getElementById('btn-horizon-15').classList.toggle('active', mins === 15);
            document.getElementById('kpi-horizon-text').textContent = `Next ${mins} min window`;
            refreshForecast(false);
        }

        async function refreshForecast(force = false) {
            const btn = document.getElementById('btn-refresh');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Computing...';

            try {
                const url = `${baseUrl}/api/ai/forecast.php?window=${currentHorizon}&refresh=${force ? '1' : '0'}`;
                const res = await fetch(url);
                const data = await res.json();

                if (data.success) {
                    renderDashboard(data);
                }
            } catch (err) {
                console.error("Forecast fetch error:", err);
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-rotate"></i> Run AI Forecast';
            }
        }

        function renderDashboard(data) {
            // Update KPIs
            document.getElementById('kpi-total-demand').textContent = `${data.kpis.total_predicted_demand} rides`;
            document.getElementById('kpi-fleet').textContent = `${data.kpis.available_fleet}`;
            document.getElementById('kpi-shortage').textContent = `${data.kpis.shortage_zones} zones`;
            document.getElementById('kpi-surplus').textContent = `${data.kpis.surplus_zones} zones`;
            document.getElementById('kpi-avg-surge').textContent = `${data.kpis.average_surge.toFixed(2)}x`;
            document.getElementById('model-indicator').textContent = `${data.model} Online`;

            // Clear previous map layers
            zoneLayers.forEach(l => map.removeLayer(l));
            zoneLayers = [];
            vectorLayers.forEach(l => map.removeLayer(l));
            vectorLayers = [];

            // Draw Zone Polygons
            data.zones.forEach(zone => {
                const bounds = [
                    [zone.min_lat, zone.min_lng],
                    [zone.max_lat, zone.max_lng]
                ];

                const rect = L.rectangle(bounds, {
                    color: zone.color,
                    weight: 2,
                    fillColor: zone.color,
                    fillOpacity: zone.demand_level === 'high' ? 0.38 : (zone.demand_level === 'medium' ? 0.28 : 0.16)
                }).addTo(map);

                const popupHtml = `
                    <div style="font-family: sans-serif; font-size: 0.825rem; min-width: 220px;">
                        <strong style="font-size: 0.95rem; color: #0f172a;">${zone.name}</strong>
                        <div style="margin: 0.35rem 0; font-size: 0.75rem; color: #64748b;">Zone ID: #${zone.zone_id}</div>
                        <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 0.35rem 0;" />
                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.2rem;">
                            <span>Expected Demand (${currentHorizon}m):</span>
                            <strong>${zone.predicted_demand.toFixed(1)} rides</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.2rem;">
                            <span>Idle Available Drivers:</span>
                            <strong>${zone.available_drivers}</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.2rem;">
                            <span>Demand / Supply Ratio:</span>
                            <strong style="color: ${zone.color};">${zone.demand_supply_ratio.toFixed(2)}</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.2rem;">
                            <span>Dynamic Surge Multiplier:</span>
                            <strong style="background: #fef3c7; color: #92400e; padding: 0.1rem 0.3rem; border-radius: 3px;">
                                ${zone.surge_multiplier.toFixed(2)}x
                            </strong>
                        </div>
                        <div style="margin-top: 0.4rem; font-size: 0.725rem; color: #475569; font-style: italic;">
                            ${zone.surge_reason}
                        </div>
                    </div>
                `;
                rect.bindPopup(popupHtml);
                zoneLayers.push(rect);

                // Add center label badge
                const centerIcon = L.divIcon({
                    className: 'custom-zone-marker',
                    html: `<div style="background: #ffffff; border: 2px solid ${zone.color}; color: #0f172a; font-size: 0.65rem; font-weight: 800; padding: 0.15rem 0.4rem; border-radius: 9999px; box-shadow: 0 1px 3px rgba(0,0,0,0.2); white-space: nowrap;">
                             Z${zone.zone_id}: ${zone.predicted_demand.toFixed(1)} req | ${zone.surge_multiplier.toFixed(1)}x
                           </div>`,
                    iconSize: [80, 20],
                    iconAnchor: [40, 10]
                });
                const centerMarker = L.marker([zone.center_lat, zone.center_lng], { icon: centerIcon }).addTo(map);
                centerMarker.bindPopup(popupHtml);
                zoneLayers.push(centerMarker);
            });

            // Draw Directed Repositioning Vectors (Dashed Line + Arrowheads)
            const repoList = document.getElementById('reposition-list');
            repoList.innerHTML = '';

            const recs = data.repositioning_recommendations || [];
            document.getElementById('repo-count-badge').textContent = `${recs.length} Recommendations`;

            if (recs.length === 0) {
                repoList.innerHTML = `
                    <div style="text-align: center; color: #64748b; padding: 2rem;">
                        <i class="fa-solid fa-circle-check" style="color: #10b981; font-size: 2rem;"></i>
                        <p style="margin-top: 0.5rem; font-weight: 600;">Fleet Perfectly Balanced</p>
                        <p style="font-size: 0.775rem; color: #94a3b8;">No zone shortages requiring proactive driver repositioning.</p>
                    </div>
                `;
            } else {
                recs.forEach((rec, idx) => {
                    // Create side card
                    const card = document.createElement('div');
                    card.className = 'repo-item';
                    card.innerHTML = `
                        <div class="repo-route">
                            <span><i class="fa-solid fa-arrow-right-arrow-left" style="color: #6366f1;"></i> ${rec.from_zone_name.split('/')[0]} &rarr; ${rec.to_zone_name.split('/')[0]}</span>
                            <span class="repo-badge">${rec.surge_multiplier}x Surge</span>
                        </div>
                        <div class="repo-meta">
                            <div><strong>Driver:</strong> ${rec.driver_name || 'Fleet Unit'} (${rec.plate || 'KA-09'}) &bull; ${rec.vehicle_type || 'Cab'}</div>
                            <div><strong>Distance:</strong> ${rec.distance_km} km &bull; <strong>Expected Trips:</strong> ${rec.expected_demand}</div>
                            <div style="color: #475569; margin-top: 0.2rem;">${rec.reason}</div>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 0.4rem;">
                            <span style="font-size: 0.7rem; color: ${rec.status === 'accepted' ? '#059669' : '#64748b'}; font-weight: 700; text-transform: uppercase;">
                                <i class="fa-solid ${rec.status === 'accepted' ? 'fa-check' : 'fa-hourglass-start'}"></i> ${rec.status}
                            </span>
                            <span style="font-size: 0.675rem; color: #94a3b8;">Proactive Dispatch</span>
                        </div>
                    `;
                    repoList.appendChild(card);

                    // Draw Polyline on map
                    if (rec.from_lat && rec.to_lat) {
                        const line = L.polyline([
                            [rec.from_lat, rec.from_lng],
                            [rec.to_lat, rec.to_lng]
                        ], {
                            color: '#6366f1',
                            weight: 3,
                            dashArray: '6, 8',
                            opacity: 0.85
                        }).addTo(map);

                        line.bindTooltip(`
                            <strong>Proactive Dispatch:</strong> ${rec.from_zone_name} &rarr; ${rec.to_zone_name}<br>
                            Distance: ${rec.distance_km} km | Expected: ${rec.expected_demand} rides (${rec.surge_multiplier}x surge)
                        `);
                        vectorLayers.push(line);
                    }
                });
            }

            // Render Zone Analytics Table
            const tbody = document.getElementById('zone-table-body');
            tbody.innerHTML = '';

            data.zones.forEach(zone => {
                const tr = document.createElement('tr');
                let statusBadge = '<span class="badge-status badge-balanced">Balanced</span>';
                if (zone.status_type === 'shortage') statusBadge = '<span class="badge-status badge-shortage">Supply Deficit</span>';
                if (zone.status_type === 'surplus')  statusBadge = '<span class="badge-status badge-surplus">Driver Surplus</span>';

                let surgeBadge = zone.surge_multiplier > 1.0 
                    ? `<span class="badge-surge"><i class="fa-solid fa-bolt"></i> ${zone.surge_multiplier.toFixed(2)}x</span>`
                    : `<span style="color: #64748b; font-weight: 600;">1.00x Base</span>`;

                tr.innerHTML = `
                    <td style="font-weight: 800; color: #475569;">#${zone.zone_id}</td>
                    <td style="font-weight: 700;">${zone.name}</td>
                    <td><strong>${zone.predicted_demand.toFixed(1)}</strong> req</td>
                    <td><strong>${zone.available_drivers}</strong> available</td>
                    <td style="font-weight: 800; color: ${zone.color};">${zone.demand_supply_ratio.toFixed(2)}</td>
                    <td>${surgeBadge}</td>
                    <td>${statusBadge}</td>
                    <td style="font-size: 0.75rem; color: #475569;">${zone.surge_reason}</td>
                `;
                tbody.appendChild(tr);
            });
        }

        // Auto initialization
        window.addEventListener('DOMContentLoaded', () => {
            initMap();
            refreshForecast(false);
            // Polling interval every 30 seconds
            setInterval(() => refreshForecast(false), 30000);
        });
    </script>
</body>
</html>
