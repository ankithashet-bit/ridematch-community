<?php
/**
 * RideMatch - Public Tracking JSON API (No Auth Required)
 * GET /api/rides/track.php?token=...
 *
 * Provides real-time read-only telemetry for trip sharing.
 * Never exposes passenger phone/email or driver phone/email.
 * Expired 1 hour after ride completes/cancels.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/fare.php';

$token = trim($_GET['token'] ?? '');
if (empty($token) || strlen($token) !== 32) {
    json_error('Invalid or missing tracking token.', 400);
}

$pdo = get_db_connection();

$stmt = $pdo->prepare("
    SELECT 
        r.id,
        r.pickup_lat,
        r.pickup_lng,
        r.pickup_text,
        r.drop_lat,
        r.drop_lng,
        r.drop_text,
        r.distance_km,
        r.pickup_eta_min,
        r.trip_eta_min,
        r.status,
        COALESCE(r.priority, 'normal') AS priority,
        COALESCE(r.vehicle_type, 'cab') AS vehicle_type,
        COALESCE(r.women_only, 0) AS women_only,
        r.created_at,
        r.updated_at,
        d.user_id AS driver_id,
        d.vehicle_model,
        d.plate,
        COALESCE(d.vehicle_type, 'cab') AS driver_vehicle_type,
        COALESCE(d.women_verified, 0) AS women_verified,
        d.lat AS driver_lat,
        d.lng AS driver_lng,
        d.rating AS driver_rating,
        u.name AS driver_name
    FROM rides r
    LEFT JOIN drivers d ON r.driver_id = d.user_id
    LEFT JOIN users u ON r.driver_id = u.id
    WHERE r.share_token = :token
");
$stmt->execute([':token' => $token]);
$ride = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$ride) {
    json_error('Ride not found with the provided tracking token.', 404);
}

// Check expiration: 1 hour (3600 seconds) after ride ends
$isEnded = in_array($ride['status'], ['completed', 'cancelled']);
$endedSecondsAgo = time() - strtotime($ride['updated_at']);

if ($isEnded && $endedSecondsAgo > 3600) {
    json_response([
        'expired' => true,
        'message' => 'This live tracking link has expired (links expire 1 hour after the ride ends).'
    ]);
}

// Calculate live ETA if driver has coordinates and status is accepted/arriving
$liveEta = (int) $ride['pickup_eta_min'];
if (!empty($ride['driver_lat']) && !empty($ride['driver_lng']) && in_array($ride['status'], ['accepted', 'arriving'])) {
    $distToPickup = haversine_distance((float) $ride['driver_lat'], (float) $ride['driver_lng'], (float) $ride['pickup_lat'], (float) $ride['pickup_lng']);
    $liveEta = max(1, round(($distToPickup / 25.0) * 60.0 + 1.0));
}

// Sanitized safe driver info (NO phone or email)
$safeDriver = null;
if (!empty($ride['driver_id'])) {
    $safeDriver = [
        'name'           => htmlspecialchars($ride['driver_name'] ?? 'Assigned Responder'),
        'vehicle_model'  => htmlspecialchars($ride['vehicle_model'] ?? 'Standard Vehicle'),
        'plate'          => htmlspecialchars($ride['plate'] ?? 'KA-09-XX-0000'),
        'vehicle_type'   => $ride['driver_vehicle_type'],
        'women_verified' => (int) $ride['women_verified'],
        'rating'         => (float) $ride['driver_rating'],
        'lat'            => (float) $ride['driver_lat'],
        'lng'            => (float) $ride['driver_lng']
    ];
}

json_response([
    'expired'     => false,
    'ride'        => [
        'id'             => (int) $ride['id'],
        'status'         => $ride['status'],
        'priority'       => $ride['priority'],
        'vehicle_type'   => $ride['vehicle_type'],
        'women_only'     => (int) $ride['women_only'],
        'pickup_lat'     => (float) $ride['pickup_lat'],
        'pickup_lng'     => (float) $ride['pickup_lng'],
        'pickup_text'    => $ride['pickup_text'],
        'drop_lat'       => (float) $ride['drop_lat'],
        'drop_lng'       => (float) $ride['drop_lng'],
        'drop_text'      => $ride['drop_text'],
        'distance_km'    => (float) $ride['distance_km'],
        'pickup_eta_min' => $liveEta,
        'trip_eta_min'   => (int) $ride['trip_eta_min']
    ],
    'driver'      => $safeDriver
]);
