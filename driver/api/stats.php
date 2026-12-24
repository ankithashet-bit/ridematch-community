<?php
/**
 * RideMatch - API: Driver Dashboard & Summary Statistics
 * GET /driver/api/stats
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/driver_auth.php';

$driver = require_driver_api();
$driverId = (int) $driver['id'];

$pdo = get_db_connection();

try {
    // 1. Fetch Driver Profile Details
    $stmt = $pdo->prepare("
        SELECT 
            d.user_id, d.vehicle_model, d.plate,
            COALESCE(d.vehicle_type, 'cab') AS vehicle_type,
            d.status, d.lat, d.lng, d.rating, d.acceptance_rate, d.rides_today,
            u.name, u.email, u.phone
        FROM drivers d
        JOIN users u ON d.user_id = u.id
        WHERE d.user_id = :id
    ");
    $stmt->execute([':id' => $driverId]);
    $profile = $stmt->fetch();

    if (!$profile) {
        json_error('Driver record not found.', 404);
    }

    // 2. Compute Today's Stats
    $todayStmt = $pdo->prepare("
        SELECT 
            COUNT(*) AS completed_today,
            COALESCE(SUM(fare), 0) AS earnings_today
        FROM rides
        WHERE driver_id = :d_id 
          AND status = 'completed'
          AND DATE(updated_at) = CURDATE()
    ");
    $todayStmt->execute([':d_id' => $driverId]);
    $todayStats = $todayStmt->fetch();

    // 3. Compute Lifetime Totals
    $totalStmt = $pdo->prepare("
        SELECT 
            COUNT(*) AS total_rides,
            COALESCE(SUM(fare), 0) AS total_earnings
        FROM rides
        WHERE driver_id = :d_id 
          AND status = 'completed'
    ");
    $totalStmt->execute([':d_id' => $driverId]);
    $totalStats = $totalStmt->fetch();

    $ridesToday = max((int) $profile['rides_today'], (int) ($todayStats['completed_today'] ?? 0));
    $earningsToday = (float) ($todayStats['earnings_today'] ?? 0);
    $totalRides = (int) ($totalStats['total_rides'] ?? 0);
    $totalEarnings = (float) ($totalStats['total_earnings'] ?? 0);
    $avgFare = $totalRides > 0 ? round($totalEarnings / $totalRides, 2) : 0.00;

    json_response([
        'driver'           => $profile,
        'rides_today'      => $ridesToday,
        'earnings_today'   => $earningsToday,
        'acceptance_rate'  => (float) $profile['acceptance_rate'],
        'rating'           => (float) $profile['rating'],
        'status'           => $profile['status'],
        'total_rides'      => $totalRides,
        'total_earnings'   => $totalEarnings,
        'average_fare'     => $avgFare
    ]);

} catch (Exception $e) {
    json_error('Failed to load stats: ' . $e->getMessage(), 500);
}
