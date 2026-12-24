<?php
/**
 * RideMatch - Driver Ride History & Earnings Analytics
 * /driver/history.php
 */

require_once __DIR__ . '/../config/driver_auth.php';
require_once __DIR__ . '/../config/csrf.php';

$driver = require_driver();
$driverId = (int) $driver['id'];

$pdo = get_db_connection();

// Fetch Driver Details
$dStmt = $pdo->prepare("
    SELECT 
        d.user_id, d.vehicle_model, d.plate, 
        COALESCE(d.vehicle_type, 'cab') AS vehicle_type,
        d.status, d.rating, d.acceptance_rate,
        u.name, u.email
    FROM drivers d
    JOIN users u ON d.user_id = u.id
    WHERE d.user_id = :id
");
$dStmt->execute([':id' => $driverId]);
$driverProfile = $dStmt->fetch();

$csrf_token = get_csrf_token();
$base_url = get_base_url();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ride History & Fare Details - RideMatch Driver</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🚖</text></svg>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Chart.js via CDN -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        .driver-summary-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1.25rem;
            margin-bottom: 1.5rem;
        }
        @media (max-width: 768px) {
            .driver-summary-grid { grid-template-columns: 1fr; }
        }
        .driver-summary-box {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 1.25rem;
            display: flex;
            align-items: center;
            gap: 1.25rem;
            box-shadow: var(--shadow-sm);
        }
        .filter-ribbon {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            padding: 0.85rem 1.25rem;
            margin-bottom: 1.25rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .table-responsive {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: var(--radius-md);
            overflow-x: auto;
            box-shadow: var(--shadow-sm);
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }
        .data-table th {
            background: var(--slate-50);
            padding: 0.85rem 1rem;
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--slate-500);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid var(--slate-200);
        }
        .data-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--slate-100);
            vertical-align: middle;
        }
        .data-table tr:hover {
            background-color: var(--slate-50);
        }
        .breakdown-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.45rem 0;
            font-size: 0.85rem;
            border-bottom: 1px dashed var(--slate-200);
        }
        .breakdown-row:last-child {
            border-bottom: none;
        }
    </style>
</head>
<body>

    <!-- Prototype Header Bar -->
    <div class="sim-banner">
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <span class="sim-badge" style="background: #10b981;"><span class="sim-dot" style="background: #ffffff;"></span> Driver Portal</span>
            <span>RideMatch Algorithmic Dispatch &bull; Partner Earnings & Audit History</span>
        </div>
        <div>
            <span>Mysuru, Karnataka</span>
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
                <li><a href="<?php echo $base_url; ?>/driver/index.php" class="nav-link"><i class="fa-solid fa-tower-broadcast"></i> Dispatch Map</a></li>
                <li><a href="<?php echo $base_url; ?>/driver/history.php" class="nav-link active"><i class="fa-solid fa-clock-rotate-left"></i> Ride History</a></li>
            </ul>

            <div style="display: flex; align-items: center; gap: 0.75rem;">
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
    <div class="container" style="padding-top: 1.5rem; padding-bottom: 3rem;">

        <!-- Section Header -->
        <div style="margin-bottom: 1.5rem;">
            <h1 style="font-size: 1.5rem; font-weight: 800; color: var(--slate-900); margin-bottom: 0.25rem;">
                Ride History & Earnings Audit
            </h1>
            <p style="font-size: 0.85rem; color: var(--slate-500);">
                View complete performance totals, daily payout analytics, and individual trip fare breakdowns.
            </p>
        </div>

        <!-- 3 Summary Metrics Cards -->
        <div class="driver-summary-grid">
            <div class="driver-summary-box">
                <div style="width: 50px; height: 50px; border-radius: var(--radius-md); background: #eef2ff; color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 1.4rem;">
                    <i class="fa-solid fa-car"></i>
                </div>
                <div>
                    <span style="font-size: 0.75rem; text-transform: uppercase; font-weight: 700; color: var(--slate-500);">Total Completed Rides</span>
                    <div style="font-size: 1.6rem; font-weight: 900; color: var(--slate-900);" id="stat-total-rides">--</div>
                </div>
            </div>

            <div class="driver-summary-box">
                <div style="width: 50px; height: 50px; border-radius: var(--radius-md); background: #ecfdf5; color: #10b981; display: flex; align-items: center; justify-content: center; font-size: 1.4rem;">
                    <i class="fa-solid fa-wallet"></i>
                </div>
                <div>
                    <span style="font-size: 0.75rem; text-transform: uppercase; font-weight: 700; color: var(--slate-500);">Total Lifetime Earnings</span>
                    <div style="font-size: 1.6rem; font-weight: 900; color: #065f46;" id="stat-total-earnings">₹--</div>
                </div>
            </div>

            <div class="driver-summary-box">
                <div style="width: 50px; height: 50px; border-radius: var(--radius-md); background: #fffbeb; color: #f59e0b; display: flex; align-items: center; justify-content: center; font-size: 1.4rem;">
                    <i class="fa-solid fa-scale-balanced"></i>
                </div>
                <div>
                    <span style="font-size: 0.75rem; text-transform: uppercase; font-weight: 700; color: var(--slate-500);">Average Fare per Trip</span>
                    <div style="font-size: 1.6rem; font-weight: 900; color: var(--slate-900);" id="stat-avg-fare">₹--</div>
                </div>
            </div>
        </div>

        <!-- Earnings per Day Bar Chart (Chart.js via CDN) -->
        <div class="card" style="margin-bottom: 1.5rem; padding: 1.25rem;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <div>
                    <h3 class="card-title" style="font-size: 1.05rem;">
                        <i class="fa-solid fa-chart-column" style="color: #10b981;"></i> Daily Earnings Trend (Last 7 Days)
                    </h3>
                    <p style="font-size: 0.775rem; color: var(--slate-400); margin: 0;">Earnings earned across Mysuru</p>
                </div>
                <span class="brand-badge" style="background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0;">Chart.js</span>
            </div>
            <div style="height: 220px; width: 100%;">
                <canvas id="earnings-chart"></canvas>
            </div>
        </div>

        <!-- Filter Ribbon -->
        <div class="filter-ribbon">
            <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                <span style="font-size: 0.8rem; font-weight: 700; color: var(--slate-600);"><i class="fa-solid fa-filter"></i> Filters:</span>

                <!-- Date Range Filter -->
                <select id="filter-date" class="form-control" style="width: auto; padding: 0.4rem 0.75rem; font-size: 0.85rem;">
                    <option value="all">All Dates</option>
                    <option value="today">Today Only</option>
                    <option value="7days" selected>Last 7 Days</option>
                    <option value="30days">Last 30 Days</option>
                </select>

                <!-- Status Filter -->
                <select id="filter-status" class="form-control" style="width: auto; padding: 0.4rem 0.75rem; font-size: 0.85rem;">
                    <option value="all">All Statuses</option>
                    <option value="completed">Completed Only</option>
                    <option value="cancelled">Cancelled Only</option>
                </select>
            </div>

            <div style="font-size: 0.775rem; color: var(--slate-500);">
                Click <strong>Details</strong> to view complete fare breakdown & event timeline
            </div>
        </div>

        <!-- Ride History Table -->
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date & Time</th>
                        <th>Pickup Location</th>
                        <th>Drop Location</th>
                        <th>Distance</th>
                        <th>Fare</th>
                        <th>Surge</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody id="history-table-body">
                    <tr id="history-loading-row">
                        <td colspan="9" style="text-align: center; padding: 2.5rem; color: var(--slate-400);">
                            <i class="fa-solid fa-circle-notch fa-spin" style="font-size: 1.5rem; margin-bottom: 0.5rem; display: block; color: #10b981;"></i>
                            Loading ride history records...
                        </td>
                    </tr>
                    <tr id="history-empty-row" style="display: none;">
                        <td colspan="9" style="text-align: center; padding: 2.5rem; color: var(--slate-500);">
                            <i class="fa-solid fa-folder-open" style="font-size: 1.8rem; color: var(--slate-300); margin-bottom: 0.5rem; display: block;"></i>
                            No rides found matching the selected filters.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

    </div>

    <!-- Ride Detail Modal (Fare Breakdown + Event Timeline) -->
    <div id="ride-detail-modal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.75); z-index: 2500; align-items: center; justify-content: center; padding: 1rem;">
        <div class="card" style="max-width: 600px; width: 100%; max-height: 90vh; overflow-y: auto;">
            
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; border-bottom: 1px solid var(--slate-200); padding-bottom: 0.75rem;">
                <div>
                    <h3 style="font-size: 1.15rem; font-weight: 800; color: var(--slate-900); margin-bottom: 0.15rem;">
                        Ride Details <span id="modal-ride-id" style="color: #10b981;">#--</span>
                    </h3>
                    <span style="font-size: 0.75rem; color: var(--slate-500);">RideMatch Trip & Audit Summary</span>
                </div>
                <button type="button" id="btn-close-detail-modal" class="btn btn-secondary" style="padding: 0.35rem 0.65rem;">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div id="modal-loading" style="text-align: center; padding: 2rem;">
                <i class="fa-solid fa-circle-notch fa-spin" style="color: #10b981; font-size: 1.5rem;"></i>
            </div>

            <div id="modal-content" style="display: none;">
                <!-- Passenger & Route Overview -->
                <div style="background: var(--slate-50); border: 1px solid var(--slate-200); border-radius: var(--radius-md); padding: 0.85rem 1rem; margin-bottom: 1.25rem;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                        <div>
                            <span style="font-size: 0.7rem; color: var(--slate-400); text-transform: uppercase; font-weight: 700;">Passenger</span>
                            <div style="font-weight: 700; color: var(--slate-800);" id="modal-passenger-name">--</div>
                        </div>
                        <a href="#" id="modal-passenger-phone" class="btn btn-secondary" style="font-size: 0.75rem; padding: 0.25rem 0.5rem;">
                            <i class="fa-solid fa-phone"></i>
                        </a>
                    </div>
                    <div style="font-size: 0.8rem; line-height: 1.6;">
                        <div><i class="fa-solid fa-circle-dot" style="color: #10b981;"></i> <strong>Pickup:</strong> <span id="modal-pickup">--</span></div>
                        <div><i class="fa-solid fa-location-dot" style="color: var(--danger);"></i> <strong>Drop:</strong> <span id="modal-drop">--</span></div>
                    </div>
                </div>

                <!-- Comprehensive Fare Breakdown Card -->
                <div style="background: #ffffff; border: 1px solid #a7f3d0; border-radius: var(--radius-md); padding: 1rem; margin-bottom: 1.25rem; background: #ecfdf5;">
                    <div style="font-size: 0.8rem; font-weight: 700; color: #065f46; text-transform: uppercase; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.4rem;">
                        <i class="fa-solid fa-receipt"></i> Complete Fare Breakdown
                    </div>
                    
                    <div style="background: #ffffff; padding: 0.75rem; border-radius: var(--radius-sm); border: 1px solid #a7f3d0;">
                        <div class="breakdown-row">
                            <span>Base Fare:</span>
                            <strong id="fb-base-fare">₹0.00</strong>
                        </div>
                        <div class="breakdown-row">
                            <span>Distance Fare (<span id="fb-dist-val">--</span>):</span>
                            <strong id="fb-dist-fare">₹0.00</strong>
                        </div>
                        <div class="breakdown-row">
                            <span>Time Fare (<span id="fb-time-val">--</span>):</span>
                            <strong id="fb-time-fare">₹0.00</strong>
                        </div>
                        <div class="breakdown-row">
                            <span>Subtotal:</span>
                            <strong id="fb-subtotal">₹0.00</strong>
                        </div>
                        <div class="breakdown-row">
                            <span>Dynamic Surge Multiplier:</span>
                            <strong id="fb-surge" style="color: #d97706;">1.00x</strong>
                        </div>
                        <div class="breakdown-row">
                            <span>Payment Method:</span>
                            <strong id="fb-payment-method">CASH</strong>
                        </div>
                        <div class="breakdown-row" style="margin-top: 0.4rem; padding-top: 0.6rem; border-top: 2px solid #a7f3d0; font-size: 1.05rem;">
                            <span style="font-weight: 800; color: #065f46;">Total Earned:</span>
                            <strong style="font-size: 1.25rem; color: #047857;" id="fb-final-fare">₹0.00</strong>
                        </div>
                    </div>
                </div>

                <!-- Chronological Event Timeline -->
                <div>
                    <h4 style="font-size: 0.85rem; font-weight: 700; color: var(--slate-700); text-transform: uppercase; margin-bottom: 0.75rem;">
                        <i class="fa-solid fa-timeline" style="color: var(--primary);"></i> Chronological Event Timeline
                    </h4>
                    <div class="timeline" id="modal-timeline" style="padding-left: 0.5rem;">
                        <!-- Dynamically filled with ride_events -->
                    </div>
                </div>
            </div>

        </div>
    </div>

    <script>
        const BASE_URL = <?php echo json_encode($base_url); ?>;
        const CSRF_TOKEN = <?php echo json_encode($csrf_token); ?>;
    </script>
    <script src="<?php echo $base_url; ?>/assets/js/driver_history.js"></script>
</body>
</html>
