<?php
/**
 * RideMatch - Passenger Ride History
 * /passenger/history.php
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

$passenger = require_passenger();
$base_url = get_base_url();

$pdo = get_db_connection();
$metricsStmt = $pdo->prepare("
    SELECT 
        COUNT(CASE WHEN status = 'completed' THEN 1 END) AS total_completed_rides,
        COALESCE(SUM(CASE WHEN status = 'completed' THEN fare ELSE 0 END), 0) AS total_spent,
        COALESCE(AVG(CASE WHEN status = 'completed' THEN pickup_eta_min ELSE NULL END), 4.2) AS avg_pickup_wait_min
    FROM rides
    WHERE passenger_id = :passenger_id
");
$metricsStmt->execute([':passenger_id' => $passenger['id']]);
$metrics = $metricsStmt->fetch();

$totalRides = (int) $metrics['total_completed_rides'];
$totalSpent = round((float) $metrics['total_spent'], 2);
$avgWaitMin = round((float) $metrics['avg_pickup_wait_min'], 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ride History - RideMatch Mysuru</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🚖</text></svg>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <!-- Simulation Header Bar -->
    <div class="sim-banner">
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <span class="sim-badge"><span class="sim-dot"></span> Mysuru Prototype</span>
            <span>RideMatch Passenger History</span>
        </div>
        <div>
            <span>Mysuru Metro Zone</span>
        </div>
    </div>

    <!-- Navigation Bar -->
    <nav class="navbar">
        <div class="nav-container">
            <a href="<?php echo $base_url; ?>/passenger/book.php" class="brand">
                <i class="fa-solid fa-car-side" style="color: var(--primary);"></i>
                RideMatch
                <span class="brand-badge">Passenger</span>
            </a>
            
            <ul class="nav-links">
                <li><a href="<?php echo $base_url; ?>/passenger/book.php" class="nav-link"><i class="fa-solid fa-map-location-dot"></i> Book Ride</a></li>
                <li><a href="<?php echo $base_url; ?>/passenger/history.php" class="nav-link active"><i class="fa-solid fa-clock-rotate-left"></i> Ride History</a></li>
                <li><a href="<?php echo $base_url; ?>/passenger/impact.php" class="nav-link"><i class="fa-solid fa-chart-line"></i> Impact</a></li>
            </ul>

            <div class="user-menu">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($passenger['name'], 0, 1)); ?>
                </div>
                <div style="display: flex; flex-direction: column; font-size: 0.85rem;">
                    <span style="font-weight: 700; color: var(--slate-900);"><?php echo htmlspecialchars($passenger['name']); ?></span>
                    <span style="font-size: 0.75rem; color: var(--slate-500);">Passenger</span>
                </div>
                <a href="<?php echo $base_url; ?>/passenger/logout.php" class="btn-logout" title="Log out">
                    <i class="fa-solid fa-arrow-right-from-bracket"></i>
                </a>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container">

        <!-- Passenger Metrics Strip -->
        <div class="metrics-strip">
            <div class="metric-card">
                <div class="metric-icon">
                    <i class="fa-solid fa-route"></i>
                </div>
                <div class="metric-info">
                    <span class="metric-label">Completed Rides</span>
                    <span class="metric-value"><?php echo $totalRides; ?></span>
                </div>
            </div>

            <div class="metric-card">
                <div class="metric-icon" style="background: var(--success-light); color: var(--success);">
                    <i class="fa-solid fa-indian-rupee-sign"></i>
                </div>
                <div class="metric-info">
                    <span class="metric-label">Total Spent</span>
                    <span class="metric-value">₹<?php echo number_format($totalSpent, 2); ?></span>
                </div>
            </div>

            <div class="metric-card">
                <div class="metric-icon" style="background: var(--warning-light); color: var(--warning);">
                    <i class="fa-solid fa-stopwatch"></i>
                </div>
                <div class="metric-info">
                    <span class="metric-label">Average Wait</span>
                    <span class="metric-value"><?php echo $avgWaitMin; ?> <span style="font-size: 0.85rem; font-weight: 500; color: var(--slate-500);">min</span></span>
                </div>
            </div>
        </div>

        <!-- History Filter & Table Card -->
        <div class="card">
            <div class="card-header" style="flex-wrap: wrap; gap: 1rem;">
                <div>
                    <h2 class="card-title">Your Ride History</h2>
                    <p style="font-size: 0.85rem; color: var(--slate-500);">View and audit all past bookings and trip timelines</p>
                </div>

                <!-- Status Filter Dropdown -->
                <div style="display: flex; align-items: center; gap: 0.6rem;">
                    <label for="filter-status" style="font-size: 0.85rem; font-weight: 600; color: var(--slate-600);">Filter Status:</label>
                    <select id="filter-status" class="form-control" style="width: auto; padding: 0.4rem 0.8rem; font-size: 0.85rem;">
                        <option value="">All Rides</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="ongoing">Ongoing</option>
                        <option value="requested">Requested</option>
                        <option value="accepted">Accepted</option>
                    </select>
                </div>
            </div>

            <!-- Ride Table -->
            <div class="table-responsive">
                <table class="table" id="history-table">
                    <thead>
                        <tr>
                            <th>Ride ID / Date</th>
                            <th>Vehicle</th>
                            <th>Pickup Location</th>
                            <th>Destination</th>
                            <th>Distance</th>
                            <th>Fare</th>
                            <th>Surge</th>
                            <th>Status</th>
                            <th>Driver</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="history-table-body">
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 2rem; color: var(--slate-500);">
                                <i class="fa-solid fa-spinner fa-spin" style="margin-right: 0.5rem;"></i> Loading ride history...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- Ride Details Modal -->
    <div class="modal-overlay" id="ride-modal">
        <div class="modal-dialog">
            <div class="modal-header">
                <div>
                    <h3 style="font-size: 1.15rem; font-weight: 700; color: var(--slate-900);" id="modal-title">Ride Details</h3>
                    <span style="font-size: 0.775rem; color: var(--slate-500);" id="modal-date">--</span>
                </div>
                <button type="button" class="modal-close" id="modal-close">&times;</button>
            </div>
            <div class="modal-body">
                <!-- Route Summary -->
                <div style="background: var(--slate-50); border: 1px solid var(--slate-200); border-radius: var(--radius-md); padding: 0.9rem; margin-bottom: 1rem;">
                    <div style="display: flex; gap: 0.6rem; margin-bottom: 0.6rem;">
                        <i class="fa-solid fa-circle-dot" style="color: var(--success); margin-top: 3px;"></i>
                        <div>
                            <div style="font-size: 0.725rem; font-weight: 600; color: var(--slate-500); text-transform: uppercase;">Pickup</div>
                            <div style="font-size: 0.875rem; font-weight: 600; color: var(--slate-900);" id="modal-pickup">--</div>
                        </div>
                    </div>
                    <div style="display: flex; gap: 0.6rem;">
                        <i class="fa-solid fa-flag-checkered" style="color: var(--danger); margin-top: 3px;"></i>
                        <div>
                            <div style="font-size: 0.725rem; font-weight: 600; color: var(--slate-500); text-transform: uppercase;">Destination</div>
                            <div style="font-size: 0.875rem; font-weight: 600; color: var(--slate-900);" id="modal-drop">--</div>
                        </div>
                    </div>
                </div>

                <!-- Fare Breakdown -->
                <div style="margin-bottom: 1rem;">
                    <div style="font-size: 0.8rem; font-weight: 700; color: var(--slate-700); text-transform: uppercase; margin-bottom: 0.4rem;">
                        Fare & Pricing Details
                    </div>
                    <div class="fare-row">
                        <span>Vehicle Type:</span>
                        <strong id="modal-vehicle" style="text-transform: uppercase;">--</strong>
                    </div>
                    <div class="fare-row">
                        <span>Distance:</span>
                        <strong id="modal-distance">-- km</strong>
                    </div>
                    <div class="fare-row">
                        <span>Surge Applied:</span>
                        <strong id="modal-surge">1.0x</strong>
                    </div>
                    <div class="fare-row">
                        <span>Pool Ride Discount:</span>
                        <strong id="modal-pool">No</strong>
                    </div>
                    <div class="fare-row total">
                        <span>Total Fare Paid:</span>
                        <span id="modal-fare" style="color: var(--primary); font-size: 1.25rem;">₹--</span>
                    </div>
                </div>

                <!-- Driver Card -->
                <div style="margin-bottom: 1.25rem;" id="modal-driver-box">
                    <div style="font-size: 0.8rem; font-weight: 700; color: var(--slate-700); text-transform: uppercase; margin-bottom: 0.4rem;">
                        Driver Details
                    </div>
                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 0.75rem; border: 1px solid var(--slate-200); border-radius: var(--radius-md);">
                        <div>
                            <strong id="modal-driver-name" style="color: var(--slate-900);">--</strong>
                            <div style="font-size: 0.8rem; color: var(--slate-600);" id="modal-driver-vehicle">--</div>
                        </div>
                        <span class="driver-plate" id="modal-driver-plate">--</span>
                    </div>
                </div>

                <!-- Timeline Audit Events -->
                <div>
                    <div style="font-size: 0.8rem; font-weight: 700; color: var(--slate-700); text-transform: uppercase; margin-bottom: 0.4rem;">
                        Audit Timeline
                    </div>
                    <div class="timeline" id="modal-timeline">
                        <!-- Events loaded dynamically -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        const BASE_URL = <?php echo json_encode($base_url); ?>;
    </script>
    <script src="<?php echo $base_url; ?>/assets/js/history.js"></script>
    <!-- Global Floating SOS Sheet -->
    <script src="<?php echo $base_url; ?>/assets/js/sos_sheet.js"></script>
    <!-- Ride Assistant Voice & Text Chatbot -->
    <script src="<?php echo $base_url; ?>/assets/js/chatbot.js"></script>
</body>
</html>
