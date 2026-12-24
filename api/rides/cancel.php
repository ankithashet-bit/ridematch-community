<?php
/**
 * RideMatch - API: Cancel Ride
 * POST /api/rides/cancel
 *
 * Cancellation policy: Allowed before ride status transitions to 'ongoing'.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method Not Allowed', 405);
}

$passenger = require_passenger_api();
$passengerId = (int) $passenger['id'];

$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_POST;

$rideId = isset($input['ride_id']) ? (int) $input['ride_id'] : 0;
$reason = trim($input['reason'] ?? 'Passenger request');

if ($rideId <= 0) {
    json_error('Invalid ride ID.');
}

$pdo = get_db_connection();

// Fetch Ride
$stmt = $pdo->prepare("
    SELECT id, passenger_id, driver_id, status, created_at,
           TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed_sec
    FROM rides 
    WHERE id = :id AND passenger_id = :passenger_id
");
$stmt->execute([
    ':id'           => $rideId,
    ':passenger_id' => $passengerId
]);
$ride = $stmt->fetch();

if (!$ride) {
    json_error('Ride not found or access denied.', 404);
}

// Check if cancellation is permitted
if ($ride['status'] === 'ongoing') {
    json_error('Cannot cancel a ride that is already in progress.', 400);
}
if ($ride['status'] === 'completed') {
    json_error('Cannot cancel a completed ride.', 400);
}
if ($ride['status'] === 'cancelled') {
    json_error('This ride has already been cancelled.', 400);
}

// Cancellation fee rule: Free within 2 minutes of booking, ₹30 fee thereafter
$secondsSinceCreated = isset($ride['elapsed_sec']) ? (int)$ride['elapsed_sec'] : (time() - strtotime($ride['created_at']));
$cancellationFee = ($secondsSinceCreated > 120) ? 30.00 : 0.00;

try {
    $pdo->beginTransaction();

    // 1. Update ride status with cancellation details
    $updateStmt = $pdo->prepare("
        UPDATE rides 
        SET status = 'cancelled',
            cancelled_by = 'passenger',
            cancel_reason = :reason,
            cancellation_fee = :fee,
            updated_at = NOW() 
        WHERE id = :id
    ");
    $updateStmt->execute([
        ':id'     => $rideId,
        ':reason' => $reason,
        ':fee'    => $cancellationFee
    ]);

    // 2. Free up driver if assigned
    if (!empty($ride['driver_id'])) {
        $driverStmt = $pdo->prepare("
            UPDATE drivers 
            SET status = 'available' 
            WHERE user_id = :driver_id AND status = 'busy'
        ");
        $driverStmt->execute([':driver_id' => $ride['driver_id']]);
    }

    // 3. Write event
    $feeText = ($cancellationFee > 0) ? " Cancellation fee applied: ₹{$cancellationFee}." : " Free cancellation (within 2 min).";
    $eventStmt = $pdo->prepare("
        INSERT INTO ride_events (ride_id, event_type, message)
        VALUES (:ride_id, 'cancelled', :message)
    ");
    $eventStmt->execute([
        ':ride_id' => $rideId,
        ':message' => "Ride was cancelled by passenger. Reason: {$reason}.{$feeText}"
    ]);

    // 4. Passenger notification
    $notifStmt = $pdo->prepare("
        INSERT INTO notifications (user_id, ride_id, message)
        VALUES (:user_id, :ride_id, :message)
    ");
    $notifStmt->execute([
        ':user_id' => $passengerId,
        ':ride_id' => $rideId,
        ':message' => "Your ride #{$rideId} has been successfully cancelled."
    ]);

    $pdo->commit();

    json_response([
        'message' => 'Ride cancelled successfully.',
        'ride_id' => $rideId,
        'status'  => 'cancelled'
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_error('Failed to cancel ride: ' . $e->getMessage(), 500);
}
