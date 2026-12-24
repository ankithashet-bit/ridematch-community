<?php
/**
 * RideMatch - API: Respond to Incoming Ride Request (Accept / Reject / Timeout)
 * POST /driver/api/respond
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

$rideId = isset($input['ride_id']) ? (int) $input['ride_id'] : 0;
$action = strtolower(trim($input['action'] ?? ''));

if ($rideId <= 0) {
    json_error('Invalid or missing ride_id.');
}

if (!in_array($action, ['accept', 'reject', 'timeout', 'no_response'])) {
    json_error("Invalid response action '{$action}'. Allowed: accept, reject, timeout, no_response.");
}

$pdo = get_db_connection();

try {
    switch ($action) {
        case 'accept':
            $res = accept_ride($pdo, $rideId, $driverId);
            json_response($res);
            break;

        case 'reject':
            $res = reject_ride($pdo, $rideId, $driverId, 'rejected');
            json_response($res);
            break;

        case 'timeout':
        case 'no_response':
            $res = timeout_ride($pdo, $rideId, $driverId);
            json_response($res);
            break;
    }
} catch (Exception $e) {
    json_error('Failed to process response: ' . $e->getMessage(), 400);
}
