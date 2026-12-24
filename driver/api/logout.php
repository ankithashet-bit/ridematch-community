<?php
/**
 * RideMatch - API: Driver Logout
 * POST /driver/api/logout or GET
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/driver_auth.php';

$pdo = get_db_connection();
$driver = get_logged_in_driver();

// If logged in, set status to offline (unless on an active ride)
if ($driver) {
    try {
        $activeRideCheck = $pdo->prepare("
            SELECT id FROM rides 
            WHERE driver_id = :d_id AND status IN ('accepted', 'arriving', 'ongoing')
            LIMIT 1
        ");
        $activeRideCheck->execute([':d_id' => $driver['id']]);
        if (!$activeRideCheck->fetch()) {
            $pdo->prepare("UPDATE drivers SET status = 'offline' WHERE user_id = :d_id")
                ->execute([':d_id' => $driver['id']]);
        }
    } catch (Exception $e) {}
}

logout_driver();

if (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'text/html') !== false) {
    header("Location: " . get_base_url() . "/driver/login.php");
    exit;
}

json_response([
    'message'  => 'Logged out successfully.',
    'redirect' => get_base_url() . '/driver/login.php'
]);
