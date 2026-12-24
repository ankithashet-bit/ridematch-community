<?php
/**
 * RideMatch - API: Reset Demo Prototype Data
 * POST /api/demo/reset.php
 *
 * Cancels active passenger rides, restores the 15 Mysuru drivers to their seed positions/statuses,
 * and preserves all seeded ride history.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method Not Allowed', 405);
}

// Authenticate Passenger
$passenger = require_passenger_api();

$pdo = get_db_connection();

try {
    // 1. Cancel all active/in-progress rides created during testing
    $cancelStmt = $pdo->prepare("
        UPDATE rides 
        SET status = 'cancelled'
        WHERE status IN ('requested', 'accepted', 'arriving', 'ongoing')
    ");
    $cancelStmt->execute();

    // 2. Original seed coordinates & status for the 15 drivers
    $seedDrivers = [
        ['id' => 3,  'status' => 'available', 'lat' => 12.3080, 'lng' => 76.6530, 'rides' => 4],
        ['id' => 4,  'status' => 'available', 'lat' => 12.3015, 'lng' => 76.6570, 'rides' => 2],
        ['id' => 5,  'status' => 'available', 'lat' => 12.3120, 'lng' => 76.6490, 'rides' => 5],
        ['id' => 6,  'status' => 'available', 'lat' => 12.3160, 'lng' => 76.6450, 'rides' => 3],
        ['id' => 7,  'status' => 'available', 'lat' => 12.2980, 'lng' => 76.6410, 'rides' => 6],
        ['id' => 8,  'status' => 'available', 'lat' => 12.3150, 'lng' => 76.6300, 'rides' => 1],
        ['id' => 9,  'status' => 'available', 'lat' => 12.3280, 'lng' => 76.6250, 'rides' => 3],
        ['id' => 10, 'status' => 'available', 'lat' => 12.2860, 'lng' => 76.6260, 'rides' => 5],
        ['id' => 11, 'status' => 'available', 'lat' => 12.3025, 'lng' => 76.6660, 'rides' => 2],
        ['id' => 12, 'status' => 'available', 'lat' => 12.3360, 'lng' => 76.6530, 'rides' => 4],
        ['id' => 13, 'status' => 'busy',      'lat' => 12.3050, 'lng' => 76.6320, 'rides' => 5],
        ['id' => 14, 'status' => 'busy',      'lat' => 12.3550, 'lng' => 76.5940, 'rides' => 7],
        ['id' => 15, 'status' => 'available', 'lat' => 12.2780, 'lng' => 76.6690, 'rides' => 4],
        ['id' => 16, 'status' => 'offline',   'lat' => 12.3480, 'lng' => 76.6190, 'rides' => 0],
        ['id' => 17, 'status' => 'offline',   'lat' => 12.2680, 'lng' => 76.6350, 'rides' => 0]
    ];

    $updateDriverStmt = $pdo->prepare("
        UPDATE drivers
        SET status = :status,
            lat = :lat,
            lng = :lng,
            rides_today = :rides,
            updated_at = NOW()
        WHERE user_id = :id
    ");

    foreach ($seedDrivers as $sd) {
        $updateDriverStmt->execute([
            ':status' => $sd['status'],
            ':lat'    => $sd['lat'],
            ':lng'    => $sd['lng'],
            ':rides'  => $sd['rides'],
            ':id'     => $sd['id']
        ]);
    }

    json_response([
        'message' => 'Demo data restored: active rides cancelled and 15 Mysuru drivers reset to seed state.'
    ]);
} catch (Exception $e) {
    json_error('Failed to reset demo data: ' . $e->getMessage());
}
