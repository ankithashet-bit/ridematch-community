<?php
/**
 * RideMatch - API: Toggle Driver Online / Offline Status
 * POST /driver/api/status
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

$pdo = get_db_connection();

// Check if updating women_only_mode
if (isset($input['women_only_mode'])) {
    $mode = !empty($input['women_only_mode']) ? 1 : 0;
    try {
        $stmt = $pdo->prepare("UPDATE drivers SET women_only_mode = :m, updated_at = NOW() WHERE user_id = :did");
        $stmt->execute([':m' => $mode, ':did' => $driverId]);
        json_response([
            'message' => $mode ? 'Women-only mode enabled: You will only receive requests for verified women-only rides.' : 'Women-only mode disabled: You will receive all eligible ride requests.',
            'women_only_mode' => $mode
        ]);
    } catch (Exception $e) {
        json_error('Failed to update women only mode: ' . $e->getMessage(), 500);
    }
}

$newStatus = strtolower(trim($input['status'] ?? ''));

if (!in_array($newStatus, ['available', 'offline'])) {
    json_error("Invalid status '{$newStatus}'. Allowed values: 'available' (online), 'offline'.");
}

$pdo = get_db_connection();

try {
    // 3. Validation: Cannot go offline while on an active ride
    if ($newStatus === 'offline') {
        $activeCheck = $pdo->prepare("
            SELECT id, status 
            FROM rides 
            WHERE driver_id = :d_id AND status IN ('requested', 'accepted', 'arriving', 'ongoing')
            LIMIT 1
        ");
        $activeCheck->execute([':d_id' => $driverId]);
        $activeRide = $activeCheck->fetch();

        if ($activeRide) {
            json_error("Cannot switch to offline while you are assigned to an active ride (#{$activeRide['id']}, {$activeRide['status']}).", 400);
        }
    }

    // 4. Update status in database
    $stmt = $pdo->prepare("
        UPDATE drivers 
        SET status = :status, updated_at = NOW()
        WHERE user_id = :d_id
    ");
    $stmt->execute([
        ':status' => $newStatus,
        ':d_id'   => $driverId
    ]);

    json_response([
        'message' => $newStatus === 'available' ? 'You are now ONLINE and ready to receive ride requests.' : 'You are now OFFLINE.',
        'status'  => $newStatus
    ]);

} catch (Exception $e) {
    json_error('Failed to update status: ' . $e->getMessage(), 500);
}
