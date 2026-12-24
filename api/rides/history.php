<?php
/**
 * RideMatch - API: Passenger Ride History & Metrics Strip
 * GET /api/rides/history?status=&limit=&offset=
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';

$passenger = require_passenger_api();
$passengerId = (int) $passenger['id'];

$status = isset($_GET['status']) ? trim($_GET['status']) : '';
$limit  = isset($_GET['limit']) ? max(1, min(100, (int) $_GET['limit'])) : 50;
$offset = isset($_GET['offset']) ? max(0, (int) $_GET['offset']) : 0;

$pdo = get_db_connection();

// Check optional columns defensively
$hasRideVType = false;
$hasRidePriority = false;
$hasRideWomenOnly = false;
$hasDriverVType = false;
try {
    $rCols = $pdo->query("SHOW COLUMNS FROM rides")->fetchAll(PDO::FETCH_COLUMN);
    $hasRideVType = in_array('vehicle_type', $rCols);
    $hasRidePriority = in_array('priority', $rCols);
    $hasRideWomenOnly = in_array('women_only', $rCols);
    $dCols = $pdo->query("SHOW COLUMNS FROM drivers")->fetchAll(PDO::FETCH_COLUMN);
    $hasDriverVType = in_array('vehicle_type', $dCols);
} catch (Exception $e) {}

$vTypeSql = $hasRideVType ? "COALESCE(r.vehicle_type, 'cab') AS vehicle_type" : "'cab' AS vehicle_type";
$prioritySql = $hasRidePriority ? "COALESCE(r.priority, 'normal') AS priority" : "'normal' AS priority";
$womenOnlySql = $hasRideWomenOnly ? "COALESCE(r.women_only, 0) AS women_only" : "0 AS women_only";
$driverVTypeSql = $hasDriverVType ? "COALESCE(d.vehicle_type, 'cab') AS driver_vehicle_type" : "'cab' AS driver_vehicle_type";

// 1. Calculate Dashboard Metrics Strip for Current Passenger
$metricsStmt = $pdo->prepare("
    SELECT 
        COUNT(CASE WHEN status = 'completed' THEN 1 END) AS total_completed_rides,
        COUNT(*) AS total_rides,
        COALESCE(SUM(CASE WHEN status = 'completed' THEN fare ELSE 0 END), 0) AS total_spent,
        COALESCE(AVG(CASE WHEN status = 'completed' THEN pickup_eta_min ELSE NULL END), 4.2) AS avg_pickup_wait_min
    FROM rides
    WHERE passenger_id = :passenger_id
");
$metricsStmt->execute([':passenger_id' => $passengerId]);
$metrics = $metricsStmt->fetch();

// 2. Fetch Filtered Ride History
$params = [':passenger_id' => $passengerId];
$whereStatus = '';

if (!empty($status) && in_array($status, ['completed', 'cancelled', 'ongoing', 'arriving', 'accepted', 'requested'])) {
    $whereStatus = "AND r.status = :status";
    $params[':status'] = $status;
}

$sql = "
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
        $vTypeSql,
        $prioritySql,
        $womenOnlySql,
        r.is_pooled,
        r.pool_id,
        r.created_at,
        r.updated_at,
        u.name AS driver_name,
        d.vehicle_model,
        $driverVTypeSql,
        d.plate,
        d.rating AS driver_rating
    FROM rides r
    LEFT JOIN users u ON r.driver_id = u.id
    LEFT JOIN drivers d ON r.driver_id = d.user_id
    WHERE r.passenger_id = :passenger_id
      $whereStatus
    ORDER BY r.id DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rides = $stmt->fetchAll();

json_response([
    'metrics' => [
        'total_completed_rides' => (int) $metrics['total_completed_rides'],
        'total_rides'           => (int) $metrics['total_rides'],
        'total_spent'           => round((float) $metrics['total_spent'], 2),
        'avg_pickup_wait_min'   => round((float) $metrics['avg_pickup_wait_min'], 1)
    ],
    'count'   => count($rides),
    'rides'   => $rides
]);
