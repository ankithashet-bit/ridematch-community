<?php
/**
 * RideMatch - API: Live Ride Status & Stepper Telemetry
 * GET /api/rides/status?id=
 *
 * Polled every 3 seconds by /passenger/ride.php.
 * Returns:
 * - Current ride status & stepper state
 * - Assigned driver telemetry & profile
 * - "Why this driver?" Allocation score breakdown
 * - Chronological event timeline from ride_events
 * - Unread passenger notifications
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';

$passenger = require_passenger_api();
$passengerId = (int) $passenger['id'];

$rideId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($rideId <= 0) {
    json_error('Invalid ride ID.');
}

$pdo = get_db_connection();

// Check if optional columns exist for resilience
$hasRidePriority = false;
$hasRideVType = false;
$hasRideWomenOnly = false;
$hasRideSosType = false;
$hasRideShareToken = false;
$hasRideStartPin = false;
$hasRideHospitalId = false;
$hasRideSafetyCheckins = false;

$hasDriverWomenVerified = false;
$hasDriverGender = false;

try {
    $rCols = $pdo->query("SHOW COLUMNS FROM rides")->fetchAll(PDO::FETCH_COLUMN);
    $hasRidePriority       = in_array('priority', $rCols);
    $hasRideVType          = in_array('vehicle_type', $rCols);
    $hasRideWomenOnly      = in_array('women_only', $rCols);
    $hasRideSosType        = in_array('sos_type', $rCols);
    $hasRideShareToken     = in_array('share_token', $rCols);
    $hasRideStartPin       = in_array('start_pin', $rCols);
    $hasRideHospitalId     = in_array('hospital_id', $rCols);
    $hasRideSafetyCheckins = in_array('safety_checkins', $rCols);

    $dCols = $pdo->query("SHOW COLUMNS FROM drivers")->fetchAll(PDO::FETCH_COLUMN);
    $hasDriverWomenVerified = in_array('women_verified', $dCols);
    $hasDriverGender        = in_array('gender', $dCols);
} catch (Exception $e) {}

$prioritySql       = $hasRidePriority ? "COALESCE(r.priority, 'normal') AS priority" : "'normal' AS priority";
$vTypeSql          = $hasRideVType ? "COALESCE(r.vehicle_type, 'cab') AS vehicle_type" : "'cab' AS vehicle_type";
$womenOnlySql      = $hasRideWomenOnly ? "COALESCE(r.women_only, 0) AS women_only" : "0 AS women_only";
$sosTypeSql        = $hasRideSosType ? "r.sos_type" : "NULL AS sos_type";
$shareTokenSql     = $hasRideShareToken ? "r.share_token" : "NULL AS share_token";
$startPinSql       = $hasRideStartPin ? "r.start_pin" : "NULL AS start_pin";
$hospitalIdSql     = $hasRideHospitalId ? "r.hospital_id" : "NULL AS hospital_id";
$safetyCheckinsSql = $hasRideSafetyCheckins ? "COALESCE(r.safety_checkins, 0) AS safety_checkins" : "0 AS safety_checkins";

$driverWomenVerSql = $hasDriverWomenVerified ? "COALESCE(d.women_verified, 0) AS women_verified" : "0 AS women_verified";
$driverGenderSql   = $hasDriverGender ? "COALESCE(d.gender, 'undisclosed') AS gender" : "'undisclosed' AS gender";

// 1. Fetch Ride details (Must belong to current passenger)
$rideStmt = $pdo->prepare("
    SELECT 
        r.id,
        r.passenger_id,
        r.driver_id,
        r.pickup_lat,
        r.pickup_lng,
        r.pickup_text,
        r.drop_lat,
        r.drop_lng,
        r.drop_text,
        r.distance_km,
        r.fare,
        r.surge_multiplier,
        r.pickup_eta_min,
        r.trip_eta_min,
        r.status,
        r.payment_method,
        COALESCE(r.payment_status, 'pending') AS payment_status,
        r.payment_ref,
        r.rating,
        COALESCE(r.tip_amount, 0.00) AS tip_amount,
        r.cancelled_by,
        r.cancel_reason,
        COALESCE(r.cancellation_fee, 0.00) AS cancellation_fee,
        r.driver_offered_at,
        $vTypeSql,
        $prioritySql,
        $womenOnlySql,
        $sosTypeSql,
        $shareTokenSql,
        $startPinSql,
        $hospitalIdSql,
        $safetyCheckinsSql,
        r.is_pooled,
        r.pool_id,
        r.pickup_zone_id,
        r.created_at,
        r.updated_at,
        z.name AS zone_name
    FROM rides r
    LEFT JOIN zones z ON r.pickup_zone_id = z.id
    WHERE r.id = :id AND r.passenger_id = :passenger_id
");
$rideStmt->execute([
    ':id'           => $rideId,
    ':passenger_id' => $passengerId
]);
$ride = $rideStmt->fetch();

if (!$ride) {
    json_error('Ride not found or access denied.', 404);
}

// 2. Fetch Driver info if assigned
$driver = null;
if (!empty($ride['driver_id'])) {
    $driverStmt = $pdo->prepare("
        SELECT 
            d.user_id,
            d.vehicle_model,
            d.plate,
            COALESCE(d.vehicle_type, 'cab') AS vehicle_type,
            $driverWomenVerSql,
            $driverGenderSql,
            d.status,
            d.lat,
            d.lng,
            d.rating,
            d.acceptance_rate,
            d.rides_today,
            u.name,
            u.phone
        FROM drivers d
        JOIN users u ON d.user_id = u.id
        WHERE d.user_id = :driver_id
    ");
    $driverStmt->execute([':driver_id' => $ride['driver_id']]);
    $driver = $driverStmt->fetch();
}

// 3. Fetch Allocation breakdown for "Why this driver?"
$allocationLog = [];
$selectedAllocation = null;

$allocStmt = $pdo->prepare("
    SELECT 
        al.id,
        al.driver_id,
        al.distance_km,
        al.eta_min,
        al.workload_score,
        al.acceptance_score,
        al.idle_score,
        al.total_score,
        al.selected,
        u.name AS driver_name,
        d.vehicle_model,
        COALESCE(d.vehicle_type, 'cab') AS vehicle_type,
        d.plate,
        d.rating,
        d.rides_today,
        d.acceptance_rate
    FROM allocation_log al
    JOIN users u ON al.driver_id = u.id
    JOIN drivers d ON al.driver_id = d.user_id
    WHERE al.ride_id = :ride_id
    ORDER BY al.selected DESC, al.total_score DESC
");
$allocStmt->execute([':ride_id' => $rideId]);
$allocationLog = $allocStmt->fetchAll();

foreach ($allocationLog as $al) {
    if ((int) $al['selected'] === 1) {
        $selectedAllocation = $al;
        break;
    }
}

// 4. Fetch Event Timeline
$eventStmt = $pdo->prepare("
    SELECT id, event_type, message, created_at
    FROM ride_events
    WHERE ride_id = :ride_id
    ORDER BY id ASC
");
$eventStmt->execute([':ride_id' => $rideId]);
$events = $eventStmt->fetchAll();

// 5. Fetch New Unread Notifications for Passenger
$notifStmt = $pdo->prepare("
    SELECT id, ride_id, message, created_at
    FROM notifications
    WHERE user_id = :user_id AND is_read = 0
    ORDER BY id DESC
    LIMIT 5
");
$notifStmt->execute([':user_id' => $passengerId]);
$notifications = $notifStmt->fetchAll();

// Mark fetched notifications as read
if (!empty($notifications)) {
    $notifIds = array_column($notifications, 'id');
    $placeholders = implode(',', array_map('intval', $notifIds));
    $pdo->query("UPDATE notifications SET is_read = 1 WHERE id IN ($placeholders)");
}

// 6. Stepper state calculation
// Step mapping: requested (1) -> accepted (2) -> arriving (3) -> ongoing (4) -> completed (5)
$statusMap = [
    'requested' => 1,
    'accepted'  => 2,
    'arriving'  => 3,
    'ongoing'   => 4,
    'completed' => 5,
    'cancelled' => -1
];
$stepNumber = $statusMap[$ride['status']] ?? 1;

// Offer countdown and timeline details
$offerSeconds = 0;
if ($ride['status'] === 'requested') {
    $refTime = !empty($ride['driver_offered_at']) ? strtotime($ride['driver_offered_at']) : strtotime($ride['created_at']);
    $elapsed = time() - $refTime;
    $offerSeconds = max(1, 15 - ($elapsed % 15));
}

// Compute itemized fare breakdown for transparency & receipts
require_once __DIR__ . '/../../config/fare.php';
$rates = get_fare_rates($pdo);
$fareBreakdown = calculate_fare_breakdown(
    (float) $ride['distance_km'],
    (int) $ride['trip_eta_min'],
    (float) $ride['surge_multiplier'],
    !empty($ride['is_pooled']),
    $ride['vehicle_type'] ?? 'cab',
    $rates
);

json_response([
    'ride'                    => $ride,
    'step_number'             => $stepNumber,
    'driver'                  => $driver,
    'selected_allocation'     => $selectedAllocation,
    'all_candidates'          => $allocationLog,
    'drivers_tried_count'     => max(1, count($allocationLog)),
    'offer_seconds_remaining' => $offerSeconds,
    'fare_breakdown'          => $fareBreakdown,
    'events'                  => $events,
    'notifications'           => $notifications,
    'can_cancel'              => in_array($ride['status'], ['requested', 'accepted', 'arriving'])
]);
