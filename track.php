<?php
/**
 * RideMatch - Public Live Trip Tracking Page (No Login Required)
 * /track.php?token=<share_token>
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/fare.php';

$token = trim($_GET['token'] ?? '');
$base_url = get_base_url();

$pdo = get_db_connection();
$ride = null;
$expired = false;

if (!empty($token) && strlen($token) === 32) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                r.id, r.status, r.pickup_lat, r.pickup_lng, r.pickup_text,
                r.drop_lat, r.drop_lng, r.drop_text, r.distance_km, r.pickup_eta_min, r.trip_eta_min,
                COALESCE(r.priority, 'normal') AS priority,
                COALESCE(r.vehicle_type, 'cab') AS vehicle_type,
                COALESCE(r.women_only, 0) AS women_only,
                r.updated_at,
                d.vehicle_model, d.plate, COALESCE(d.vehicle_type, 'cab') AS driver_vehicle_type,
                COALESCE(d.women_verified, 0) AS women_verified,
                d.lat AS driver_lat, d.lng AS driver_lng,
                u.name AS driver_name
            FROM rides r
            LEFT JOIN drivers d ON r.driver_id = d.user_id
            LEFT JOIN users u ON r.driver_id = u.id
            WHERE r.share_token = :token
        ");
        $stmt->execute([':token' => $token]);
        $ride = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($ride && in_array($ride['status'], ['completed', 'cancelled'])) {
            if (time() - strtotime($ride['updated_at']) > 3600) {
                $expired = true;
            }
        }
    } catch (Exception $e) {}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Trip Tracking - RideMatch Mysuru</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📍</text></svg>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <style>
        .track-header {
            background: #ffffff;
            border-bottom: 1px solid var(--slate-200);
            padding: 0.85rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: var(--shadow-sm);
        }
        .track-container {
            max-width: 1000px;
            margin: 1.5rem auto;
            padding: 0 1rem;
        }
        .track-grid {
            display: grid;
            grid-template-columns: 340px 1fr;
            gap: 1.25rem;
        }
        @media (max-width: 820px) {
            .track-grid { grid-template-columns: 1fr; }
        }
        #track-map {
            width: 100%;
            height: 480px;
            border-radius: var(--radius-lg);
            border: 1px solid var(--slate-200);
            box-shadow: var(--shadow-md);
        }
    </style>
</head>
<body style="background: #f8fafc;">

    <!-- Track Header -->
    <header class="track-header">
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <i class="fa-solid fa-car-side" style="color: var(--primary); font-size: 1.4rem;"></i>
            <span style="font-weight: 800; font-size: 1.15rem; color: var(--slate-900);">RideMatch</span>
            <span class="badge-cab" style="font-size: 0.7rem; padding: 0.2rem 0.5rem; text-transform: uppercase;">Live Trip Share</span>
        </div>
        <div style="font-size: 0.8rem; color: var(--slate-500); display: flex; align-items: center; gap: 0.4rem;">
            <i class="fa-solid fa-lock" style="color: var(--success);"></i>
            <span>Privacy Protected &bull; Read-only</span>
        </div>
    </header>

    <div class="track-container">
        <?php if (!$ride): ?>
            <div class="card" style="padding: 2.5rem; text-align: center; margin-top: 3rem;">
                <i class="fa-solid fa-circle-exclamation" style="font-size: 3rem; color: var(--warning); margin-bottom: 1rem;"></i>
                <h2 style="font-size: 1.3rem; font-weight: 800; color: var(--slate-900); margin-bottom: 0.5rem;">Trip Not Found</h2>
                <p style="color: var(--slate-600); font-size: 0.9rem;">The tracking link provided is invalid or has expired.</p>
                <div style="margin-top: 1.5rem;">
                    <a href="<?php echo $base_url; ?>/passenger/book.php" class="btn btn-primary">Go to RideMatch Home</a>
                </div>
            </div>
        <?php elseif ($expired): ?>
            <div class="card" style="padding: 2.5rem; text-align: center; margin-top: 3rem;">
                <i class="fa-solid fa-clock-rotate-left" style="font-size: 3rem; color: var(--slate-400); margin-bottom: 1rem;"></i>
                <h2 style="font-size: 1.3rem; font-weight: 800; color: var(--slate-900); margin-bottom: 0.5rem;">Tracking Link Expired</h2>
                <p style="color: var(--slate-600); font-size: 0.9rem;">This live tracking session has expired (links automatically expire 1 hour after the ride is completed).</p>
                <div style="margin-top: 1.5rem;">
                    <a href="<?php echo $base_url; ?>/passenger/book.php" class="btn btn-primary">Open RideMatch</a>
                </div>
            </div>
        <?php else: ?>
            
            <!-- Live Tracking Grid -->
            <div class="track-grid">
                
                <!-- Info Column -->
                <div style="display: flex; flex-direction: column; gap: 1rem;">
                    
                    <!-- Status Banner Card -->
                    <div class="card" style="padding: 1.25rem;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.75rem;">
                            <span style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; color: var(--slate-500);">Current Status</span>
                            <span id="track-status-pill" class="sim-badge" style="background: #e0e7ff; color: #4338ca;">
                                <span class="sim-dot" style="background: #4338ca;"></span>
                                <span id="track-status-text"><?php echo strtoupper($ride['status']); ?></span>
                            </span>
                        </div>

                        <?php if ($ride['priority'] === 'emergency'): ?>
                            <div style="background: #fee2e2; border: 1px solid #fecaca; border-radius: var(--radius-sm); padding: 0.6rem 0.8rem; margin-bottom: 0.75rem; display: flex; align-items: center; gap: 0.5rem;">
                                <i class="fa-solid fa-triangle-exclamation" style="color: var(--danger);"></i>
                                <span style="font-size: 0.8rem; font-weight: 700; color: #991b1b;">SOS Emergency Response Ride</span>
                            </div>
                        <?php endif; ?>

                        <?php if ((int)$ride['women_only'] === 1): ?>
                            <div style="background: #fdf2f8; border: 1px solid #fbcfe8; border-radius: var(--radius-sm); padding: 0.6rem 0.8rem; margin-bottom: 0.75rem; display: flex; align-items: center; gap: 0.5rem;">
                                <i class="fa-solid fa-venus" style="color: #db2777;"></i>
                                <span style="font-size: 0.8rem; font-weight: 700; color: #9d174d;">Women-Only Verified Ride</span>
                            </div>
                        <?php endif; ?>

                        <div style="font-size: 1.5rem; font-weight: 800; color: var(--slate-900);" id="track-eta-display">
                            ~<span id="track-eta-mins"><?php echo $ride['pickup_eta_min']; ?></span> mins away
                        </div>
                        <div style="font-size: 0.75rem; color: var(--slate-500); margin-top: 2px;">
                            Estimated pickup time &bull; Refreshes every 3s
                        </div>
                    </div>

                    <!-- Responder / Driver Card -->
                    <div class="card" style="padding: 1.25rem;">
                        <span style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; color: var(--slate-500); display: block; margin-bottom: 0.75rem;">
                            Assigned Vehicle &amp; Responder
                        </span>

                        <div style="display: flex; align-items: center; gap: 0.85rem;">
                            <div style="width: 48px; height: 48px; border-radius: 50%; background: #eff6ff; color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                                <i class="fa-solid <?php echo ($ride['vehicle_type'] === 'ambulance') ? 'fa-truck-medical' : 'fa-car'; ?>"></i>
                            </div>
                            <div>
                                <div style="font-weight: 800; color: var(--slate-900); font-size: 0.95rem;" id="track-driver-name">
                                    <?php echo htmlspecialchars($ride['driver_name'] ?? 'Responder Dispatched'); ?>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--slate-600);" id="track-driver-vehicle">
                                    <?php echo htmlspecialchars($ride['vehicle_model'] ?? 'Standard Unit'); ?>
                                </div>
                                <div style="font-size: 0.8rem; font-weight: 700; color: #854d0e; margin-top: 2px;" id="track-driver-plate">
                                    <?php echo htmlspecialchars($ride['plate'] ?? 'KA-09-XX-0000'); ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Route Details Card -->
                    <div class="card" style="padding: 1.25rem;">
                        <span style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; color: var(--slate-500); display: block; margin-bottom: 0.75rem;">
                            Trip Route
                        </span>

                        <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                            <div style="display: flex; gap: 0.6rem;">
                                <i class="fa-solid fa-circle-dot" style="color: var(--success); margin-top: 3px;"></i>
                                <div>
                                    <div style="font-size: 0.725rem; font-weight: 700; color: var(--slate-500); text-transform: uppercase;">Pickup</div>
                                    <div style="font-size: 0.825rem; font-weight: 600; color: var(--slate-900);">
                                        <?php echo htmlspecialchars($ride['pickup_text']); ?>
                                    </div>
                                </div>
                            </div>
                            <div style="display: flex; gap: 0.6rem;">
                                <i class="fa-solid fa-location-dot" style="color: var(--danger); margin-top: 3px;"></i>
                                <div>
                                    <div style="font-size: 0.725rem; font-weight: 700; color: var(--slate-500); text-transform: uppercase;">Destination</div>
                                    <div style="font-size: 0.825rem; font-weight: 600; color: var(--slate-900);">
                                        <?php echo htmlspecialchars($ride['drop_text']); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Live Map Column -->
                <div>
                    <div id="track-map"></div>
                </div>

            </div>

        <?php endif; ?>
    </div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        const TOKEN = <?php echo json_encode($token); ?>;
        const BASE_URL = <?php echo json_encode($base_url); ?>;

        <?php if ($ride && !$expired): ?>
        const initialPickup = [<?php echo (float)$ride['pickup_lat']; ?>, <?php echo (float)$ride['pickup_lng']; ?>];
        const initialDrop = [<?php echo (float)$ride['drop_lat']; ?>, <?php echo (float)$ride['drop_lng']; ?>];
        const initialDriver = [<?php echo (float)($ride['driver_lat'] ?? $ride['pickup_lat']); ?>, <?php echo (float)($ride['driver_lng'] ?? $ride['pickup_lng']); ?>];
        const isEmergency = <?php echo ($ride['priority'] === 'emergency') ? 'true' : 'false'; ?>;

        // Initialize Map
        const map = L.map('track-map').setView(initialPickup, 14);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        // Pickup Marker (Green)
        const pickupMarker = L.marker(initialPickup, {
            icon: L.divIcon({
                className: 'custom-pin-pickup-wrap',
                html: '<div class="custom-pin-pickup" style="background:#10b981;"><i class="fa-solid fa-person" style="transform: rotate(45deg); font-size:14px;"></i></div>',
                iconSize: [32, 32],
                iconAnchor: [16, 32]
            })
        }).addTo(map).bindPopup('Pickup: ' + <?php echo json_encode($ride['pickup_text']); ?>);

        // Destination Marker (Red)
        const dropMarker = L.marker(initialDrop, {
            icon: L.divIcon({
                className: 'custom-pin-dropoff-wrap',
                html: '<div class="custom-pin-dropoff" style="background:#ef4444;"><i class="fa-solid fa-location-dot" style="transform: rotate(45deg); font-size:14px;"></i></div>',
                iconSize: [32, 32],
                iconAnchor: [16, 32]
            })
        }).addTo(map).bindPopup('Destination: ' + <?php echo json_encode($ride['drop_text']); ?>);

        // Driver / Responder Marker
        let driverMarker = null;
        if (<?php echo !empty($ride['driver_lat']) ? 'true' : 'false'; ?>) {
            const iconHtml = isEmergency 
                ? '<div class="custom-driver-marker" style="background:#dc2626;"><i class="fa-solid fa-truck-medical" style="color:white; font-size:16px;"></i></div>'
                : '<div class="custom-driver-marker"><i class="fa-solid fa-car" style="color:white; font-size:15px;"></i></div>';

            driverMarker = L.marker(initialDriver, {
                icon: L.divIcon({
                    className: 'vehicle-marker-wrap',
                    html: iconHtml,
                    iconSize: [34, 34],
                    iconAnchor: [17, 17]
                })
            }).addTo(map);
        }

        // Fit Bounds
        const bounds = L.latLngBounds([initialPickup, initialDrop]);
        map.fitBounds(bounds, { padding: [50, 50], maxZoom: 16 });

        // Polling loop every 3 seconds
        setInterval(async () => {
            try {
                const res = await fetch(`${BASE_URL}/api/rides/track.php?token=${TOKEN}`);
                const data = await res.json();
                if (data.success && data.data) {
                    if (data.data.expired) {
                        window.location.reload();
                        return;
                    }
                    const r = data.data.ride;
                    const d = data.data.driver;

                    // Update Status text
                    const statusText = document.getElementById('track-status-text');
                    if (statusText) statusText.textContent = r.status.toUpperCase();

                    // Update ETA
                    const etaMins = document.getElementById('track-eta-mins');
                    if (etaMins) etaMins.textContent = r.pickup_eta_min;

                    // Move driver marker
                    if (d && d.lat && d.lng && driverMarker) {
                        driverMarker.setLatLng([d.lat, d.lng]);
                    }
                }
            } catch (e) {
                console.warn('Telemetry poll issue:', e);
            }
        }, 3000);
        <?php endif; ?>
    </script>
</body>
</html>
