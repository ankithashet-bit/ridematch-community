<?php
/**
 * RideMatch - API: Update Driver GPS Telemetry Location
 * POST /driver/api/location
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/driver_auth.php';
require_once __DIR__ . '/../../config/csrf.php';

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

$lat = isset($input['lat']) ? (float) $input['lat'] : null;
$lng = isset($input['lng']) ? (float) $input['lng'] : null;
$isSimulated = !empty($input['is_simulated']) ? 1 : 0;

if ($lat === null || $lng === null || $lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
    json_error('Invalid GPS coordinates provided.', 400);
}

$pdo = get_db_connection();

try {
    // 3. Update driver coordinates in database
    $stmt = $pdo->prepare("
        UPDATE drivers 
        SET lat = :lat, lng = :lng, updated_at = NOW()
        WHERE user_id = :d_id
    ");
    $stmt->execute([
        ':lat'  => $lat,
        ':lng'  => $lng,
        ':d_id' => $driverId
    ]);

    json_response([
        'message'      => 'Driver GPS location updated.',
        'lat'          => $lat,
        'lng'          => $lng,
        'is_simulated' => (bool) $isSimulated
    ]);

} catch (Exception $e) {
    json_error('Failed to update GPS telemetry: ' . $e->getMessage(), 500);
}
