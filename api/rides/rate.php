<?php
/**
 * RideMatch - API: Rate Driver & Add Tip
 * POST /api/rides/rate.php
 *
 * Updates driver moving average rating and records tip amount on completed rides.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method Not Allowed. Use POST.', 405);
}

$passenger = require_passenger_api();
$passengerId = (int) $passenger['id'];

$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_POST;

$rideId = isset($input['ride_id']) ? (int) $input['ride_id'] : 0;
$rating = isset($input['rating']) ? (int) $input['rating'] : 0;
$tip    = isset($input['tip_amount']) ? (float) $input['tip_amount'] : (isset($input['tip']) ? (float) $input['tip'] : 0.00);

if ($rideId <= 0) {
    json_error('Invalid ride ID.');
}
if ($rating < 1 || $rating > 5) {
    json_error('Rating must be between 1 and 5 stars.');
}
if ($tip < 0) {
    $tip = 0.00;
}

$pdo = get_db_connection();

try {
    // Verify ride
    $stmt = $pdo->prepare("
        SELECT id, driver_id, status, fare, payment_status 
        FROM rides 
        WHERE id = :id AND passenger_id = :p_id
    ");
    $stmt->execute([':id' => $rideId, ':p_id' => $passengerId]);
    $ride = $stmt->fetch();

    if (!$ride) {
        json_error('Ride not found or access denied.', 404);
    }

    if ($ride['status'] !== 'completed') {
        json_error('Can only rate completed rides.', 400);
    }

    // Save rating and tip on the ride; ensure payment is marked paid upon completion
    $updRide = $pdo->prepare("
        UPDATE rides 
        SET rating = :rating, 
            tip_amount = :tip,
            payment_status = 'paid',
            updated_at = NOW()
        WHERE id = :id
    ");
    $updRide->execute([
        ':rating' => $rating,
        ':tip'    => $tip,
        ':id'     => $rideId
    ]);

    // Update driver's overall rating using moving average
    if (!empty($ride['driver_id'])) {
        $driverId = (int) $ride['driver_id'];

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM rides WHERE driver_id = :d_id AND rating IS NOT NULL");
        $countStmt->execute([':d_id' => $driverId]);
        $ratedRidesCount = (int) $countStmt->fetchColumn();

        $curStmt = $pdo->prepare("SELECT rating FROM drivers WHERE user_id = :d_id");
        $curStmt->execute([':d_id' => $driverId]);
        $currentRating = (float) $curStmt->fetchColumn() ?: 5.00;

        // Moving average formula
        if ($ratedRidesCount <= 1) {
            $newRating = $rating;
        } else {
            $newRating = round((($currentRating * ($ratedRidesCount - 1)) + $rating) / $ratedRidesCount, 2);
        }
        $newRating = max(1.00, min(5.00, $newRating));

        $pdo->prepare("UPDATE drivers SET rating = :r WHERE user_id = :d_id")
            ->execute([':r' => $newRating, ':d_id' => $driverId]);
    }

    // Insert event
    $tipText = ($tip > 0) ? " with a tip of ₹" . number_format($tip, 2) : "";
    $pdo->prepare("INSERT INTO ride_events (ride_id, event_type, message) VALUES (:r_id, 'completed', :msg)")
        ->execute([
            ':r_id' => $rideId,
            ':msg'  => "Passenger rated driver {$rating} stars{$tipText}."
        ]);

    json_response([
        'message' => 'Thank you! Your feedback and rating have been recorded.',
        'rating'  => $rating,
        'tip'     => $tip
    ]);
} catch (Exception $e) {
    json_error('Failed to submit rating: ' . $e->getMessage(), 500);
}
