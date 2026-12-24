<?php
/**
 * RideMatch - API: Available Nearby Drivers
 * GET /api/drivers/nearby?lat=&lng=&radius=
 *
 * Polled by frontend every 3 seconds to render live car markers on Leaflet map.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/fare.php';

$lat = isset($_GET['lat']) ? (float) $_GET['lat'] : null;
$lng = isset($_GET['lng']) ? (float) $_GET['lng'] : null;
$radiusKm = isset($_GET['radius']) ? (float) $_GET['radius'] : 15.0;
$vehicleTypeFilter = isset($_GET['vehicle_type']) ? strtolower(trim($_GET['vehicle_type'])) : '';

$pdo = get_db_connection();

// Check if vehicle_type column exists in drivers table (Phase 2 migration resilience)
$hasVehicleTypeCol = false;
try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'vehicle_type'");
    if ($colCheck && $colCheck->fetch()) {
        $hasVehicleTypeCol = true;
    }
} catch (Exception $e) {
    $hasVehicleTypeCol = false;
}

$vTypeSelect = $hasVehicleTypeCol ? "COALESCE(d.vehicle_type, 'cab') AS vehicle_type" : "'cab' AS vehicle_type";

$whereClause = "WHERE d.status = 'available'";
$params = [];
if ($hasVehicleTypeCol && !empty($vehicleTypeFilter) && in_array($vehicleTypeFilter, ['bike', 'auto', 'cab', 'suv'])) {
    $whereClause .= " AND COALESCE(d.vehicle_type, 'cab') = :vtype";
    $params[':vtype'] = $vehicleTypeFilter;
}

// Fetch all currently available drivers with user info & vehicle_type
try {
    $stmt = $pdo->prepare("
        SELECT 
            d.user_id,
            d.vehicle_model,
            d.plate,
            $vTypeSelect,
            d.status,
            d.lat,
            d.lng,
            d.rating,
            d.rides_today,
            u.name,
            u.phone
        FROM drivers d
        JOIN users u ON d.user_id = u.id
        $whereClause
    ");
    $stmt->execute($params);
    $drivers = $stmt->fetchAll();
} catch (Exception $e) {
    $drivers = [];
}
$results = [];

foreach ($drivers as $d) {
    $driverLat = (float) $d['lat'];
    $driverLng = (float) $d['lng'];

    $distKm = null;
    $pickupEta = null;

    if ($lat !== null && $lng !== null) {
        $distKm = haversine_distance($lat, $lng, $driverLat, $driverLng);
        // If outside requested search radius, skip
        if ($distKm > $radiusKm) {
            continue;
        }
        $pickupEta = max(1.0, round(($distKm / 25.0) * 60.0 + 1.0, 1));
    }

    $results[] = [
        'id'            => (int) $d['user_id'],
        'name'          => $d['name'],
        'vehicle_model' => $d['vehicle_model'],
        'vehicle_type'  => $d['vehicle_type'],
        'plate'         => $d['plate'],
        'rating'        => (float) $d['rating'],
        'lat'           => $driverLat,
        'lng'           => $driverLng,
        'distance_km'   => $distKm,
        'pickup_eta'    => $pickupEta,
        'rides_today'   => (int) $d['rides_today']
    ];
}

// Sort by distance if coordinates provided
if ($lat !== null && $lng !== null) {
    usort($results, function($a, $b) {
        return ($a['distance_km'] <=> $b['distance_km']);
    });
}

json_response([
    'count'   => count($results),
    'drivers' => $results
]);
