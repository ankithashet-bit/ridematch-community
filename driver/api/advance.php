<?php
/**
 * RideMatch - API: Advance Active Ride Status
 * POST /driver/api/advance
 * Transitions: accepted -> arriving -> ongoing (start) -> completed
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/driver_auth.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/ride_actions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method Not Allowed', 405);
}

// 1. Authenticate Driver & CSRF
$driver = require_driver_api();
$driverId = (int) $driver['id'];
require_csrf_token();

// 2. Parse Input
$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_POST;

$rideId    = isset($input['ride_id']) ? (int) $input['ride_id'] : 0;
$nextState = strtolower(trim($input['next_state'] ?? ''));
$pin       = trim($input['pin'] ?? '');

if ($rideId <= 0) {
    json_error('Invalid or missing ride_id.');
}

if (!in_array($nextState, ['arriving', 'ongoing', 'start', 'completed', 'complete'])) {
    json_error("Invalid next_state '{$nextState}'. Allowed: arriving, start/ongoing, complete/completed.");
}

$pdo = get_db_connection();

try {
    $res = advance_ride($pdo, $rideId, $nextState, $driverId, $pin);
    json_response($res);
} catch (Exception $e) {
    json_error($e->getMessage(), 400);
}
