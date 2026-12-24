<?php
/**
 * RideMatch - API: Trigger Driver Allocation / Reallocation
 * POST /api/allocate.php
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/allocator.php';

$passenger = require_passenger_api();

$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_REQUEST;

$rideId = isset($input['ride_id']) ? (int) $input['ride_id'] : 0;
$action = $input['action'] ?? 'allocate'; // 'allocate' or 'reassign'

if ($rideId <= 0) {
    json_error('Invalid or missing ride_id.');
}

$pdo = get_db_connection();

try {
    if ($action === 'reassign') {
        $result = reassign($pdo, $rideId);
        if ($result) {
            json_response([
                'message' => 'Driver reassigned successfully.',
                'driver'  => $result
            ]);
        } else {
            json_error('No available replacement driver could be found.');
        }
    } else {
        $result = allocate_driver_for_ride($pdo, $rideId);
        if ($result) {
            json_response([
                'message' => 'Driver allocated successfully.',
                'driver'  => $result
            ]);
        } else {
            json_error('No available driver found.');
        }
    }
} catch (Exception $e) {
    json_error('Allocation failed: ' . $e->getMessage(), 500);
}
