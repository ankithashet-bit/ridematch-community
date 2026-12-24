<?php
/**
 * RideMatch - API: Request SOS Emergency Ride
 * POST /api/rides/emergency.php
 *
 * Dispatches emergency responder (ambulance or cab/SUV) strictly by distance
 * to the nearest hospital (medical/accident) or police station (unsafe).
 * Sets priority='emergency', fare=0, generates share_token and start_pin.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/fare.php';
require_once __DIR__ . '/../../config/allocator.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method Not Allowed', 405);
}

// 1. Authenticate Passenger
$passenger = require_passenger_api();
$passengerId = (int) $passenger['id'];

// 2. Parse Input
$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_POST;

$sosType = strtolower(trim($input['sos_type'] ?? 'medical'));
if (!in_array($sosType, ['medical', 'unsafe', 'accident'])) {
    $sosType = 'medical';
}

$pickupLat  = isset($input['pickup_lat']) ? (float) $input['pickup_lat'] : null;
$pickupLng  = isset($input['pickup_lng']) ? (float) $input['pickup_lng'] : null;
$pickupText = trim($input['pickup_text'] ?? 'Emergency Current Location');
$targetId   = isset($input['target_id']) ? (int) $input['target_id'] : 0;

if ($pickupLat === null || $pickupLng === null || abs($pickupLat) < 0.1) {
    // Default to Mysuru center if not set
    $pickupLat = 12.3051;
    $pickupLng = 76.6551;
    $pickupText = 'Mysore Palace (Emergency Location)';
}

$pdo = get_db_connection();

// 3. Resolve Destination Safe Place
// If 'unsafe' -> Nearest Police Station
// If 'medical' or 'accident' -> Nearest Hospital
$targetPlaceType = ($sosType === 'unsafe') ? 'police' : 'hospital';

$defaultPlaces = [
    // Hospitals
    1 => ['id' => 1, 'name' => 'Apollo BGS Hospital', 'type' => 'hospital', 'lat' => 12.2858, 'lng' => 76.6278, 'phone' => '+91 821 2568888', 'address' => 'Adhichunchanagiri Road, Kuvempunagar'],
    2 => ['id' => 2, 'name' => 'Columbia Asia (Manipal) Hospital', 'type' => 'hospital', 'lat' => 12.3385, 'lng' => 76.6534, 'phone' => '+91 821 3989896', 'address' => 'Ring Road Junction, Bannimantap'],
    3 => ['id' => 3, 'name' => 'K.R. Hospital (Govt)', 'type' => 'hospital', 'lat' => 12.3138, 'lng' => 76.6499, 'phone' => '+91 821 2520102', 'address' => 'Sayyaji Rao Road, Medar Block'],
    4 => ['id' => 4, 'name' => 'JSS Hospital', 'type' => 'hospital', 'lat' => 12.2982, 'lng' => 76.6575, 'phone' => '+91 821 2335555', 'address' => 'MG Road, Agrahara'],
    5 => ['id' => 5, 'name' => 'Narayana Multispeciality Hospital', 'type' => 'hospital', 'lat' => 12.3312, 'lng' => 76.6853, 'phone' => '+91 821 7122222', 'address' => 'Devanur 2nd Stage'],
    6 => ['id' => 6, 'name' => 'Cauvery Heart & Multi-Speciality Hospital', 'type' => 'hospital', 'lat' => 12.3021, 'lng' => 76.6811, 'phone' => '+91 821 2477777', 'address' => 'Alanahalli Ring Road'],
    // Police Stations
    7 => ['id' => 7, 'name' => 'Devaraja Police Station', 'type' => 'police', 'lat' => 12.3105, 'lng' => 76.6515, 'phone' => '+91 821 2418306', 'address' => 'Sayyaji Rao Rd, Devaraja Mohalla'],
    8 => ['id' => 8, 'name' => 'Lakshmipuram Police Station', 'type' => 'police', 'lat' => 12.2960, 'lng' => 76.6450, 'phone' => '+91 821 2418310', 'address' => 'JLB Road, Lakshmipuram'],
    9 => ['id' => 9, 'name' => 'Kuvempunagar Police Station', 'type' => 'police', 'lat' => 12.2880, 'lng' => 76.6310, 'phone' => '+91 821 2418324', 'address' => 'Double Road, Kuvempunagar']
];

$candidatePlaces = [];
try {
    $stmt = $pdo->prepare("SELECT id, name, type, lat, lng, phone, address FROM safe_places WHERE type = :t");
    $stmt->execute([':t' => $targetPlaceType]);
    $dbRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($dbRows)) {
        foreach ($dbRows as $row) {
            $candidatePlaces[(int) $row['id']] = $row;
        }
    }
} catch (Exception $e) {}

if (empty($candidatePlaces)) {
    foreach ($defaultPlaces as $dp) {
        if ($dp['type'] === $targetPlaceType) {
            $candidatePlaces[(int) $dp['id']] = $dp;
        }
    }
}

$selectedPlace = null;
if ($targetId > 0 && isset($candidatePlaces[$targetId])) {
    $selectedPlace = $candidatePlaces[$targetId];
} else {
    // Find closest to pickup coordinates
    $minDist = PHP_FLOAT_MAX;
    foreach ($candidatePlaces as $cp) {
        $dist = haversine_distance($pickupLat, $pickupLng, (float) $cp['lat'], (float) $cp['lng']);
        if ($dist < $minDist) {
            $minDist = $dist;
            $selectedPlace = $cp;
        }
    }
}

if (!$selectedPlace) {
    $selectedPlace = reset($candidatePlaces);
}

$dropLat  = (float) $selectedPlace['lat'];
$dropLng  = (float) $selectedPlace['lng'];
$dropText = $selectedPlace['name'] . ', ' . $selectedPlace['address'];

// 4. Calculate Distance (Fare is ALWAYS 0 for SOS Emergency)
$distanceKm = haversine_distance($pickupLat, $pickupLng, $dropLat, $dropLng);
$tripEtaMin = (int) max(1, round(($distanceKm / 35.0) * 60.0 + 1.0));
$finalFare  = 0.00;

// Zone lookup
$zone = find_zone_by_coordinates($pdo, $pickupLat, $pickupLng);
$zoneId = $zone ? (int) $zone['id'] : null;

// Generate security token and start PIN
$shareToken = bin2hex(random_bytes(16));
$startPin   = str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);

// 5. Check optional columns in `rides`
$hasPriorityCol   = false;
$hasSosTypeCol    = false;
$hasHospitalIdCol = false;
$hasShareTokenCol = false;
$hasStartPinCol   = false;
$hasVTypeCol      = false;

try {
    $cols = $pdo->query("SHOW COLUMNS FROM rides")->fetchAll(PDO::FETCH_COLUMN);
    $hasPriorityCol   = in_array('priority', $cols);
    $hasSosTypeCol    = in_array('sos_type', $cols);
    $hasHospitalIdCol = in_array('hospital_id', $cols);
    $hasShareTokenCol = in_array('share_token', $cols);
    $hasStartPinCol   = in_array('start_pin', $cols);
    $hasVTypeCol      = in_array('vehicle_type', $cols);
} catch (Exception $e) {}

$colsSql = "";
$valsSql = "";
$params = [
    ':passenger_id'   => $passengerId,
    ':pickup_lat'     => $pickupLat,
    ':pickup_lng'     => $pickupLng,
    ':pickup_text'    => $pickupText,
    ':drop_lat'       => $dropLat,
    ':drop_lng'       => $dropLng,
    ':drop_text'      => $dropText,
    ':distance_km'    => $distanceKm,
    ':fare'           => $finalFare,
    ':trip_eta_min'   => $tripEtaMin,
    ':pickup_zone_id' => $zoneId
];

if ($hasPriorityCol) {
    $colsSql .= ", priority";
    $valsSql .= ", 'emergency'";
}
if ($hasSosTypeCol) {
    $colsSql .= ", sos_type";
    $valsSql .= ", :sos_type";
    $params[':sos_type'] = $sosType;
}
if ($hasHospitalIdCol) {
    $colsSql .= ", hospital_id";
    $valsSql .= ", :hospital_id";
    $params[':hospital_id'] = (int) $selectedPlace['id'];
}
if ($hasShareTokenCol) {
    $colsSql .= ", share_token";
    $valsSql .= ", :share_token";
    $params[':share_token'] = $shareToken;
}
if ($hasStartPinCol) {
    $colsSql .= ", start_pin";
    $valsSql .= ", :start_pin";
    $params[':start_pin'] = $startPin;
}
if ($hasVTypeCol) {
    $colsSql .= ", vehicle_type";
    // For medical / accident: try ambulance first, else cab
    $vTypeVal = ($sosType === 'unsafe') ? 'cab' : 'ambulance';
    $valsSql .= ", '{$vTypeVal}'";
}

$insertRide = $pdo->prepare("
    INSERT INTO rides (
        passenger_id, driver_id,
        pickup_lat, pickup_lng, pickup_text,
        drop_lat, drop_lng, drop_text,
        distance_km, fare, surge_multiplier,
        pickup_eta_min, trip_eta_min,
        status, is_pooled, pool_id, pickup_zone_id{$colsSql}
    ) VALUES (
        :passenger_id, NULL,
        :pickup_lat, :pickup_lng, :pickup_text,
        :drop_lat, :drop_lng, :drop_text,
        :distance_km, :fare, 1.00,
        2, :trip_eta_min,
        'requested', 0, NULL, :pickup_zone_id{$valsSql}
    )
");
$insertRide->execute($params);
$rideId = (int) $pdo->lastInsertId();

// 6. Log Initial Emergency Events
$sosLabels = [
    'medical'  => 'Medical Emergency',
    'unsafe'   => 'Safety Alert (Felt Unsafe)',
    'accident' => 'Accident & Trauma'
];
$sosLabel = $sosLabels[$sosType] ?? 'Emergency';

$pdo->prepare("
    INSERT INTO ride_events (ride_id, event_type, message)
    VALUES (:ride_id, 'sos_triggered', :msg)
")->execute([
    ':ride_id' => $rideId,
    ':msg'     => "SOS Emergency activated! Type: {$sosLabel}. Target Destination: {$selectedPlace['name']} ({$selectedPlace['phone']}). Dispatching nearest emergency responder."
]);

$pdo->prepare("
    INSERT INTO ride_events (ride_id, event_type, message)
    VALUES (:ride_id, 'responder_alerted', :msg)
")->execute([
    ':ride_id' => $rideId,
    ':msg'     => "Emergency responder alert broadcast to all available units in Mysuru Central Grid."
]);

// 7. Allocate Nearest Driver (Pure Distance Priority)
$assignedDriver = allocate_driver_for_ride($pdo, $rideId);

// 8. Auto-accept simulation for emergency: responder accepts within 2 seconds
if ($assignedDriver) {
    // In prototype simulation, mark status as accepted so live tracking works immediately
    $pdo->prepare("UPDATE rides SET status = 'accepted', updated_at = NOW() WHERE id = :id")->execute([':id' => $rideId]);
    $pdo->prepare("UPDATE drivers SET status = 'busy', updated_at = NOW() WHERE user_id = :did")->execute([':did' => $assignedDriver['driver_id']]);
    $pdo->prepare("INSERT INTO ride_events (ride_id, event_type, message) VALUES (:id, 'accepted', :msg)")
        ->execute([
            ':id'  => $rideId,
            ':msg' => "Responder {$assignedDriver['name']} ({$assignedDriver['plate']}) confirmed emergency dispatch. En route with high priority."
        ]);
}

$baseUrl = get_base_url();

json_response([
    'ride_id'     => $rideId,
    'priority'    => 'emergency',
    'sos_type'    => $sosType,
    'safe_place'  => [
        'id'      => $selectedPlace['id'],
        'name'    => $selectedPlace['name'],
        'type'    => $selectedPlace['type'],
        'phone'   => $selectedPlace['phone'],
        'address' => $selectedPlace['address']
    ],
    'driver'      => $assignedDriver,
    'share_token' => $shareToken,
    'start_pin'   => $startPin,
    'track_url'   => "{$baseUrl}/track.php?token={$shareToken}",
    'redirect'    => "{$baseUrl}/passenger/sos.php?id={$rideId}"
]);
