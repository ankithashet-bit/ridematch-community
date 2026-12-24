<?php
/**
 * RideMatch - Driver Logout Action
 */

require_once __DIR__ . '/../config/driver_auth.php';

$pdo = get_db_connection();
$driver = get_logged_in_driver();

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
header("Location: " . get_base_url() . "/driver/login.php");
exit;
