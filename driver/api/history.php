<?php
/**
 * RideMatch - API: Driver Ride History, Daily Chart Data & Ride Details
 * GET /driver/api/history
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/driver_auth.php';
require_once __DIR__ . '/../../config/fare.php';

$driver = require_driver_api();
$driverId = (int) $driver['id'];

$pdo = get_db_connection();

// Check if payment_method column exists in rides table
$hasPaymentMethod = false;
try {
    $c = $pdo->query("SHOW COLUMNS FROM rides LIKE 'payment_method'");
    if ($c && $c->fetch()) $hasPaymentMethod = true;
} catch (Exception $e) {}

$paymentColSql = $hasPaymentMethod ? "COALESCE(r.payment_method, 'Cash') AS payment_method" : "'Cash' AS payment_method";

// Check if single ride detail is requested
$singleRideId = isset($_GET['ride_id']) ? (int) $_GET['ride_id'] : 0;

if ($singleRideId > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                r.id, r.passenger_id, r.pickup_lat, r.pickup_lng, r.pickup_text,
                r.drop_lat, r.drop_lng, r.drop_text, r.distance_km, r.fare,
                r.surge_multiplier, r.pickup_eta_min, r.trip_eta_min, r.status,
                COALESCE(r.vehicle_type, 'cab') AS vehicle_type,
                $paymentColSql, r.is_pooled, r.created_at, r.updated_at,
                u.name AS passenger_name, u.phone AS passenger_phone
            FROM rides r
            JOIN users u ON r.passenger_id = u.id
            WHERE r.id = :r_id AND r.driver_id = :d_id
        ");
        $stmt->execute([':r_id' => $singleRideId, ':d_id' => $driverId]);
        $ride = $stmt->fetch();

        if (!$ride) {
            json_error('Ride not found or access denied.', 404);
        }

        // Fetch Event Timeline
        $eventStmt = $pdo->prepare("
            SELECT id, event_type, message, created_at
            FROM ride_events
            WHERE ride_id = :r_id
            ORDER BY id ASC
        ");
        $eventStmt->execute([':r_id' => $singleRideId]);
        $events = $eventStmt->fetchAll();

        // Calculate detailed fare breakdown
        $rates = get_fare_rates($pdo);
        $fareBreakdown = calculate_fare_breakdown(
            (float) $ride['distance_km'],
            (int) $ride['trip_eta_min'],
            (float) $ride['surge_multiplier'],
            (bool) $ride['is_pooled'],
            $ride['vehicle_type'],
            $rates
        );

        // Ensure final_fare matches actual charged fare if already recorded
        $fareBreakdown['recorded_fare'] = (float) $ride['fare'];

        json_response([
            'ride'           => $ride,
            'events'         => $events,
            'fare_breakdown' => $fareBreakdown
        ]);

    } catch (Exception $e) {
        json_error('Failed to fetch ride detail: ' . $e->getMessage(), 500);
    }
}

// Otherwise, list rides with filters & chart data
$statusFilter = strtolower(trim($_GET['status'] ?? 'all'));
$dateRange    = strtolower(trim($_GET['date_range'] ?? 'all'));

$where = ["r.driver_id = :d_id"];
$params = [':d_id' => $driverId];

if ($statusFilter === 'completed') {
    $where[] = "r.status = 'completed'";
} elseif ($statusFilter === 'cancelled') {
    $where[] = "r.status = 'cancelled'";
} else {
    // Exclude requested unless completed/cancelled/ongoing/arriving/accepted
    $where[] = "r.status IN ('completed', 'cancelled', 'ongoing', 'arriving', 'accepted')";
}

if ($dateRange === 'today') {
    $where[] = "DATE(r.created_at) = CURDATE()";
} elseif ($dateRange === '7days') {
    $where[] = "r.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
} elseif ($dateRange === '30days') {
    $where[] = "r.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
}

$whereSql = implode(' AND ', $where);

try {
    // 1. Fetch Filtered Rides
    $listStmt = $pdo->prepare("
        SELECT 
            r.id, r.passenger_id, r.pickup_text, r.drop_text,
            r.distance_km, r.fare, r.surge_multiplier, r.status,
            COALESCE(r.vehicle_type, 'cab') AS vehicle_type,
            $paymentColSql, r.created_at, r.updated_at,
            u.name AS passenger_name
        FROM rides r
        JOIN users u ON r.passenger_id = u.id
        WHERE {$whereSql}
        ORDER BY r.id DESC
        LIMIT 100
    ");
    $listStmt->execute($params);
    $rides = $listStmt->fetchAll();

    // 2. Compute Summary Totals for Completed Rides
    $summaryStmt = $pdo->prepare("
        SELECT 
            COUNT(*) AS total_rides,
            COALESCE(SUM(fare), 0) AS total_earnings
        FROM rides r
        WHERE r.driver_id = :d_id AND r.status = 'completed'
    ");
    $summaryStmt->execute([':d_id' => $driverId]);
    $summary = $summaryStmt->fetch();

    $totalRides = (int) ($summary['total_rides'] ?? 0);
    $totalEarnings = (float) ($summary['total_earnings'] ?? 0);
    $avgFare = $totalRides > 0 ? round($totalEarnings / $totalRides, 2) : 0.00;

    // 3. Compute Daily Earnings for Chart (Last 7 Days)
    $chartStmt = $pdo->prepare("
        SELECT 
            DATE(r.created_at) AS ride_date,
            DATE_FORMAT(r.created_at, '%d %b') AS date_label,
            COUNT(*) AS ride_count,
            COALESCE(SUM(fare), 0) AS daily_earnings
        FROM rides r
        WHERE r.driver_id = :d_id 
          AND r.status = 'completed'
          AND r.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
        GROUP BY DATE(r.created_at), DATE_FORMAT(r.created_at, '%d %b')
        ORDER BY ride_date ASC
    ");
    $chartStmt->execute([':d_id' => $driverId]);
    $rawChartRows = $chartStmt->fetchAll();

    // Fill all 7 days even if 0 earnings
    $chartMap = [];
    foreach ($rawChartRows as $row) {
        $chartMap[$row['ride_date']] = [
            'date'     => $row['ride_date'],
            'label'    => $row['date_label'],
            'rides'    => (int) $row['ride_count'],
            'earnings' => (float) $row['daily_earnings']
        ];
    }

    $chartData = [];
    for ($i = 6; $i >= 0; $i--) {
        $ts = strtotime("-{$i} days");
        $dStr = date('Y-m-d', $ts);
        $dLabel = date('d M', $ts);

        if (isset($chartMap[$dStr])) {
            $chartData[] = $chartMap[$dStr];
        } else {
            $chartData[] = [
                'date'     => $dStr,
                'label'    => $dLabel,
                'rides'    => 0,
                'earnings' => 0.00
            ];
        }
    }

    json_response([
        'rides'          => $rides,
        'total_rides'    => $totalRides,
        'total_earnings' => $totalEarnings,
        'average_fare'   => $avgFare,
        'chart_data'     => $chartData
    ]);

} catch (Exception $e) {
    json_error('Failed to load ride history: ' . $e->getMessage(), 500);
}
