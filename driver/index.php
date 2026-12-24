<?php
/**
 * RideMatch - Driver Dashboard & Live Dispatch Interface
 * /driver/index.php
 */

require_once __DIR__ . '/../config/driver_auth.php';
require_once __DIR__ . '/../config/csrf.php';

$driver = require_driver();
$driverId = (int) $driver['id'];

$pdo = get_db_connection();

// Fetch latest driver telemetry and profile from database
$hasWomenCols = false;
try {
    $c = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'women_verified'");
    if ($c && $c->fetch()) $hasWomenCols = true;
} catch (Exception $e) {}

$wCols = $hasWomenCols ? "COALESCE(d.women_verified, 0) AS women_verified, COALESCE(d.women_only_mode, 0) AS women_only_mode," : "0 AS women_verified, 0 AS women_only_mode,";

$dStmt = $pdo->prepare("
    SELECT 
        d.user_id, d.vehicle_model, d.plate,
        COALESCE(d.vehicle_type, 'cab') AS vehicle_type,
        $wCols
        d.status, d.lat, d.lng, d.rating, d.acceptance_rate, d.rides_today,
        u.name, u.email, u.phone
    FROM drivers d
    JOIN users u ON d.user_id = u.id
    WHERE d.user_id = :id
");
$dStmt->execute([':id' => $driverId]);
$driverProfile = $dStmt->fetch();

if (!$driverProfile) {
    try {
        $pdo->prepare("
            INSERT INTO drivers (user_id, vehicle_model, plate, vehicle_type, status, lat, lng, rating, acceptance_rate, rides_today) 
            VALUES (:id, 'Maruti Swift Dzire', 'KA-09-CB-1001', 'cab', 'available', 12.3051, 76.6551, 4.85, 95.0, 3)
            ON DUPLICATE KEY UPDATE status = 'available'
        ")->execute([':id' => $driverId]);
        $dStmt->execute([':id' => $driverId]);
        $driverProfile = $dStmt->fetch();
    } catch (Exception $e) {}
}

// Compute today's completed earnings
$todayEarningsStmt = $pdo->prepare("
    SELECT COALESCE(SUM(fare), 0) AS earnings_today
    FROM rides
    WHERE driver_id = :d_id AND status = 'completed' AND DATE(updated_at) = CURDATE()
");
$todayEarningsStmt->execute([':d_id' => $driverId]);
$earningsToday = (float) $todayEarningsStmt->fetchColumn();

$csrf_token = get_csrf_token();
$base_url = get_base_url();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Driver Dispatch Dashboard - RideMatch Mysuru</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🚖</text></svg>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <style>
        .driver-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        @media (max-width: 768px) {
            .driver-stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        .driver-stat-card {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            box-shadow: var(--shadow-sm);
        }
        .driver-stat-icon {
            width: 44px;
            height: 44px;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
        }
        .btn-status-online {
            background: #10b981 !important;
            border-color: #059669 !important;
            color: #ffffff !important;
            font-weight: 700;
        }
        .btn-status-offline {
            background: var(--slate-600) !important;
            border-color: var(--slate-700) !important;
            color: #ffffff !important;
            font-weight: 700;
        }
        .btn-status-busy {
            background: #f59e0b !important;
            border-color: #d97706 !important;
            color: #ffffff !important;
            font-weight: 700;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.25rem 0.6rem;
            border-radius: var(--radius-full);
            font-size: 0.75rem;
            font-weight: 700;
        }
        .status-pill-online { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .status-pill-offline { background: var(--slate-100); color: var(--slate-600); border: 1px solid var(--slate-300); }
        .status-pill-busy { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
        .status-dot-pulse {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10b981;
            box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
            animation: pulse 1.8s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }
        .badge-gps-sim {
            background: #eef2ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
            font-size: 0.75rem;
            padding: 0.25rem 0.6rem;
            border-radius: var(--radius-full);
            font-weight: 700;
        }
        .badge-gps-real {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
            font-size: 0.75rem;
            padding: 0.25rem 0.6rem;
            border-radius: var(--radius-full);
            font-weight: 700;
        }
        .btn-advance-large {
            width: 100%;
            padding: 1rem 1.25rem;
            font-size: 1.1rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            box-shadow: var(--shadow-md);
            transition: all 0.2s ease;
        }
        .btn-arriving { background: #3b82f6 !important; border-color: #2563eb !important; }
        .btn-start { background: #8b5cf6 !important; border-color: #7c3aed !important; }
        .btn-complete { background: #10b981 !important; border-color: #059669 !important; }
        .stepper-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: relative;
            margin: 1.5rem 0;
        }
        .stepper-bar::before {
            content: '';
            position: absolute;
            top: 14px;
            left: 10px;
            right: 10px;
            height: 3px;
            background: var(--slate-200);
            z-index: 1;
        }
        .stepper-step {
            position: relative;
            z-index: 2;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.725rem;
            font-weight: 600;
            color: var(--slate-400);
        }
        .stepper-circle {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #ffffff;
            border: 2px solid var(--slate-300);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            transition: all 0.2s ease;
        }
        .stepper-step.completed .stepper-circle {
            background: #10b981;
            border-color: #10b981;
            color: #ffffff;
        }
        .stepper-step.active .stepper-circle {
            background: #ffffff;
            border-color: #10b981;
            color: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.25);
        }
        .stepper-step.active, .stepper-step.completed {
            color: var(--slate-800);
        }
    </style>
</head>
<body>

    <!-- Prototype Header Bar -->
    <div class="sim-banner">
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <span class="sim-badge" style="background: #10b981;"><span class="sim-dot" style="background: #ffffff;"></span> Driver Portal</span>
            <span>RideMatch Algorithmic Dispatch &bull; Telemetry Polling (3s)</span>
        </div>
        <div>
            <span>Mysuru &bull; Partner ID #<?php echo $driverId; ?></span>
        </div>
    </div>

    <!-- Navigation Bar -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="<?php echo $base_url; ?>/driver/index.php" class="brand">
                <i class="fa-solid fa-car-side" style="color: #10b981;"></i>
                RideMatch
                <span class="brand-badge" style="background: #10b981; color: #ffffff; font-weight: 800; letter-spacing: 0.5px;">DRIVER</span>
            </a>
            
            <ul class="nav-links">
                <li><a href="<?php echo $base_url; ?>/driver/index.php" class="nav-link active"><i class="fa-solid fa-tower-broadcast"></i> Dispatch Map</a></li>
                <li><a href="<?php echo $base_url; ?>/driver/history.php" class="nav-link"><i class="fa-solid fa-clock-rotate-left"></i> Ride History</a></li>
                <li><a href="<?php echo $base_url; ?>/admin/index.php" class="nav-link"><i class="fa-solid fa-brain"></i> AI Control Center</a></li>
                <li><a href="<?php echo $base_url; ?>/passenger/impact.php" class="nav-link"><i class="fa-solid fa-chart-line"></i> Impact</a></li>
            </ul>

            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <!-- Audio Mute / Unmute Button -->
                <button type="button" id="btn-toggle-sound" class="btn btn-secondary" style="padding: 0.4rem 0.65rem;" title="Toggle Audio Alert">
                    <i class="fa-solid fa-volume-high" id="sound-icon"></i>
                </button>

                <!-- Online / Offline Quick Toggle Button -->
                <button type="button" id="btn-toggle-status" class="btn btn-status-online" style="padding: 0.4rem 0.85rem; font-size: 0.825rem;">
                    <i class="fa-solid fa-toggle-on"></i> <span>ONLINE</span>
                </button>

                <!-- Driver User Profile: Visible 'Logged in as: <name> (driver)' -->
                <div class="user-menu" style="background: #f0fdf4; border: 1px solid #bbf7d0; padding: 0.3rem 0.75rem; border-radius: var(--radius-full);">
                    <div class="user-avatar" style="background: #10b981; color: #ffffff; width: 34px; height: 34px;">
                        <?php echo strtoupper(substr($driverProfile['name'], 0, 1)); ?>
                    </div>
                    <div style="display: flex; flex-direction: column; font-size: 0.8rem; line-height: 1.25;">
                        <span style="font-size: 0.675rem; color: #047857; font-weight: 700; text-transform: uppercase;">Logged in as:</span>
                        <span style="font-weight: 800; color: var(--slate-900);">
                            <?php echo htmlspecialchars($driverProfile['name']); ?> <span style="color: #10b981; font-weight: 800;">(driver)</span>
                        </span>
                        <span style="font-size: 0.7rem; color: var(--slate-500);">
                            <?php echo strtoupper($driverProfile['vehicle_type']); ?> &bull; <?php echo htmlspecialchars($driverProfile['plate']); ?>
                        </span>
                    </div>
                    <a href="<?php echo $base_url; ?>/driver/logout.php" class="btn-logout" title="Log out driver" style="margin-left: 0.35rem;">
                        <i class="fa-solid fa-arrow-right-from-bracket"></i>
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container" style="padding-top: 1.25rem;">

        <?php if (!empty($driverProfile['women_verified'])): ?>
        <!-- Feature 4: Women Drivers Only Mode Toggle -->
        <div style="background: #fdf2f8; border: 1.5px solid #fbcfe8; border-radius: var(--radius-md); padding: 0.75rem 1.25rem; margin-bottom: 1.25rem; display: flex; align-items: center; justify-content: space-between; box-shadow: var(--shadow-sm);">
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <div style="width: 38px; height: 38px; border-radius: 50%; background: #fce7f3; color: #db2777; display: flex; align-items: center; justify-content: center; font-size: 1.1rem;">
                    <i class="fa-solid fa-venus"></i>
                </div>
                <div>
                    <strong style="color: #9d174d; font-size: 0.9rem; display: flex; align-items: center; gap: 0.4rem;">
                        Verified Woman Driver <span class="badge-cab" style="background: #fce7f3; color: #be185d; font-size: 0.65rem;">Active Shield</span>
                    </strong>
                    <div style="font-size: 0.775rem; color: #831843;">Filter incoming dispatch radar for women passengers</div>
                </div>
            </div>
            <label style="display: flex; align-items: center; gap: 0.6rem; font-size: 0.825rem; font-weight: 700; color: #9d174d; cursor: pointer; background: white; padding: 0.4rem 0.8rem; border-radius: var(--radius-md); border: 1px solid #fbcfe8;">
                <input type="checkbox" id="toggle-women-only-mode" <?php echo !empty($driverProfile['women_only_mode']) ? 'checked' : ''; ?> style="width: 17px; height: 17px; accent-color: #db2777; cursor: pointer;">
                <span>Accept women-only rides only</span>
            </label>
        </div>
        <?php endif; ?>

        <!-- 4 Top Statistics Cards -->
        <div class="driver-stats-grid">
            <div class="driver-stat-card">
                <div class="driver-stat-icon" style="background: #eef2ff; color: var(--primary);">
                    <i class="fa-solid fa-route"></i>
                </div>
                <div>
                    <div style="font-size: 0.75rem; color: var(--slate-500); font-weight: 600; text-transform: uppercase;">Today's Rides</div>
                    <div style="font-size: 1.4rem; font-weight: 800; color: var(--slate-900);" id="stat-rides-today">
                        <?php echo (int) $driverProfile['rides_today']; ?>
                    </div>
                </div>
            </div>

            <div class="driver-stat-card">
                <div class="driver-stat-icon" style="background: #ecfdf5; color: #10b981;">
                    <i class="fa-solid fa-indian-rupee-sign"></i>
                </div>
                <div>
                    <div style="font-size: 0.75rem; color: var(--slate-500); font-weight: 600; text-transform: uppercase;">Today's Earnings</div>
                    <div style="font-size: 1.4rem; font-weight: 800; color: #065f46;" id="stat-earnings-today">
                        ₹<?php echo number_format($earningsToday, 2); ?>
                    </div>
                </div>
            </div>

            <div class="driver-stat-card">
                <div class="driver-stat-icon" style="background: #fffbeb; color: #f59e0b;">
                    <i class="fa-solid fa-chart-pie"></i>
                </div>
                <div>
                    <div style="font-size: 0.75rem; color: var(--slate-500); font-weight: 600; text-transform: uppercase;">Acceptance Rate</div>
                    <div style="font-size: 1.4rem; font-weight: 800; color: var(--slate-900);" id="stat-acceptance">
                        <?php echo number_format($driverProfile['acceptance_rate'], 0); ?>%
                    </div>
                </div>
            </div>

            <div class="driver-stat-card">
                <div class="driver-stat-icon" style="background: #fdf2f8; color: #ec4899;">
                    <i class="fa-solid fa-star"></i>
                </div>
                <div>
                    <div style="font-size: 0.75rem; color: var(--slate-500); font-weight: 600; text-transform: uppercase;">Rating</div>
                    <div style="font-size: 1.4rem; font-weight: 800; color: var(--slate-900);" id="stat-rating">
                        <?php echo number_format($driverProfile['rating'], 2); ?> ⭐
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Workspace: Left Controls / Right Map -->
        <div style="display: grid; grid-template-columns: 360px 1fr; gap: 1.25rem; align-items: start;">

            <!-- Left Panel: Dispatch Status & Active Ride -->
            <div>

                <!-- Waiting for Requests Panel (When no active ride) -->
                <div class="card" id="waiting-panel" style="margin-bottom: 1.25rem;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                        <h3 class="card-title" style="font-size: 1.05rem;">
                            <i class="fa-solid fa-radar" style="color: #10b981;"></i> Dispatch Radar
                        </h3>
                        <span id="driver-status-badge" class="status-pill status-pill-online">
                            <span class="status-dot-pulse"></span> ONLINE
                        </span>
                    </div>

                    <div style="text-align: center; padding: 1.5rem 1rem; background: var(--slate-50); border: 1px dashed var(--slate-200); border-radius: var(--radius-md); margin-bottom: 1rem;">
                        <div style="width: 56px; height: 56px; border-radius: 50%; background: #ecfdf5; color: #10b981; display: flex; align-items: center; justify-content: center; font-size: 1.6rem; margin: 0 auto 0.75rem auto;">
                            <i class="fa-solid fa-satellite-dish fa-beat"></i>
                        </div>
                        <h4 style="font-size: 1rem; font-weight: 700; color: var(--slate-800); margin-bottom: 0.25rem;">Listening for Ride Matches</h4>
                        <p style="font-size: 0.8rem; color: var(--slate-500);">The RideMatch allocator matches you based on proximity, workload balance, and idle time.</p>
                    </div>

                    <!-- AI Proactive Repositioning Card (Consent-Driven Driver Guidance) -->
                    <div id="proactive-reposition-card" style="display: none; margin-bottom: 1rem; background: linear-gradient(135deg, #f5f3ff, #ede9fe); border: 1.5px solid #c4b5fd; border-radius: 10px; padding: 0.9rem; text-align: left;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.4rem;">
                            <span style="font-size: 0.725rem; font-weight: 800; text-transform: uppercase; color: #6d28d9; letter-spacing: 0.05em; display: flex; align-items: center; gap: 0.35rem;">
                                <i class="fa-solid fa-wand-magic-sparkles"></i> AI Proactive Dispatch
                            </span>
                            <span id="repo-surge-pill" style="background: #fef3c7; color: #92400e; font-size: 0.7rem; font-weight: 800; padding: 0.15rem 0.45rem; border-radius: 4px;">
                                1.5x Surge
                            </span>
                        </div>
                        <div style="font-size: 0.95rem; font-weight: 800; color: #1e1b4b; margin-bottom: 0.25rem;" id="repo-destination-title">
                            Move to Mysore Palace / Central
                        </div>
                        <div style="font-size: 0.775rem; color: #4c1d95; line-height: 1.4; margin-bottom: 0.6rem;" id="repo-reason-text">
                            High demand predicted (+8.9 rides in 30 mins) with driver shortage.
                        </div>
                        <div style="display: flex; gap: 0.5rem; font-size: 0.75rem; color: #6b21a8; margin-bottom: 0.75rem;">
                            <span><i class="fa-solid fa-route"></i> <strong id="repo-dist">2.6 km away</strong></span>
                            <span>&bull;</span>
                            <span><i class="fa-solid fa-clock"></i> <strong id="repo-eta">~6 min drive</strong></span>
                        </div>

                        <!-- Action Buttons (Requires Driver Consent) -->
                        <div id="repo-pending-actions" style="display: flex; gap: 0.5rem;">
                            <button type="button" id="btn-accept-repo" class="btn btn-primary" style="flex: 1; padding: 0.45rem; font-size: 0.8rem; font-weight: 700; background: #7c3aed; border-color: #6d28d9;">
                                <i class="fa-solid fa-check"></i> Accept Reposition
                            </button>
                            <button type="button" id="btn-dismiss-repo" class="btn btn-outline" style="padding: 0.45rem 0.75rem; font-size: 0.8rem; color: #6b21a8; border-color: #c4b5fd;">
                                Dismiss
                            </button>
                        </div>

                        <!-- Active Guidance State -->
                        <div id="repo-active-actions" style="display: none;">
                            <div style="background: #ffffff; border-radius: 6px; padding: 0.5rem; margin-bottom: 0.5rem; font-size: 0.75rem; color: #047857; display: flex; align-items: center; gap: 0.4rem;">
                                <i class="fa-solid fa-location-arrow fa-spin"></i>
                                <span><strong>Guidance Active:</strong> Reposition route mapped on radar.</span>
                            </div>
                            <button type="button" id="btn-complete-repo" class="btn btn-primary" style="width: 100%; padding: 0.45rem; font-size: 0.8rem; font-weight: 700; background: #10b981; border-color: #059669;">
                                <i class="fa-solid fa-flag-checkered"></i> I Have Arrived (Complete)
                            </button>
                        </div>
                    </div>

                    <div style="font-size: 0.75rem; color: var(--slate-500); line-height: 1.6;">
                        <div><i class="fa-solid fa-circle-check" style="color: #10b981;"></i> <strong>Vehicle:</strong> <?php echo htmlspecialchars($driverProfile['vehicle_model']); ?> (<?php echo strtoupper($driverProfile['vehicle_type']); ?>)</div>
                        <div><i class="fa-solid fa-id-card" style="color: #10b981;"></i> <strong>Plate:</strong> <?php echo htmlspecialchars($driverProfile['plate']); ?></div>
                        <div><i class="fa-solid fa-location-pin" style="color: #10b981;"></i> <strong>Positioning:</strong> Drag marker on map or click 'Use My Real Location'</div>
                    </div>
                </div>

                <!-- Active In-Progress Ride Panel (Hidden until ride accepted) -->
                <div class="card" id="active-ride-panel" style="display: none; border-color: #a7f3d0; margin-bottom: 1.25rem;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
                        <span class="status-pill status-pill-busy"><i class="fa-solid fa-car-side"></i> ACTIVE RIDE</span>
                        <strong style="color: #065f46; font-size: 1.2rem;" id="active-fare">₹--</strong>
                    </div>

                    <!-- 5-Step Stepper -->
                    <div class="stepper-bar">
                        <div class="stepper-step completed" id="step-requested">
                            <div class="stepper-circle"><i class="fa-solid fa-bell"></i></div>
                            <span>Req</span>
                        </div>
                        <div class="stepper-step completed" id="step-accepted">
                            <div class="stepper-circle"><i class="fa-solid fa-check"></i></div>
                            <span>Accept</span>
                        </div>
                        <div class="stepper-step" id="step-arriving">
                            <div class="stepper-circle"><i class="fa-solid fa-car-side"></i></div>
                            <span>Arrive</span>
                        </div>
                        <div class="stepper-step" id="step-ongoing">
                            <div class="stepper-circle"><i class="fa-solid fa-play"></i></div>
                            <span>Start</span>
                        </div>
                        <div class="stepper-step" id="step-completed">
                            <div class="stepper-circle"><i class="fa-solid fa-flag-checkered"></i></div>
                            <span>Done</span>
                        </div>
                    </div>

                    <!-- Passenger Details Box -->
                    <div style="background: var(--slate-50); border: 1px solid var(--slate-200); border-radius: var(--radius-md); padding: 0.75rem 1rem; margin-bottom: 1rem;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="font-size: 0.7rem; color: var(--slate-400); text-transform: uppercase; font-weight: 700;">Passenger</span>
                                <div style="font-weight: 700; color: var(--slate-900); font-size: 0.95rem;" id="active-passenger-name">--</div>
                            </div>
                            <a href="#" id="active-passenger-phone" class="btn btn-secondary" style="padding: 0.35rem 0.65rem; font-size: 0.8rem; color: #10b981; border-color: #a7f3d0;">
                                <i class="fa-solid fa-phone"></i> Call
                            </a>
                        </div>
                    </div>

                    <!-- Target / Routing Info -->
                    <div style="margin-bottom: 1rem; font-size: 0.825rem; line-height: 1.6;">
                        <div style="color: var(--primary); font-weight: 700; margin-bottom: 0.4rem;" id="active-target-info">
                            Navigation Active
                        </div>
                        <div style="display: flex; gap: 0.5rem; align-items: flex-start; margin-bottom: 0.4rem;">
                            <i class="fa-solid fa-circle-dot" style="color: #10b981; margin-top: 3px;"></i>
                            <div><strong>Pickup:</strong> <span id="active-pickup">--</span></div>
                        </div>
                        <div style="display: flex; gap: 0.5rem; align-items: flex-start;">
                            <i class="fa-solid fa-location-dot" style="color: var(--danger); margin-top: 3px;"></i>
                            <div><strong>Drop:</strong> <span id="active-drop">--</span></div>
                        </div>
                    </div>

                    <!-- Big Progression Button -->
                    <button type="button" id="btn-advance-ride" class="btn btn-primary btn-advance-large btn-arriving" style="margin-bottom: 0.75rem;">
                        <i class="fa-solid fa-car-side"></i> <span>I'M ARRIVING AT PICKUP</span>
                    </button>

                    <!-- Cancel Ride Option (Free cancellation before trip starts) -->
                    <div id="active-cancel-wrap" style="text-align: center;">
                        <button type="button" id="btn-open-cancel-modal" class="btn btn-secondary" style="color: var(--danger); border-color: #fca5a5; width: 100%; font-size: 0.85rem;">
                            <i class="fa-solid fa-ban"></i> Cancel Ride (Before Start)
                        </button>
                    </div>
                </div>

            </div>

            <!-- Right Panel: Leaflet Map & GPS Telemetry Bar -->
            <div>
                <div class="card" style="padding: 0.75rem; margin-bottom: 1rem;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                        <div style="display: flex; align-items: center; gap: 0.6rem;">
                            <span id="gps-mode-badge" class="badge-gps-sim">
                                <i class="fa-solid fa-hand-pointer"></i> SIMULATED GPS (Draggable)
                            </span>
                            <span style="font-size: 0.775rem; color: var(--slate-500);">
                                Updates nearby drivers list & distance for riders
                            </span>
                        </div>

                        <!-- Real GPS Watch Position Button -->
                        <button type="button" id="btn-use-location" class="btn btn-secondary" style="font-size: 0.8rem; padding: 0.35rem 0.75rem;">
                            <i class="fa-solid fa-location-crosshairs"></i> Use My Real Location
                        </button>
                    </div>
                </div>

                <div class="map-container" style="height: 600px; border-radius: var(--radius-md); box-shadow: var(--shadow-md); border: 1px solid var(--slate-200);">
                    <div id="driver-map" style="width: 100%; height: 100%;"></div>
                </div>
            </div>

        </div>
    </div>

    <!-- Incoming Ride Request Popup Modal (Requirement 3: 20-second countdown, addresses, distances, fare, Accept/Reject) -->
    <div id="incoming-ride-modal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.75); z-index: 2000; align-items: center; justify-content: center; padding: 1rem;">
        <div class="card" style="max-width: 460px; width: 100%; box-shadow: var(--shadow-xl); border: 2px solid #10b981; animation: modalPop 0.25s ease-out;">
            
            <!-- Header with 20s Countdown Timer -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
                <span class="brand-badge" style="background: #10b981; color: #ffffff; font-size: 0.85rem; padding: 0.3rem 0.75rem;">
                    <i class="fa-solid fa-bolt"></i> NEW RIDE REQUEST
                </span>
                <div style="display: flex; align-items: center; gap: 0.4rem; font-weight: 800; color: #b91c1c; font-size: 1.1rem;">
                    <i class="fa-solid fa-stopwatch fa-spin"></i>
                    <span id="req-timer-text">20s</span>
                </div>
            </div>

            <!-- Visual Progress Bar for 20s -->
            <div style="height: 6px; background: var(--slate-100); border-radius: var(--radius-full); overflow: hidden; margin-bottom: 1.25rem;">
                <div id="req-timer-progress" style="width: 100%; height: 100%; background: #10b981; transition: width 1s linear;"></div>
            </div>

            <!-- Fare & Vehicle Banner -->
            <div style="background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: var(--radius-md); padding: 1rem; text-align: center; margin-bottom: 1.25rem;">
                <div style="font-size: 0.75rem; text-transform: uppercase; color: #065f46; font-weight: 700; margin-bottom: 0.25rem;">Estimated Driver Payout</div>
                <div style="display: flex; align-items: baseline; justify-content: center; gap: 0.5rem;">
                    <span style="font-size: 2.2rem; font-weight: 900; color: #047857;" id="req-fare">₹0.00</span>
                    <span id="req-surge-badge" style="display: none; background: #f59e0b; color: #ffffff; font-size: 0.75rem; font-weight: 800; padding: 0.2rem 0.5rem; border-radius: var(--radius-full);">1.4x Surge</span>
                </div>
                <span id="req-vtype" class="brand-badge" style="background: #ffffff; color: #065f46; border: 1px solid #a7f3d0; font-size: 0.75rem;">CAB</span>
            </div>

            <!-- Route Details -->
            <div style="font-size: 0.85rem; margin-bottom: 1.25rem; line-height: 1.6;">
                <div style="display: flex; gap: 0.6rem; margin-bottom: 0.6rem;">
                    <i class="fa-solid fa-circle-dot" style="color: #10b981; margin-top: 4px; font-size: 0.9rem;"></i>
                    <div>
                        <span style="font-size: 0.7rem; color: var(--slate-400); text-transform: uppercase; font-weight: 700; display: block;">Pickup Location</span>
                        <strong style="color: var(--slate-900);" id="req-pickup">--</strong>
                        <div style="font-size: 0.75rem; color: #047857;" id="req-pickup-dist">-- km away</div>
                    </div>
                </div>

                <div style="display: flex; gap: 0.6rem;">
                    <i class="fa-solid fa-location-dot" style="color: var(--danger); margin-top: 4px; font-size: 0.9rem;"></i>
                    <div>
                        <span style="font-size: 0.7rem; color: var(--slate-400); text-transform: uppercase; font-weight: 700; display: block;">Drop-off Destination</span>
                        <strong style="color: var(--slate-900);" id="req-drop">--</strong>
                        <div style="font-size: 0.75rem; color: var(--slate-500);" id="req-trip-dist">-- km trip</div>
                    </div>
                </div>
            </div>

            <!-- Accept & Reject Buttons -->
            <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 0.75rem;">
                <button type="button" id="btn-reject-request" class="btn btn-secondary" style="color: var(--danger); border-color: #fca5a5; font-weight: 700;">
                    <i class="fa-solid fa-xmark"></i> Reject
                </button>
                <button type="button" id="btn-accept-request" class="btn btn-primary" style="background: #10b981; border-color: #059669; font-weight: 800; font-size: 1.05rem;">
                    <i class="fa-solid fa-check"></i> Accept Ride
                </button>
            </div>

        </div>
    </div>

    <!-- Cancellation Reason Modal -->
    <div id="cancel-ride-modal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.7); z-index: 2100; align-items: center; justify-content: center; padding: 1rem;">
        <div class="card" style="max-width: 420px; width: 100%;">
            <h3 style="font-size: 1.15rem; font-weight: 700; margin-bottom: 0.5rem; color: var(--slate-900);">Cancel Ride Request</h3>
            <p style="font-size: 0.825rem; color: var(--slate-500); margin-bottom: 1rem;">
                Free cancellation is allowed before trip starts. The ride will be reassigned to the next optimal driver.
            </p>

            <div class="form-group">
                <label class="form-label" for="cancel-reason-select">Select Reason</label>
                <select id="cancel-reason-select" class="form-control">
                    <option value="Customer unreachable by phone">Customer unreachable by phone</option>
                    <option value="Vehicle mechanical / tyre issue">Vehicle mechanical / tyre issue</option>
                    <option value="Severe road blockage / accident">Severe road blockage / accident</option>
                    <option value="Emergency personal matter">Emergency personal matter</option>
                    <option value="Other driver issue">Other driver issue</option>
                </select>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.5rem; margin-top: 1.25rem;">
                <button type="button" id="btn-close-cancel" class="btn btn-secondary">Go Back</button>
                <button type="button" id="btn-confirm-cancel" class="btn btn-danger">Confirm Cancellation</button>
            </div>
        </div>
    </div>

    <!-- Trip Completed Summary Modal -->
    <div id="completion-summary-modal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.7); z-index: 2200; align-items: center; justify-content: center; padding: 1rem;">
        <div class="card" style="max-width: 400px; width: 100%; text-align: center; border-color: #a7f3d0; background: #ecfdf5;">
            <div style="width: 56px; height: 56px; border-radius: 50%; background: #10b981; color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; margin: 0 auto 0.75rem auto;">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <h3 style="font-size: 1.3rem; font-weight: 800; color: #065f46; margin-bottom: 0.25rem;">Trip Completed!</h3>
            <p style="font-size: 0.85rem; color: #047857; margin-bottom: 1.25rem;">Great job! You have safely completed this trip.</p>

            <div style="background: #ffffff; border: 1px solid #a7f3d0; border-radius: var(--radius-md); padding: 1rem; margin-bottom: 1.25rem;">
                <div style="font-size: 0.75rem; color: var(--slate-500); text-transform: uppercase; font-weight: 700;">Earnings Credited</div>
                <div style="font-size: 2.2rem; font-weight: 900; color: #047857;" id="completion-fare-amount">₹0.00</div>
                <div style="font-size: 0.75rem; color: var(--slate-400);">Status reset to Available & GPS updated to drop-off</div>
            </div>

            <button type="button" id="btn-dismiss-completion" class="btn btn-primary" style="background: #10b981; border-color: #059669; width: 100%; font-weight: 700;">
                <i class="fa-solid fa-arrow-right"></i> Return to Dispatch Radar
            </button>
        </div>
    </div>

    <!-- Toast Notification Container -->
    <div class="toast-container" id="toast-container"></div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        const BASE_URL = <?php echo json_encode($base_url); ?>;
        const CSRF_TOKEN = <?php echo json_encode($csrf_token); ?>;
        const DRIVER_DATA = <?php echo json_encode([
            'id'           => $driverProfile['user_id'],
            'name'         => $driverProfile['name'],
            'plate'        => $driverProfile['plate'],
            'vehicle_type' => $driverProfile['vehicle_type'],
            'lat'          => (float) $driverProfile['lat'],
            'lng'          => (float) $driverProfile['lng'],
            'status'       => $driverProfile['status'],
            'rides_today'  => (int) $driverProfile['rides_today'],
            'rating'       => (float) $driverProfile['rating'],
            'acceptance'   => (float) $driverProfile['acceptance_rate']
        ]); ?>;
    </script>
    <script src="<?php echo $base_url; ?>/assets/js/driver.js"></script>
</body>
</html>
