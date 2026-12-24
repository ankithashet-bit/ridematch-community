<?php
/**
 * RideMatch - API: Poll Incoming & Active Ride Requests for Logged-In Driver
 * GET /driver/api/requests
 * Polled every 3 seconds by the driver app interface.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/driver_auth.php';
require_once __DIR__ . '/../../config/fare.php';

$driver = require_driver_api();
$driverId = (int) $driver['id'];

$pdo = get_db_connection();

try {
    // 1. Fetch current driver profile and status
    $dStmt = $pdo->prepare("
        SELECT 
            d.user_id, d.vehicle_model, d.plate, 
            COALESCE(d.vehicle_type, 'cab') AS vehicle_type,
            d.status, d.lat, d.lng, d.rating, d.acceptance_rate, d.rides_today,
            u.name, u.phone
        FROM drivers d
        JOIN users u ON d.user_id = u.id
        WHERE d.user_id = :id
    ");
    $dStmt->execute([':id' => $driverId]);
    $driverInfo = $dStmt->fetch();

    if (!$driverInfo) {
        json_error('Driver profile not found.', 404);
    }

    $driverLat = (float) $driverInfo['lat'];
    $driverLng = (float) $driverInfo['lng'];

    // 2. Check for an Active In-Progress Ride ('accepted', 'arriving', 'ongoing')
    $activeStmt = $pdo->prepare("
        SELECT 
            r.id, r.passenger_id, r.pickup_lat, r.pickup_lng, r.pickup_text,
            r.drop_lat, r.drop_lng, r.drop_text, r.distance_km, r.fare,
            r.surge_multiplier, r.pickup_eta_min, r.trip_eta_min, r.status,
            COALESCE(r.vehicle_type, 'cab') AS vehicle_type,
            r.is_pooled, r.created_at, r.updated_at,
            u.name AS passenger_name, u.phone AS passenger_phone
        FROM rides r
        JOIN users u ON r.passenger_id = u.id
        WHERE r.driver_id = :d_id AND r.status IN ('accepted', 'arriving', 'ongoing')
        ORDER BY r.id DESC
        LIMIT 1
    ");
    $activeStmt->execute([':d_id' => $driverId]);
    $activeRide = $activeStmt->fetch();

    if ($activeRide) {
        $activeRide['fare'] = (float) $activeRide['fare'];
        $activeRide['distance_km'] = (float) $activeRide['distance_km'];
        $activeRide['surge_multiplier'] = (float) $activeRide['surge_multiplier'];
        
        // Calculate live distance to pickup or drop depending on state
        if ($activeRide['status'] === 'accepted' || $activeRide['status'] === 'arriving') {
            $activeRide['dist_to_target'] = haversine_distance($driverLat, $driverLng, (float) $activeRide['pickup_lat'], (float) $activeRide['pickup_lng']);
            $activeRide['target_name'] = 'Pickup: ' . $activeRide['pickup_text'];
        } else {
            $activeRide['dist_to_target'] = haversine_distance($driverLat, $driverLng, (float) $activeRide['drop_lat'], (float) $activeRide['drop_lng']);
            $activeRide['target_name'] = 'Destination: ' . $activeRide['drop_text'];
        }
    }

    // 3. If no active in-progress ride, check for Incoming Requested Ride ('requested')
    $incomingRide = null;
    if (!$activeRide && $driverInfo['status'] === 'available') {
        $incomingStmt = $pdo->prepare("
            SELECT 
                r.id, r.passenger_id, r.pickup_lat, r.pickup_lng, r.pickup_text,
                r.drop_lat, r.drop_lng, r.drop_text, r.distance_km, r.fare,
                r.surge_multiplier, r.pickup_eta_min, r.trip_eta_min, r.status,
                COALESCE(r.vehicle_type, 'cab') AS vehicle_type,
                r.is_pooled, r.created_at, r.updated_at,
                u.name AS passenger_name, u.phone AS passenger_phone
            FROM rides r
            JOIN users u ON r.passenger_id = u.id
            WHERE r.driver_id = :d_id AND r.status = 'requested'
            ORDER BY r.id DESC
            LIMIT 1
        ");
        $incomingStmt->execute([':d_id' => $driverId]);
        $incomingRide = $incomingStmt->fetch();

        if ($incomingRide) {
            $incomingRide['fare'] = (float) $incomingRide['fare'];
            $incomingRide['distance_km'] = (float) $incomingRide['distance_km'];
            $incomingRide['surge_multiplier'] = (float) $incomingRide['surge_multiplier'];

            // Compute actual live distance from driver's current position to pickup
            $distToPickup = haversine_distance($driverLat, $driverLng, (float) $incomingRide['pickup_lat'], (float) $incomingRide['pickup_lng']);
            $incomingRide['distance_to_pickup_km'] = $distToPickup;
            $incomingRide['calculated_pickup_eta_min'] = max(1, (int) round(($distToPickup / 25.0) * 60.0 + 1.5));
            
            // Calculate seconds remaining from 20-second window
            $requestTime = strtotime($incomingRide['updated_at'] ?? $incomingRide['created_at']);
            $elapsedSeconds = max(0, time() - $requestTime);
            $secondsRemaining = max(0, 20 - $elapsedSeconds);
            $incomingRide['seconds_remaining'] = $secondsRemaining;
        }
    }

    json_response([
        'driver'        => $driverInfo,
        'has_active'    => ($activeRide !== null),
        'active_ride'   => $activeRide,
        'has_incoming'  => ($incomingRide !== null),
        'incoming_ride' => $incomingRide
    ]);

} catch (Exception $e) {
    json_error('Failed to poll ride requests: ' . $e->getMessage(), 500);
}
