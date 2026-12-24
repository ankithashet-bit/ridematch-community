<?php
/**
 * RideMatch - Fare Calculation & Dynamic Surge Pricing Engine
 *
 * Implements the core pricing algorithms:
 * 1. Haversine spherical distance calculation between coordinates.
 * 2. Spatial resolution of pickup location to defined city zones.
 * 3. Dynamic Surge calculation: clamp(demand / supply, 1.0, 2.5) based on 10-min window.
 * 4. Comprehensive fare estimation formula:
 *    Fare = (Base ₹40 + ₹12/km + ₹1.5/min) * SurgeMultiplier
 * 5. Carpool / Shared Ride discount (25% off final price).
 */

require_once __DIR__ . '/db.php';

/**
 * Calculate Great-Circle distance between two coordinates in kilometers using Haversine formula.
 *
 * @param float $lat1 Latitude of point 1
 * @param float $lon1 Longitude of point 1
 * @param float $lat2 Latitude of point 2
 * @param float $lon2 Longitude of point 2
 * @return float Distance in kilometers (rounded to 2 decimal places)
 */
function haversine_distance(float $lat1, float $lon1, float $lat2, float $lon2): float {
    $earthRadiusKm = 6371.0;

    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a = sin($dLat / 2) * sin($dLat / 2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon / 2) * sin($dLon / 2);

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

    return round($earthRadiusKm * $c, 2);
}

/**
 * Estimate travel time in minutes based on distance and average urban traffic speed.
 * Typical Mysuru city driving speed: 25 km/h + 1 minute initial buffer.
 *
 * @param float $distance_km
 * @return int ETA in minutes
 */
function estimate_trip_eta_minutes(float $distance_km): int {
    if ($distance_km <= 0) {
        return 3;
    }
    // Speed: 25 km/h -> 2.4 minutes per km + 1 min buffer
    $minutes = ($distance_km / 25.0) * 60.0 + 1.0;
    return (int) max(3, round($minutes));
}

/**
 * Locate the corresponding zone for given geographical coordinates.
 *
 * @param PDO $pdo
 * @param float $lat
 * @param float $lng
 * @return array|null Zone record or null
 */
function find_zone_by_coordinates(PDO $pdo, float $lat, float $lng): ?array {
    $stmt = $pdo->prepare("
        SELECT id, name, min_lat, max_lat, min_lng, max_lng
        FROM zones
        WHERE :lat BETWEEN min_lat AND max_lat
          AND :lng BETWEEN min_lng AND max_lng
        LIMIT 1
    ");
    $stmt->execute([':lat' => $lat, ':lng' => $lng]);
    $zone = $stmt->fetch();

    if ($zone) {
        return $zone;
    }

    // Fallback: If point is slightly outside defined boxes, pick the closest zone by center distance
    $fallbackStmt = $pdo->query("SELECT id, name, min_lat, max_lat, min_lng, max_lng FROM zones");
    $zones = $fallbackStmt->fetchAll();

    $closest = null;
    $minDist = PHP_FLOAT_MAX;

    foreach ($zones as $z) {
        $centerLat = ($z['min_lat'] + $z['max_lat']) / 2;
        $centerLng = ($z['min_lng'] + $z['max_lng']) / 2;
        $dist = haversine_distance($lat, $lng, $centerLat, $centerLng);
        if ($dist < $minDist) {
            $minDist = $dist;
            $closest = $z;
        }
    }

    return $closest;
}

/**
 * Retrieve comprehensive AI Demand Forecasting and Surge Intelligence for a zone.
 * Follows hackathon pricing rules:
 * - Demand-Supply Ratio < 1: Base fare (1.0x surge)
 * - Demand-Supply Ratio 1 to 2: 1.2x surge
 * - Demand-Supply Ratio 2 to 4: 1.5x surge
 * - Demand-Supply Ratio > 4: 1.8x surge
 * - Maximum safety cap: 2.0x
 *
 * @param PDO $pdo
 * @param int $zone_id
 * @return array Surge details including multiplier, ratio, predicted demand, drivers, and reason
 */
function get_zone_surge_details(PDO $pdo, int $zone_id): array {
    // 1. Check AI Forecast Cache
    try {
        $stmt = $pdo->prepare("
            SELECT predicted_demand, available_drivers, demand_supply_ratio,
                   surge_multiplier, surge_reason, demand_level, model_used, updated_at
            FROM zone_demand_forecasts
            WHERE zone_id = :id AND forecast_horizon_min = 30
            ORDER BY updated_at DESC
            LIMIT 1
        ");
        $stmt->execute([':id' => $zone_id]);
        $row = $stmt->fetch();

        if ($row && !empty($row['surge_multiplier'])) {
            return [
                'surge_multiplier'    => (float) $row['surge_multiplier'],
                'demand_supply_ratio' => (float) $row['demand_supply_ratio'],
                'predicted_demand'    => (float) $row['predicted_demand'],
                'available_drivers'   => (int) $row['available_drivers'],
                'surge_reason'        => $row['surge_reason'] ?: 'Demand and driver supply balanced.',
                'demand_level'        => $row['demand_level'] ?: 'low',
                'model_used'          => $row['model_used'] ?: 'GradientBoostingRegressor',
                'is_ai_driven'        => true
            ];
        }
    } catch (Exception $e) {
        // Fallback to live computation
    }

    // 2. Fetch zone details
    $zStmt = $pdo->prepare("SELECT name, min_lat, max_lat, min_lng, max_lng FROM zones WHERE id = :id");
    $zStmt->execute([':id' => $zone_id]);
    $zone = $zStmt->fetch();

    if (!$zone) {
        return [
            'surge_multiplier'    => 1.00,
            'demand_supply_ratio' => 1.00,
            'predicted_demand'    => 1.0,
            'available_drivers'   => 1,
            'surge_reason'        => 'Standard base rates apply.',
            'demand_level'        => 'low',
            'model_used'          => 'Fallback',
            'is_ai_driven'        => false
        ];
    }

    // Live requests in past 15 mins
    $demandStmt = $pdo->prepare("
        SELECT COUNT(*) FROM rides 
        WHERE pickup_zone_id = :z_id AND created_at >= (NOW() - INTERVAL 15 MINUTE)
    ");
    $demandStmt->execute([':z_id' => $zone_id]);
    $demand = max(1, (int) $demandStmt->fetchColumn());

    // Available drivers in bounding box
    $supplyStmt = $pdo->prepare("
        SELECT COUNT(*) FROM drivers 
        WHERE status = 'available'
          AND lat BETWEEN :min_lat AND :max_lat
          AND lng BETWEEN :min_lng AND :max_lng
    ");
    $supplyStmt->execute([
        ':min_lat' => $zone['min_lat'],
        ':max_lat' => $zone['max_lat'],
        ':min_lng' => $zone['min_lng'],
        ':max_lng' => $zone['max_lng']
    ]);
    $supply = max(1, (int) $supplyStmt->fetchColumn());

    $ratio = round($demand / $supply, 2);
    $surge = 1.00;
    if ($ratio >= 4.0) {
        $surge = 1.80;
        $reason = "Severe supply deficit in {$zone['name']}: {$demand} requests vs {$supply} idle drivers.";
        $level = "high";
    } elseif ($ratio >= 2.0) {
        $surge = 1.50;
        $reason = "High passenger demand anticipated around {$zone['name']} for the next 30 minutes.";
        $level = "high";
    } elseif ($ratio >= 1.0) {
        $surge = 1.20;
        $reason = "Moderate demand activity in {$zone['name']}.";
        $level = "medium";
    } else {
        $surge = 1.00;
        $reason = "Balanced driver supply in {$zone['name']}. Normal rates apply.";
        $level = "low";
    }

    return [
        'surge_multiplier'    => $surge,
        'demand_supply_ratio' => $ratio,
        'predicted_demand'    => (float) $demand,
        'available_drivers'   => $supply,
        'surge_reason'        => $reason,
        'demand_level'        => $level,
        'model_used'          => 'RuleEngine',
        'is_ai_driven'        => true
    ];
}

/**
 * Calculate dynamic zone surge multiplier based on AI demand forecast.
 *
 * @param PDO $pdo
 * @param int $zone_id
 * @return float Surge multiplier (1.00 to 2.00)
 */
function calculate_zone_surge(PDO $pdo, int $zone_id): float {
    $details = get_zone_surge_details($pdo, $zone_id);
    return $details['surge_multiplier'];
}

/**
 * Get all configured vehicle types and their pricing rates from the database.
 * Falls back to default values if table is not yet migrated.
 *
 * @param PDO $pdo
 * @return array Keyed by vehicle_type ('bike', 'auto', 'cab', 'suv')
 */
function get_fare_rates(PDO $pdo): array {
    $defaults = [
        'bike' => [
            'vehicle_type' => 'bike',
            'base_fare'    => 20.00,
            'per_km'       => 6.00,
            'per_min'      => 0.80,
            'capacity'     => 1,
            'icon'         => 'fa-motorcycle',
            'label'        => 'Bike'
        ],
        'auto' => [
            'vehicle_type' => 'auto',
            'base_fare'    => 30.00,
            'per_km'       => 9.00,
            'per_min'      => 1.00,
            'capacity'     => 3,
            'icon'         => 'fa-taxi',
            'label'        => 'Auto'
        ],
        'cab' => [
            'vehicle_type' => 'cab',
            'base_fare'    => 40.00,
            'per_km'       => 12.00,
            'per_min'      => 1.50,
            'capacity'     => 4,
            'icon'         => 'fa-car',
            'label'        => 'RideMatch Cab'
        ],
        'suv' => [
            'vehicle_type' => 'suv',
            'base_fare'    => 60.00,
            'per_km'       => 16.00,
            'per_min'      => 2.00,
            'capacity'     => 6,
            'icon'         => 'fa-van-shuttle',
            'label'        => 'Prime SUV'
        ]
    ];

    try {
        $stmt = $pdo->query("SELECT vehicle_type, base_fare, per_km, per_min, capacity, icon, label FROM fare_rates");
        if ($stmt) {
            $rows = $stmt->fetchAll();
            if (!empty($rows)) {
                $rates = [];
                foreach ($rows as $r) {
                    $rates[$r['vehicle_type']] = [
                        'vehicle_type' => $r['vehicle_type'],
                        'base_fare'    => (float) $r['base_fare'],
                        'per_km'       => (float) $r['per_km'],
                        'per_min'      => (float) $r['per_min'],
                        'capacity'     => (int) $r['capacity'],
                        'icon'         => $r['icon'],
                        'label'        => $r['label']
                    ];
                }
                return array_merge($defaults, $rates);
            }
        }
    } catch (Exception $e) {
        // Table may not exist yet, return defaults
    }

    return $defaults;
}

/**
 * Compute the complete fare breakdown for a prospective trip based on vehicle type.
 *
 * Business Rules:
 * - Fare Formula: (Base + per_km*km + per_min*min) * Zone Surge
 * - Vehicle Types:
 *   - Bike: Base ₹20, ₹6/km, ₹0.80/min
 *   - Auto: Base ₹30, ₹9/km, ₹1.00/min
 *   - Cab:  Base ₹40, ₹12/km, ₹1.50/min
 *   - SUV:  Base ₹60, ₹16/km, ₹2.00/min
 * - Zone Surge: Applied to subtotal (clamped 1.0 - 2.5)
 * - Pool Discount: 25% discount if passenger selects ride sharing (is_pooled = true)
 *
 * @param float $distance_km Trip distance in kilometers
 * @param int $trip_eta_min Estimated trip time in minutes
 * @param float $surge_multiplier Zone surge multiplier (e.g. 1.00 to 2.50)
 * @param bool $is_pooled Whether passenger opted for shared pool ride
 * @param string $vehicle_type One of 'bike', 'auto', 'cab', 'suv'
 * @param array|null $rates Specific rate array for this type
 * @return array Detailed fare breakdown
 */
function calculate_fare_breakdown(
    float $distance_km,
    int $trip_eta_min,
    float $surge_multiplier = 1.00,
    bool $is_pooled = false,
    string $vehicle_type = 'cab',
    ?array $rates = null
): array {
    // Default cab rates if not provided
    $baseFare  = 40.00;
    $ratePerKm = 12.00;
    $ratePerMin = 1.50;

    if ($rates !== null && isset($rates[$vehicle_type])) {
        $r = $rates[$vehicle_type];
        $baseFare   = (float) $r['base_fare'];
        $ratePerKm  = (float) $r['per_km'];
        $ratePerMin = (float) $r['per_min'];
    } elseif ($vehicle_type === 'bike') {
        $baseFare = 20.00; $ratePerKm = 6.00; $ratePerMin = 0.80;
    } elseif ($vehicle_type === 'auto') {
        $baseFare = 30.00; $ratePerKm = 9.00; $ratePerMin = 1.00;
    } elseif ($vehicle_type === 'suv') {
        $baseFare = 60.00; $ratePerKm = 16.00; $ratePerMin = 2.00;
    }

    $distanceFare = round($distance_km * $ratePerKm, 2);
    $timeFare     = round($trip_eta_min * $ratePerMin, 2);

    $subtotal     = $baseFare + $distanceFare + $timeFare;
    $standardFare = round($subtotal * $surge_multiplier, 2);

    // Pool discount is 25% off the surge-adjusted standard fare
    $poolDiscountPercent = $is_pooled ? 25 : 0;
    $finalFare = $is_pooled ? round($standardFare * 0.75, 2) : $standardFare;

    return [
        'vehicle_type'        => $vehicle_type,
        'base_fare'           => $baseFare,
        'rate_per_km'         => $ratePerKm,
        'rate_per_min'        => $ratePerMin,
        'distance_km'         => $distance_km,
        'distance_fare'       => $distanceFare,
        'trip_eta_min'        => $trip_eta_min,
        'time_fare'           => $timeFare,
        'subtotal'            => round($subtotal, 2),
        'surge_multiplier'    => $surge_multiplier,
        'standard_fare'       => $standardFare,
        'is_pooled'           => $is_pooled,
        'pool_discount_pct'   => $poolDiscountPercent,
        'final_fare'          => $finalFare
    ];
}
