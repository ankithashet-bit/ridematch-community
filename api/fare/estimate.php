<?php
/**
 * RideMatch - API: Fare & Dynamic Surge Estimation for All Vehicle Types
 * POST /api/fare/estimate
 *
 * Accepts pickup and dropoff coordinates and optional is_pooled toggle.
 * Computes in one response:
 * - Trip distance (km) & Trip ETA (mins)
 * - Pickup zone ID & dynamic surge multiplier
 * - Multi-tier vehicle estimates: Bike, Auto, Cab, SUV
 * - For each type: icon, label, capacity, base fare, standard fare, pooled fare,
 *   available drivers count nearby, nearest driver pickup ETA, and availability status.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/fare.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method Not Allowed. Use POST.', 405);
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_POST;

$pickupLat = isset($input['pickup_lat']) ? (float) $input['pickup_lat'] : null;
$pickupLng = isset($input['pickup_lng']) ? (float) $input['pickup_lng'] : null;
$dropLat   = isset($input['drop_lat']) ? (float) $input['drop_lat'] : null;
$dropLng   = isset($input['drop_lng']) ? (float) $input['drop_lng'] : null;
$isPooled  = !empty($input['is_pooled']);
$womenOnly = !empty($input['women_only']);

if ($pickupLat === null || $pickupLng === null || $dropLat === null || $dropLng === null) {
    json_error('Missing coordinates. pickup_lat, pickup_lng, drop_lat, and drop_lng are required.');
}

$pdo = get_db_connection();

// 1. Calculate trip distance & trip ETA (prefer road routing distance/ETA if provided)
$clientDist = isset($input['distance_km']) ? (float) $input['distance_km'] : null;
$clientEta  = isset($input['trip_eta_min']) ? (int) $input['trip_eta_min'] : null;

if ($clientDist !== null && $clientDist > 0) {
    $distanceKm = round($clientDist, 2);
    $tripEtaMin = ($clientEta !== null && $clientEta > 0) ? $clientEta : estimate_trip_eta_minutes($distanceKm);
} else {
    $distanceKm = haversine_distance($pickupLat, $pickupLng, $dropLat, $dropLng);
    $tripEtaMin = estimate_trip_eta_minutes($distanceKm);
}

// 2. Identify Zone & Surge Multiplier
$zone = find_zone_by_coordinates($pdo, $pickupLat, $pickupLng);
$zoneId = $zone ? (int) $zone['id'] : null;
$zoneName = $zone ? $zone['name'] : 'Mysuru Central Metro';
$surgeDetails = $zoneId ? get_zone_surge_details($pdo, $zoneId) : [
    'surge_multiplier'    => 1.00,
    'demand_supply_ratio' => 1.00,
    'predicted_demand'    => 1.0,
    'available_drivers'   => 1,
    'surge_reason'        => 'Normal rates apply.',
    'demand_level'        => 'low',
    'is_ai_driven'        => false
];
$surgeMultiplier = $surgeDetails['surge_multiplier'];

// 3. Fetch all currently available drivers with their vehicle_types and coordinates
$hasVTypeCol = false;
try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'vehicle_type'");
    if ($colCheck && $colCheck->fetch()) {
        $hasVTypeCol = true;
    }
} catch (Exception $e) {
    $hasVTypeCol = false;
}

$vColSelect = $hasVTypeCol ? "COALESCE(vehicle_type, 'cab')" : "'cab'";

$womenFilter = "";
if ($womenOnly) {
    $hasWomenVer = false;
    $hasGender = false;
    try {
        $c1 = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'women_verified'");
        if ($c1 && $c1->fetch()) $hasWomenVer = true;
        $c2 = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'gender'");
        if ($c2 && $c2->fetch()) $hasGender = true;
    } catch (Exception $e) {}

    if ($hasWomenVer) $womenFilter .= " AND women_verified = 1";
    if ($hasGender)   $womenFilter .= " AND gender = 'female'";
}

try {
    $driverStmt = $pdo->query("
        SELECT lat, lng, $vColSelect AS vehicle_type 
        FROM drivers 
        WHERE status = 'available' $womenFilter
    ");
    $availableDrivers = $driverStmt ? $driverStmt->fetchAll() : [];
} catch (Exception $e) {
    $availableDrivers = [];
}

// Group drivers by vehicle type
$driversByType = [
    'bike' => [],
    'auto' => [],
    'cab'  => [],
    'suv'  => []
];

foreach ($availableDrivers as $d) {
    $vType = strtolower($d['vehicle_type']);
    if (isset($driversByType[$vType])) {
        $driversByType[$vType][] = $d;
    }
}

// 4. Load configured fare rates from DB
$rates = get_fare_rates($pdo);

// 5. Build estimate for each vehicle type
$vehicleEstimates = [];
$allVehicleTypes = ['bike', 'auto', 'cab', 'suv'];

foreach ($allVehicleTypes as $vType) {
    $typeRate = $rates[$vType] ?? [
        'base_fare' => 40.0,
        'per_km'    => 12.0,
        'per_min'   => 1.5,
        'capacity'  => 4,
        'icon'      => 'fa-car',
        'label'     => ucfirst($vType)
    ];

    $typeDrivers = $driversByType[$vType] ?? [];
    $driverCount = count($typeDrivers);

    // Compute nearest driver distance and ETA for this specific type
    $nearestDist = null;
    $nearestEta = null;

    if ($driverCount > 0) {
        $minDist = PHP_FLOAT_MAX;
        foreach ($typeDrivers as $td) {
            $dist = haversine_distance($pickupLat, $pickupLng, (float) $td['lat'], (float) $td['lng']);
            if ($dist < $minDist) {
                $minDist = $dist;
            }
        }
        if ($minDist !== PHP_FLOAT_MAX) {
            $nearestDist = $minDist;
            $nearestEta = (int) max(1, round(($minDist / 25.0) * 60.0 + 1.0));
        }
    }

    // Compute fares for this type
    $standardBreakdown = calculate_fare_breakdown($distanceKm, $tripEtaMin, $surgeMultiplier, false, $vType, $rates);
    $pooledBreakdown   = calculate_fare_breakdown($distanceKm, $tripEtaMin, $surgeMultiplier, true, $vType, $rates);
    $activeBreakdown   = $isPooled ? $pooledBreakdown : $standardBreakdown;

    $isAvailable = ($driverCount > 0);
    $unavailableReason = $isAvailable ? null : ($womenOnly ? "No verified women drivers nearby for this type. Try another type or a standard ride." : "No {$typeRate['label']} available nearby");
    $extraSurgeAmount = round(max(0, $activeBreakdown['final_fare'] - $activeBreakdown['subtotal']), 2);

    $vehicleEstimates[$vType] = [
        'vehicle_type'            => $vType,
        'label'                   => $typeRate['label'],
        'capacity'                => $typeRate['capacity'],
        'icon'                    => $typeRate['icon'],
        'base_fare'               => $activeBreakdown['base_fare'],
        'distance_fare'           => $activeBreakdown['distance_fare'],
        'time_fare'               => $activeBreakdown['time_fare'],
        'subtotal'                => $activeBreakdown['subtotal'],
        'extra_surge_amount'      => $extraSurgeAmount,
        'standard_fare'           => $standardBreakdown['final_fare'],
        'pooled_fare'             => $pooledBreakdown['final_fare'],
        'final_fare'              => $activeBreakdown['final_fare'],
        'is_available'            => $isAvailable,
        'unavailable_reason'      => $unavailableReason,
        'available_drivers_count' => $driverCount,
        'nearest_driver_dist'     => $nearestDist,
        'nearest_driver_eta'      => $nearestEta
    ];
}

// Default/Cab fallback for top-level backward compatibility
$defaultCab = $vehicleEstimates['cab'];
$defaultExtraSurge = round(max(0, $defaultCab['final_fare'] - $defaultCab['subtotal']), 2);

json_response([
    'distance_km'          => $distanceKm,
    'trip_eta_min'         => $tripEtaMin,
    'zone_id'              => $zoneId,
    'zone_name'            => $zoneName,
    'surge_multiplier'     => $surgeMultiplier,
    'surge_reason'         => $surgeDetails['surge_reason'] ?? 'Normal demand conditions.',
    'surge_extra_amount'   => $defaultExtraSurge,
    'demand_supply_ratio'  => $surgeDetails['demand_supply_ratio'] ?? 1.0,
    'predicted_demand'     => $surgeDetails['predicted_demand'] ?? null,
    'available_drivers'    => $surgeDetails['available_drivers'] ?? null,
    'surge_details'        => [
        'multiplier'          => $surgeMultiplier,
        'reason'              => $surgeDetails['surge_reason'] ?? 'Normal demand conditions.',
        'demand_supply_ratio' => $surgeDetails['demand_supply_ratio'] ?? 1.0,
        'extra_amount'        => $defaultExtraSurge,
        'is_ai_driven'        => true,
        'cap_multiplier'      => 2.00
    ],
    'is_pooled'            => $isPooled,
    // Multi-type dictionary
    'types'                => $vehicleEstimates,
    // Top-level backwards compatibility
    'nearest_driver_eta'   => $defaultCab['nearest_driver_eta'] ?? 4,
    'nearest_driver_dist'  => $defaultCab['nearest_driver_dist'],
    'base_fare'            => $defaultCab['base_fare'],
    'distance_fare'        => $defaultCab['distance_fare'],
    'time_fare'            => $defaultCab['time_fare'],
    'subtotal'             => $defaultCab['subtotal'],
    'standard_fare'        => $defaultCab['standard_fare'],
    'pooled_fare'          => $defaultCab['pooled_fare'],
    'final_fare'           => $defaultCab['final_fare']
]);
