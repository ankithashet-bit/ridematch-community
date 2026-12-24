<?php
/**
 * RideMatch - Live SOS Emergency Tracking Screen
 * /passenger/sos.php?id=<ride_id>
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/csrf.php';

$passenger = require_passenger();
$csrf_token = get_csrf_token();
$base_url = get_base_url();

$rideId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($rideId <= 0) {
    header("Location: {$base_url}/passenger/book.php");
    exit;
}

$pdo = get_db_connection();

// Fetch Ride details
$stmt = $pdo->prepare("
    SELECT 
        r.*,
        u.name AS driver_name,
        d.vehicle_model,
        d.plate,
        COALESCE(d.vehicle_type, 'ambulance') AS driver_vehicle_type,
        d.lat AS driver_lat,
        d.lng AS driver_lng,
        d.rating AS driver_rating
    FROM rides r
    LEFT JOIN users u ON r.driver_id = u.id
    LEFT JOIN drivers d ON r.driver_id = d.user_id
    WHERE r.id = :id AND r.passenger_id = :pid
");
$stmt->execute([':id' => $rideId, ':pid' => $passenger['id']]);
$ride = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$ride) {
    header("Location: {$base_url}/passenger/book.php");
    exit;
}

// Fetch Passenger's Emergency Contacts (Max 3)
$cStmt = $pdo->prepare("SELECT name, phone, relation FROM emergency_contacts WHERE user_id = :uid ORDER BY id ASC LIMIT 3");
$cStmt->execute([':uid' => $passenger['id']]);
$contacts = $cStmt->fetchAll(PDO::FETCH_ASSOC);

// If no contacts, use default fallback contact names for preview
if (empty($contacts)) {
    $contacts = [
        ['name' => 'Emergency Contact (Family)', 'phone' => '+91 9845011223', 'relation' => 'Family']
    ];
}

$contactNames = implode(', ', array_column($contacts, 'name'));
$shareToken = $ride['share_token'] ?? '';
$trackingUrl = "http://" . $_SERVER['HTTP_HOST'] . $base_url . "/track.php?token=" . $shareToken;
$sosMessage = "EMERGENCY ALERT: I have triggered an SOS on RideMatch near Mysuru. Live location tracking: " . $trackingUrl;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMERGENCY DISPATCHED - RideMatch SOS</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🚨</text></svg>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <style>
        .sos-live-banner {
            background: linear-gradient(135deg, #b91c1c 0%, #dc2626 50%, #991b1b 100%);
            color: #ffffff;
            padding: 1rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 15px rgba(220, 38, 38, 0.35);
            animation: pulse-sos 2s infinite;
        }
        @keyframes pulse-sos {
            0% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.7); }
            70% { box-shadow: 0 0 0 14px rgba(220, 38, 38, 0); }
            100% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0); }
        }
        .sos-grid {
            display: grid;
            grid-template-columns: 380px 1fr;
            gap: 1.25rem;
            margin-top: 1.25rem;
        }
        @media (max-width: 900px) {
            .sos-grid { grid-template-columns: 1fr; }
        }
        #sos-map {
            width: 100%;
            height: 520px;
            border-radius: var(--radius-lg);
            border: 2px solid #fecaca;
            box-shadow: var(--shadow-md);
        }
        .emergency-stepper {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
            margin-top: 1rem;
        }
        .emergency-step {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.85rem;
            color: var(--slate-400);
        }
        .emergency-step.active {
            color: var(--slate-900);
            font-weight: 700;
        }
        .emergency-step.done {
            color: var(--success);
            font-weight: 600;
        }
        .step-circle {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--slate-200);
            color: var(--slate-600);
            font-size: 0.75rem;
        }
        .emergency-step.active .step-circle {
            background: var(--danger);
            color: white;
            animation: pulse-dot 1.5s infinite;
        }
        .emergency-step.done .step-circle {
            background: var(--success);
            color: white;
        }
    </style>
</head>
<body style="background: #fff5f5;">

    <!-- SOS Banner -->
    <div class="sos-live-banner">
        <div style="display: flex; align-items: center; gap: 0.85rem;">
            <i class="fa-solid fa-triangle-exclamation" style="font-size: 1.8rem;"></i>
            <div>
                <h1 style="font-size: 1.25rem; font-weight: 900; margin: 0; letter-spacing: 0.5px; text-transform: uppercase;">
                    Emergency Dispatched &bull; Priority Response
                </h1>
                <span style="font-size: 0.825rem; opacity: 0.95;">
                    Responder allocated &bull; Jumps allocation queue &bull; Zero Fare Emergency Transport
                </span>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 0.75rem;">
            <button type="button" id="btn-toggle-siren" class="btn btn-secondary" style="background: rgba(255,255,255,0.2); border-color: rgba(255,255,255,0.4); color: white; font-size: 0.8rem; padding: 0.4rem 0.8rem;">
                <i class="fa-solid fa-volume-high" id="siren-icon"></i> <span id="siren-text">Siren ON</span>
            </button>
            <a href="tel:112" class="btn" style="background: white; color: #b91c1c; font-weight: 800; font-size: 0.85rem; padding: 0.45rem 0.9rem;">
                <i class="fa-solid fa-phone"></i> Call 112
            </a>
        </div>
    </div>

    <!-- Prototype Disclaimer Banner -->
    <div style="background: #fee2e2; border-bottom: 1px solid #fca5a5; padding: 0.5rem 1.25rem; font-size: 0.8rem; color: #991b1b; display: flex; align-items: center; justify-content: space-between;">
        <div>
            <i class="fa-solid fa-circle-info"></i> <strong>Prototype Mode:</strong> Simulated responders. No real emergency services are contacted. In a real emergency, call <strong>112</strong> or <strong>108</strong>.
        </div>
        <div style="font-size: 0.75rem; color: #7f1d1d;">
            Ride #<?php echo $rideId; ?> &bull; PIN: <strong style="font-size: 0.9rem; letter-spacing: 1px;"><?php echo htmlspecialchars($ride['start_pin'] ?? '1080'); ?></strong>
        </div>
    </div>

    <!-- Main Container -->
    <div class="container" style="max-width: 1200px; padding: 1rem 1.25rem;">
        
        <div class="sos-grid">

            <!-- Left Details Column -->
            <div style="display: flex; flex-direction: column; gap: 1rem;">
                
                <!-- Responder Card -->
                <div class="card" style="padding: 1.25rem; border: 1px solid #fecaca;">
                    <span style="font-size: 0.725rem; font-weight: 800; text-transform: uppercase; color: var(--danger); display: flex; align-items: center; gap: 0.4rem;">
                        <i class="fa-solid fa-truck-medical"></i> Allocated Emergency Responder
                    </span>

                    <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 0.85rem;">
                        <div style="display: flex; align-items: center; gap: 0.75rem;">
                            <div style="width: 50px; height: 50px; border-radius: 50%; background: #fee2e2; color: var(--danger); display: flex; align-items: center; justify-content: center; font-size: 1.4rem;">
                                <i class="fa-solid <?php echo ($ride['vehicle_type'] === 'ambulance') ? 'fa-truck-medical' : 'fa-car'; ?>"></i>
                            </div>
                            <div>
                                <h3 style="font-size: 1.05rem; font-weight: 800; color: var(--slate-900);" id="responder-name">
                                    <?php echo htmlspecialchars($ride['driver_name'] ?? 'Emergency Unit Dispatched'); ?>
                                </h3>
                                <div style="font-size: 0.825rem; color: var(--slate-600);" id="responder-vehicle">
                                    <?php echo htmlspecialchars($ride['vehicle_model'] ?? 'Emergency Transport Unit'); ?>
                                </div>
                                <div style="font-size: 0.85rem; font-weight: 800; color: #854d0e; margin-top: 2px;" id="responder-plate">
                                    <?php echo htmlspecialchars($ride['plate'] ?? 'KA-09-EM-108'); ?>
                                </div>
                            </div>
                        </div>

                        <!-- Simulated Call Button -->
                        <button type="button" id="btn-simulated-call" class="btn btn-secondary" style="border-color: #fca5a5; color: var(--danger); font-size: 0.8rem; padding: 0.4rem 0.75rem;">
                            <i class="fa-solid fa-phone"></i> Call Unit
                        </button>
                    </div>

                    <!-- Live Arrival Countdown -->
                    <div style="background: #fff1f2; border: 1px solid #ffe4e6; border-radius: var(--radius-sm); padding: 0.75rem; margin-top: 1rem; text-align: center;">
                        <div style="font-size: 0.75rem; font-weight: 700; color: #9f1239; text-transform: uppercase;">Estimated Arrival at Pickup</div>
                        <div style="font-size: 1.6rem; font-weight: 900; color: var(--danger); margin-top: 2px;" id="sos-eta-countdown">
                            ~<?php echo (int) $ride['pickup_eta_min']; ?> mins
                        </div>
                    </div>
                </div>

                <!-- Emergency Progress Stepper -->
                <div class="card" style="padding: 1.25rem;">
                    <span style="font-size: 0.725rem; font-weight: 800; text-transform: uppercase; color: var(--slate-500);">
                        Live Dispatch Timeline
                    </span>

                    <div class="emergency-stepper">
                        <div class="emergency-step done" id="step-1">
                            <div class="step-circle"><i class="fa-solid fa-check"></i></div>
                            <div>1. SOS Received (Central Mysuru Dispatch)</div>
                        </div>
                        <div class="emergency-step done" id="step-2">
                            <div class="step-circle"><i class="fa-solid fa-check"></i></div>
                            <div>2. Responders Alerted in Grid</div>
                        </div>
                        <div class="emergency-step active" id="step-3">
                            <div class="step-circle"><i class="fa-solid fa-spinner fa-spin"></i></div>
                            <div>3. Dispatch Accepted by Unit</div>
                        </div>
                        <div class="emergency-step" id="step-4">
                            <div class="step-circle">4</div>
                            <div>4. Responder On the Way to You</div>
                        </div>
                        <div class="emergency-step" id="step-5">
                            <div class="step-circle">5</div>
                            <div>5. Arrived at Pickup Location</div>
                        </div>
                        <div class="emergency-step" id="step-6">
                            <div class="step-circle">6</div>
                            <div>6. Heading to Safe Haven / Hospital</div>
                        </div>
                    </div>
                </div>

                <!-- Destination Hospital / Safe Place Card -->
                <div class="card" style="padding: 1.25rem;">
                    <span style="font-size: 0.725rem; font-weight: 800; text-transform: uppercase; color: var(--slate-500); display: block; margin-bottom: 0.6rem;">
                        Target Safe Place / Hospital
                    </span>
                    <div style="font-weight: 800; font-size: 0.95rem; color: var(--slate-900);">
                        <?php echo htmlspecialchars($ride['drop_text']); ?>
                    </div>
                    <div style="font-size: 0.8rem; color: var(--slate-500); margin-top: 3px;">
                        Distance: ~<?php echo (float)$ride['distance_km']; ?> km &bull; Urban ETA: ~<?php echo (int)$ride['trip_eta_min']; ?> mins
                    </div>

                    <!-- Direct Emergency Helplines -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 0.5rem; margin-top: 1rem;">
                        <a href="tel:108" class="btn btn-secondary" style="font-size: 0.75rem; padding: 0.4rem 0.2rem; text-align: center; border-color: #fca5a5; color: #991b1b;">
                            <i class="fa-solid fa-phone"></i> 108 (Ambulance)
                        </a>
                        <a href="tel:112" class="btn btn-secondary" style="font-size: 0.75rem; padding: 0.4rem 0.2rem; text-align: center; border-color: #cbd5e1; color: var(--slate-700);">
                            <i class="fa-solid fa-phone"></i> 112 (Police)
                        </a>
                        <a href="tel:1091" class="btn btn-secondary" style="font-size: 0.75rem; padding: 0.4rem 0.2rem; text-align: center; border-color: #fbcfe8; color: #9d174d;">
                            <i class="fa-solid fa-phone"></i> 1091 (Women)
                        </a>
                    </div>
                </div>

                <!-- Emergency Contacts Alerted Box -->
                <div class="card" style="padding: 1.25rem; background: #fdf2f8; border: 1px solid #fbcfe8;">
                    <span style="font-size: 0.75rem; font-weight: 800; text-transform: uppercase; color: #9d174d; display: block; margin-bottom: 0.4rem;">
                        <i class="fa-solid fa-user-shield"></i> Emergency Contacts Alerted
                    </span>
                    <p style="font-size: 0.825rem; color: #831843; margin-bottom: 0.6rem;">
                        Alert prepared for: <strong><?php echo htmlspecialchars($contactNames); ?></strong>
                    </p>

                    <!-- Message Preview -->
                    <div style="background: white; border: 1px dashed #f472b6; border-radius: var(--radius-sm); padding: 0.6rem; font-size: 0.75rem; color: var(--slate-700); margin-bottom: 0.75rem; word-break: break-all;">
                        <?php echo htmlspecialchars($sosMessage); ?>
                    </div>

                    <div style="display: flex; gap: 0.5rem;">
                        <a href="https://wa.me/?text=<?php echo urlencode($sosMessage); ?>" target="_blank" class="btn" style="background: #22c55e; color: white; font-size: 0.8rem; padding: 0.45rem 0.75rem; flex: 1; text-align: center;">
                            <i class="fa-brands fa-whatsapp"></i> Send via WhatsApp
                        </a>
                        <a href="sms:?body=<?php echo urlencode($sosMessage); ?>" class="btn" style="background: var(--slate-800); color: white; font-size: 0.8rem; padding: 0.45rem 0.75rem; flex: 1; text-align: center;">
                            <i class="fa-solid fa-comment-sms"></i> Send via SMS
                        </a>
                    </div>
                    <span style="font-size: 0.7rem; color: #9d174d; display: block; margin-top: 0.4rem; opacity: 0.85;">
                        Prototype: No automatic SMS is sent. Click buttons above to share live tracking via phone apps.
                    </span>
                </div>

                <!-- Cancel SOS Button -->
                <button type="button" id="btn-cancel-sos" class="btn btn-secondary" style="border-color: var(--slate-300); color: var(--slate-600); font-size: 0.85rem; padding: 0.6rem;">
                    <i class="fa-solid fa-shield-check"></i> I'm Safe, Cancel SOS
                </button>

            </div>

            <!-- Right Column: Live Map -->
            <div>
                <div class="card" style="padding: 0.75rem;">
                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 0.25rem 0.5rem 0.6rem 0.5rem;">
                        <span style="font-size: 0.75rem; font-weight: 800; color: var(--slate-600); text-transform: uppercase;">
                            <i class="fa-solid fa-satellite-dish"></i> Live Emergency Telemetry (3s Polling)
                        </span>
                        <a href="<?php echo $trackingUrl; ?>" target="_blank" style="font-size: 0.75rem; color: var(--primary); font-weight: 700; text-decoration: none;">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i> Open Public Link
                        </a>
                    </div>
                    <div id="sos-map"></div>
                </div>
            </div>

        </div>

    </div>

    <!-- Simulated Responder Call Modal -->
    <div id="sim-call-modal" class="modal-overlay" style="display: none;">
        <div class="modal-dialog" style="max-width: 360px; text-align: center; padding: 2rem 1.5rem;">
            <div style="width: 70px; height: 70px; border-radius: 50%; background: #fee2e2; color: var(--danger); display: flex; align-items: center; justify-content: center; font-size: 2rem; margin: 0 auto 1rem auto; animation: pulse-sos 1.5s infinite;">
                <i class="fa-solid fa-phone"></i>
            </div>
            <h3 style="font-size: 1.15rem; font-weight: 800; color: var(--slate-900); margin-bottom: 0.25rem;">
                Calling Responder...
            </h3>
            <p style="font-size: 0.825rem; color: var(--slate-600); margin-bottom: 1.5rem;">
                Connecting to <?php echo htmlspecialchars($ride['driver_name'] ?? 'Emergency Unit'); ?> (<span id="sim-call-plate"><?php echo htmlspecialchars($ride['plate'] ?? 'KA-09-EM-108'); ?></span>)
            </p>
            <div style="background: var(--slate-50); border: 1px solid var(--slate-200); border-radius: var(--radius-sm); padding: 0.75rem; font-size: 0.775rem; color: var(--slate-600); margin-bottom: 1.5rem;">
                <i class="fa-solid fa-headphones"></i> "Unit 108 here! We are en route with emergency siren active. Please stay in a safe place."
            </div>
            <button type="button" id="btn-close-sim-call" class="btn" style="background: var(--danger); color: white; width: 100%;">
                <i class="fa-solid fa-phone-slash"></i> End Call
            </button>
        </div>
    </div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <!-- Voice Module -->
    <script src="<?php echo $base_url; ?>/assets/js/voice_messages.js"></script>
    <script>
        const RIDE_ID = <?php echo (int) $rideId; ?>;
        const BASE_URL = <?php echo json_encode($base_url); ?>;
        const CSRF_TOKEN = <?php echo json_encode($csrf_token); ?>;
        const PICKUP_COORDS = [<?php echo (float)$ride['pickup_lat']; ?>, <?php echo (float)$ride['pickup_lng']; ?>];
        const DROP_COORDS = [<?php echo (float)$ride['drop_lat']; ?>, <?php echo (float)$ride['drop_lng']; ?>];
        const INITIAL_STATUS = <?php echo json_encode($ride['status']); ?>;
        const VEHICLE_TYPE = <?php echo json_encode($ride['vehicle_type']); ?>;
    </script>
    <script src="<?php echo $base_url; ?>/assets/js/sos.js"></script>
</body>
</html>
