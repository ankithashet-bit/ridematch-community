<?php
/**
 * RideMatch - API: Request New Ride
 * POST /api/rides/request
 *
 * Flow:
 * 1. Authenticate passenger
 * 2. Validate pickup, dropoff locations
 * 3. Compute distance, ETA, pickup zone, surge, and final fare
 * 4. Insert ride record with status 'requested'
 * 5. Log 'requested' event in ride_events
 * 6. Invoke matching algorithm (allocate_driver_for_ride)
 * 7. Return ride ID and summary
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

$pickupLat  = isset($input['pickup_lat']) ? (float) $input['pickup_lat'] : null;
$pickupLng  = isset($input['pickup_lng']) ? (float) $input['pickup_lng'] : null;
$pickupText = trim($input['pickup_text'] ?? '');

$dropLat    = isset($input['drop_lat']) ? (float) $input['drop_lat'] : null;
$dropLng    = isset($input['drop_lng']) ? (float) $input['drop_lng'] : null;
$dropText   = trim($input['drop_text'] ?? '');

$isPooled    = !empty($input['is_pooled']) ? 1 : 0;
$isWomenOnly = !empty($input['women_only']) ? 1 : 0;
$safetyMode  = !empty($input['safety_mode']) ? 1 : 0;

$vehicleType = strtolower(trim($input['vehicle_type'] ?? 'cab'));
if (!in_array($vehicleType, ['bike', 'auto', 'cab', 'suv'])) {
    $vehicleType = 'cab';
}

$rawPaymentMethod = strtolower(trim($input['payment_method'] ?? 'cash'));
$paymentMethod    = ($rawPaymentMethod === 'upi') ? 'UPI' : 'Cash';
$paymentStatus    = ($paymentMethod === 'UPI' && (isset($input['payment_status']) && strtolower($input['payment_status']) === 'paid')) ? 'paid' : 'pending';
$paymentRef       = trim($input['payment_ref'] ?? '');
if ($paymentMethod === 'UPI' && empty($paymentRef)) {
    $paymentRef = 'UPI-MYSR-' . strtoupper(bin2hex(random_bytes(4)));
}

if ($isWomenOnly) {
    $passengerGender = $passenger['gender'] ?? 'undisclosed';
    if ($passengerGender !== 'female') {
        json_error('Women-only rides are available exclusively for female passengers.', 400);
    }
}

if ($pickupLat === null || $pickupLng === null || empty($pickupText)) {
    json_error('Pickup location is required.');
}
if ($dropLat === null || $dropLng === null || empty($dropText)) {
    json_error('Destination location is required.');
}

$pdo = get_db_connection();

try {
    // 3. Compute trip metrics & fare (prefer road routing distance/ETA if provided)
    $clientDist = isset($input['distance_km']) ? (float) $input['distance_km'] : null;
    $clientEta  = isset($input['trip_eta_min']) ? (int) $input['trip_eta_min'] : null;

    if ($clientDist !== null && $clientDist > 0) {
        $distanceKm = round($clientDist, 2);
        $tripEtaMin = ($clientEta !== null && $clientEta > 0) ? $clientEta : estimate_trip_eta_minutes($distanceKm);
    } else {
        $distanceKm = haversine_distance($pickupLat, $pickupLng, $dropLat, $dropLng);
        $tripEtaMin = estimate_trip_eta_minutes($distanceKm);
    }

    if ($distanceKm < 0.05) {
        json_error('Pickup and destination are too close. Minimum trip distance is 50 meters.');
    }

    // Identify Zone & Surge
    $zone = find_zone_by_coordinates($pdo, $pickupLat, $pickupLng);
    $zoneId = $zone ? (int) $zone['id'] : null;
    $surgeMultiplier = $zoneId ? calculate_zone_surge($pdo, $zoneId) : 1.00;

    // Fetch fare rates and calculate final fare for requested vehicle_type
    $rates = get_fare_rates($pdo);
    $fareData = calculate_fare_breakdown($distanceKm, $tripEtaMin, $surgeMultiplier, (bool) $isPooled, $vehicleType, $rates);
    $finalFare = $fareData['final_fare'];

    // Check available columns defensively
    $hasRideVType     = false;
    $hasWomenOnlyCol  = false;
    $hasShareTokenCol = false;
    $hasStartPinCol   = false;

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM rides")->fetchAll(PDO::FETCH_COLUMN);
        $hasRideVType     = in_array('vehicle_type', $cols);
        $hasWomenOnlyCol  = in_array('women_only', $cols);
        $hasShareTokenCol = in_array('share_token', $cols);
        $hasStartPinCol   = in_array('start_pin', $cols);
    } catch (Exception $e) {}

    // If pooled, handle pool ID (women-only pools only match women-only rides)
    $poolId = null;
    if ($isPooled) {
        if ($isWomenOnly && $hasWomenOnlyCol) {
            $poolStmt = $pdo->prepare("
                SELECT pool_id FROM rides 
                WHERE is_pooled = 1 AND COALESCE(women_only, 0) = 1 AND status IN ('requested','accepted','ongoing') 
                  AND pool_id IS NOT NULL 
                ORDER BY id DESC LIMIT 1
            ");
            $poolStmt->execute();
            $existingPool = $poolStmt->fetchColumn();
            $poolId = $existingPool ? (int) $existingPool : (int) (time() % 100000 + rand(100, 999));
        } else {
            $poolId = (int) (time() % 100000 + rand(100, 999));
        }
    }

    // Security & Safety Credentials
    $shareToken = bin2hex(random_bytes(16));
    $startPin   = str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);

    // 4. Insert into `rides` table
    $extraCols = "";
    $extraVals = "";
    $executeParams = [
        ':passenger_id'     => $passengerId,
        ':pickup_lat'       => $pickupLat,
        ':pickup_lng'       => $pickupLng,
        ':pickup_text'      => $pickupText,
        ':drop_lat'         => $dropLat,
        ':drop_lng'         => $dropLng,
        ':drop_text'        => $dropText,
        ':distance_km'      => $distanceKm,
        ':fare'             => $finalFare,
        ':surge_multiplier' => $surgeMultiplier,
        ':trip_eta_min'     => $tripEtaMin,
        ':is_pooled'        => $isPooled,
        ':pool_id'          => $poolId,
        ':pickup_zone_id'   => $zoneId
    ];

    if ($hasRideVType) {
        $extraCols .= ", vehicle_type";
        $extraVals .= ", :vehicle_type";
        $executeParams[':vehicle_type'] = $vehicleType;
    }
    if ($hasWomenOnlyCol) {
        $extraCols .= ", women_only";
        $extraVals .= ", :women_only";
        $executeParams[':women_only'] = $isWomenOnly;
    }
    if ($hasShareTokenCol) {
        $extraCols .= ", share_token";
        $extraVals .= ", :share_token";
        $executeParams[':share_token'] = $shareToken;
    }
    if ($hasStartPinCol) {
        $extraCols .= ", start_pin";
        $extraVals .= ", :start_pin";
        $executeParams[':start_pin'] = $startPin;
    }

    // Payment attributes
    $extraCols .= ", payment_method, payment_status, payment_ref";
    $extraVals .= ", :payment_method, :payment_status, :payment_ref";
    $executeParams[':payment_method'] = $paymentMethod;
    $executeParams[':payment_status'] = $paymentStatus;
    $executeParams[':payment_ref']    = $paymentRef;

    $insertRide = $pdo->prepare("
        INSERT INTO rides (
            passenger_id, driver_id,
            pickup_lat, pickup_lng, pickup_text,
            drop_lat, drop_lng, drop_text,
            distance_km, fare, surge_multiplier,
            pickup_eta_min, trip_eta_min,
            status, is_pooled, pool_id, pickup_zone_id{$extraCols}
        ) VALUES (
            :passenger_id, NULL,
            :pickup_lat, :pickup_lng, :pickup_text,
            :drop_lat, :drop_lng, :drop_text,
            :distance_km, :fare, :surge_multiplier,
            5, :trip_eta_min,
            'requested', :is_pooled, :pool_id, :pickup_zone_id{$extraVals}
        )
    ");
    $insertRide->execute($executeParams);

    $rideId = (int) $pdo->lastInsertId();

    // 5. Insert initial ride event
    $womenMsg = $isWomenOnly ? " (Women-only ride: verified women drivers only)" : "";
    $poolMsg  = $isPooled ? " (Shared Pool Ride)" : "";

    $eventStmt = $pdo->prepare("
        INSERT INTO ride_events (ride_id, event_type, message)
        VALUES (:ride_id, 'requested', :msg)
    ");
    $eventStmt->execute([
        ':ride_id' => $rideId,
        ':msg'     => "Ride requested for {$vehicleType} from {$pickupText} to {$dropText}.{$womenMsg}{$poolMsg}"
    ]);

    // 6. Invoke Allocator to match best driver
    $assignedDriver = allocate_driver_for_ride($pdo, $rideId);

    if (!$assignedDriver) {
        // Clean up the unfulfillable requested ride
        $pdo->prepare("UPDATE rides SET status = 'cancelled' WHERE id = :id")->execute([':id' => $rideId]);

        if ($isWomenOnly) {
            json_error("No women drivers nearby for this vehicle type. Try another type or a standard ride.", 400);
        }

        // Find alternative vehicle types with available drivers
        $altStmt = $pdo->prepare("
            SELECT COALESCE(vehicle_type, 'cab') AS vtype, COUNT(*) as cnt
            FROM drivers
            WHERE status = 'available'
            GROUP BY vtype
            ORDER BY cnt DESC
        ");
        $altStmt->execute();
        $altRows = $altStmt->fetchAll();
        $suggestedType = !empty($altRows) ? $altRows[0]['vtype'] : null;

        $typeLabels = ['bike' => 'Bike', 'auto' => 'Auto', 'cab' => 'Cab', 'suv' => 'Prime SUV'];
        $typeName = $typeLabels[$vehicleType] ?? ucfirst($vehicleType);
        $sugName  = $suggestedType ? ($typeLabels[$suggestedType] ?? ucfirst($suggestedType)) : null;

        $msg = "No {$typeName} available nearby.";
        if ($sugName) {
            $msg .= " Suggested alternative: {$sugName} has drivers ready.";
        }

        json_error($msg, 400, [
            'suggested_type' => $suggestedType,
            'suggested_name' => $sugName
        ]);
    }

    json_response([
        'message'         => 'Ride requested successfully.',
        'ride_id'         => $rideId,
        'status'          => 'requested',
        'fare'            => $finalFare,
        'assigned_driver' => $assignedDriver,
        'redirect'        => get_base_url() . '/passenger/ride.php?id=' . $rideId
    ], 201);

} catch (Exception $e) {
    json_error('Failed to create ride request: ' . $e->getMessage(), 500);
}
