<?php
/**
 * RideMatch - API: Cancel Accepted Ride Before Trip Starts
 * POST /driver/api/cancel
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
$reason = trim($input['reason'] ?? '');

if ($rideId <= 0) {
    json_error('Invalid or missing ride_id.');
}

if (empty($reason)) {
    $reason = 'Driver cancellation before pickup';
}

$pdo = get_db_connection();

try {
    $res = cancel_ride_driver($pdo, $rideId, $driverId, $reason);
    json_response($res);
} catch (Exception $e) {
    json_error('Failed to cancel ride: ' . $e->getMessage(), 400);
}
