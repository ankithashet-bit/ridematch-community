<?php
/**
 * RideMatch - API: Passenger Notifications
 * GET /api/notifications
 * POST /api/notifications (mark read)
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';

$passenger = require_passenger_api();
$passengerId = (int) $passenger['id'];
$pdo = get_db_connection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Mark notifications as read
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: $_POST;
    
    if (!empty($input['id'])) {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :user_id");
        $stmt->execute([':id' => (int) $input['id'], ':user_id' => $passengerId]);
    } else {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $passengerId]);
    }
    
    json_response(['message' => 'Notifications marked as read.']);
}

// GET: Fetch recent notifications
$stmt = $pdo->prepare("
    SELECT id, ride_id, message, is_read, created_at
    FROM notifications
    WHERE user_id = :user_id
    ORDER BY id DESC
    LIMIT 20
");
$stmt->execute([':user_id' => $passengerId]);
$notifications = $stmt->fetchAll();

$unreadCount = 0;
foreach ($notifications as $n) {
    if ((int) $n['is_read'] === 0) {
        $unreadCount++;
    }
}

json_response([
    'unread_count'  => $unreadCount,
    'notifications' => $notifications
]);
