<?php
/**
 * RideMatch - Driver Allocation & Smart Matching Algorithm
 *
 * Implements Multi-Criteria Decision Analysis (MCDA) to rank and allocate
 * available drivers to ride requests with mathematical fairness:
 *
 * Weight Distribution:
 * - Distance to pickup:               35% (Shorter is preferred)
 * - Pickup ETA:                       25% (Faster arrival preferred)
 * - Daily Workload (rides_today):     15% (Fewer rides preferred for income balance)
 * - Driver Acceptance History:        15% (Higher acceptance rate preferred)
 * - Idle Waiting Time:                10% (Longer idle time preferred for fairness)
 *
 * All metrics are normalized to [0, 1] across candidate drivers.
 * Candidate breakdowns are logged to `allocation_log` for auditing.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/fare.php';

/**
 * Allocate the optimal available driver for a ride request.
 *
 * @param PDO $pdo Active database connection
 * @param int $ride_id The ride request ID
 * @param array $excluded_driver_ids Driver IDs to exclude (e.g. rejected/timed out)
 * @return array|null The selected driver details, or null if no driver is available
 */
function allocate_driver_for_ride(PDO $pdo, int $ride_id, array $excluded_driver_ids = []): ?array {
    // Check column existence for Phase 2, Phase 3, and Phase 5 migration resilience
    $hasRideVType = false;
    $hasDriverVType = false;
    $hasRidePriority = false;
    $hasRideWomenOnly = false;
    $hasRideSosType = false;
    $hasDriverWomenVerified = false;
    $hasDriverWomenOnlyMode = false;
    $hasDriverGender = false;
    try {
        $c1 = $pdo->query("SHOW COLUMNS FROM rides LIKE 'vehicle_type'");
        if ($c1 && $c1->fetch()) $hasRideVType = true;
        $c2 = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'vehicle_type'");
        if ($c2 && $c2->fetch()) $hasDriverVType = true;
        $c3 = $pdo->query("SHOW COLUMNS FROM rides LIKE 'priority'");
        if ($c3 && $c3->fetch()) $hasRidePriority = true;
        $c4 = $pdo->query("SHOW COLUMNS FROM rides LIKE 'women_only'");
        if ($c4 && $c4->fetch()) $hasRideWomenOnly = true;
        $c5 = $pdo->query("SHOW COLUMNS FROM rides LIKE 'sos_type'");
        if ($c5 && $c5->fetch()) $hasRideSosType = true;
        $c6 = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'women_verified'");
        if ($c6 && $c6->fetch()) $hasDriverWomenVerified = true;
        $c7 = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'women_only_mode'");
        if ($c7 && $c7->fetch()) $hasDriverWomenOnlyMode = true;
        $c8 = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'gender'");
        if ($c8 && $c8->fetch()) $hasDriverGender = true;
    } catch (Exception $e) {}

    $rideVTypeSelect      = $hasRideVType ? "COALESCE(vehicle_type, 'cab') AS vehicle_type" : "'cab' AS vehicle_type";
    $ridePrioritySelect   = $hasRidePriority ? "COALESCE(priority, 'normal') AS priority" : "'normal' AS priority";
    $rideWomenOnlySelect  = $hasRideWomenOnly ? "COALESCE(women_only, 0) AS women_only" : "0 AS women_only";
    $rideSosTypeSelect    = $hasRideSosType ? "COALESCE(sos_type, 'medical') AS sos_type" : "'medical' AS sos_type";
    $driverVTypeSelect    = $hasDriverVType ? "COALESCE(d.vehicle_type, 'cab') AS vehicle_type" : "'cab' AS vehicle_type";
    $driverWomenVerSelect = $hasDriverWomenVerified ? "COALESCE(d.women_verified, 0) AS women_verified" : "0 AS women_verified";
    $driverGenderSelect   = $hasDriverGender ? "COALESCE(d.gender, 'undisclosed') AS gender" : "'undisclosed' AS gender";

    // 1. Fetch Ride details (including vehicle_type, priority, women_only, sos_type)
    $rideStmt = $pdo->prepare("
        SELECT id, passenger_id, pickup_lat, pickup_lng, pickup_text, status,
               $rideVTypeSelect, $ridePrioritySelect, $rideWomenOnlySelect, $rideSosTypeSelect
        FROM rides
        WHERE id = :ride_id
    ");
    $rideStmt->execute([':ride_id' => $ride_id]);
    $ride = $rideStmt->fetch();

    if (!$ride) {
        throw new InvalidArgumentException("Ride #{$ride_id} does not exist.");
    }

    $pickupLat   = (float) $ride['pickup_lat'];
    $pickupLng   = (float) $ride['pickup_lng'];
    $vehicleType = strtolower($ride['vehicle_type'] ?? 'cab');
    $isEmergency = (($ride['priority'] ?? 'normal') === 'emergency');
    $isWomenOnly = ((int) ($ride['women_only'] ?? 0) === 1);
    $sosType     = strtolower($ride['sos_type'] ?? 'medical');

    // 2. Fetch candidates with status 'available'
    $excludeClause = '';
    if (!empty($excluded_driver_ids)) {
        $cleanIds = array_map('intval', $excluded_driver_ids);
        $placeholders = implode(',', $cleanIds);
        $excludeClause = "AND d.user_id NOT IN ($placeholders)";
    }

    $drivers = [];
    $params = [];

    if ($isEmergency) {
        // Emergency matching:
        // Medical / Accident: try ambulance first, fallback to cab / suv
        // Unsafe: try cab
        if (in_array($sosType, ['medical', 'accident'])) {
            if ($hasDriverVType) {
                // Try ambulance first
                $ambStmt = $pdo->prepare("
                    SELECT d.user_id, d.vehicle_model, d.plate, $driverVTypeSelect, $driverWomenVerSelect, $driverGenderSelect,
                           d.status, d.lat, d.lng, d.rating, d.acceptance_rate, d.rides_today, d.last_ride_end, u.name, u.phone
                    FROM drivers d JOIN users u ON d.user_id = u.id
                    WHERE d.status = 'available' AND d.vehicle_type = 'ambulance' $excludeClause
                ");
                $ambStmt->execute();
                $drivers = $ambStmt->fetchAll();
            }
            if (empty($drivers)) {
                // Fallback to Cab or SUV
                $cabSuvFilter = $hasDriverVType ? "AND COALESCE(d.vehicle_type, 'cab') IN ('cab', 'suv')" : "";
                $emStmt = $pdo->prepare("
                    SELECT d.user_id, d.vehicle_model, d.plate, $driverVTypeSelect, $driverWomenVerSelect, $driverGenderSelect,
                           d.status, d.lat, d.lng, d.rating, d.acceptance_rate, d.rides_today, d.last_ride_end, u.name, u.phone
                    FROM drivers d JOIN users u ON d.user_id = u.id
                    WHERE d.status = 'available' $cabSuvFilter $excludeClause
                ");
                $emStmt->execute();
                $drivers = $emStmt->fetchAll();
            }
        } else {
            // Unsafe: nearest cab (or suv)
            $unsafeFilter = $hasDriverVType ? "AND COALESCE(d.vehicle_type, 'cab') IN ('cab', 'suv')" : "";
            $emStmt = $pdo->prepare("
                SELECT d.user_id, d.vehicle_model, d.plate, $driverVTypeSelect, $driverWomenVerSelect, $driverGenderSelect,
                       d.status, d.lat, d.lng, d.rating, d.acceptance_rate, d.rides_today, d.last_ride_end, u.name, u.phone
                FROM drivers d JOIN users u ON d.user_id = u.id
                WHERE d.status = 'available' $unsafeFilter $excludeClause
            ");
            $emStmt->execute();
            $drivers = $emStmt->fetchAll();
        }
    } elseif ($isWomenOnly) {
        // Women-only ride: only drivers with gender='female' AND women_verified=1 AND available AND matching vehicle_type
        $womenFilter = "";
        if ($hasDriverVType) {
            $womenFilter .= " AND COALESCE(d.vehicle_type, 'cab') = :vtype";
            $params[':vtype'] = $vehicleType;
        }
        if ($hasDriverWomenVerified) {
            $womenFilter .= " AND d.women_verified = 1";
        }
        if ($hasDriverGender) {
            $womenFilter .= " AND d.gender = 'female'";
        }

        $stmt = $pdo->prepare("
            SELECT d.user_id, d.vehicle_model, d.plate, $driverVTypeSelect, $driverWomenVerSelect, $driverGenderSelect,
                   d.status, d.lat, d.lng, d.rating, d.acceptance_rate, d.rides_today, d.last_ride_end, u.name, u.phone
            FROM drivers d JOIN users u ON d.user_id = u.id
            WHERE d.status = 'available' $womenFilter $excludeClause
        ");
        $stmt->execute($params);
        $drivers = $stmt->fetchAll();
    } else {
        // Standard ride: match by vehicle_type, and exclude drivers who only accept women-only rides
        $vFilter = $hasDriverVType ? "AND COALESCE(d.vehicle_type, 'cab') = :vtype" : "";
        if ($hasDriverVType) {
            $params[':vtype'] = $vehicleType;
        }
        $modeFilter = $hasDriverWomenOnlyMode ? "AND COALESCE(d.women_only_mode, 0) = 0" : "";

        $stmt = $pdo->prepare("
            SELECT d.user_id, d.vehicle_model, d.plate, $driverVTypeSelect, $driverWomenVerSelect, $driverGenderSelect,
                   d.status, d.lat, d.lng, d.rating, d.acceptance_rate, d.rides_today, d.last_ride_end, u.name, u.phone
            FROM drivers d JOIN users u ON d.user_id = u.id
            WHERE d.status = 'available' $vFilter $modeFilter $excludeClause
        ");
        $stmt->execute($params);
        $drivers = $stmt->fetchAll();
    }

    if (empty($drivers)) {
        if ($isWomenOnly) {
            $failMessage = "No women drivers nearby for this vehicle type. Try another type or a standard ride.";
        } elseif ($isEmergency) {
            $failMessage = "No emergency responders nearby. Please call 108 or 112 immediately.";
        } else {
            // Find alternative vehicle types with available drivers nearby
            $altSelect = $hasDriverVType ? "COALESCE(vehicle_type, 'cab')" : "'cab'";
            $altStmt = $pdo->prepare("
                SELECT $altSelect AS vtype, COUNT(*) as cnt
                FROM drivers
                WHERE status = 'available'
                GROUP BY vtype
                ORDER BY cnt DESC
            ");
            $altStmt->execute();
            $altRows = $altStmt->fetchAll();

            $suggestedType = null;
            if (!empty($altRows)) {
                $suggestedType = $altRows[0]['vtype'];
            }

            $typeLabels = ['bike' => 'Bike', 'auto' => 'Auto', 'cab' => 'Cab', 'suv' => 'Prime SUV', 'ambulance' => 'Ambulance'];
            $typeName = $typeLabels[$vehicleType] ?? ucfirst($vehicleType);
            $sugName  = $suggestedType ? ($typeLabels[$suggestedType] ?? ucfirst($suggestedType)) : null;

            $failMessage = "No {$typeName} available nearby.";
            if ($sugName) {
                $failMessage .= " Suggested alternative: {$sugName} is available.";
            }
        }

        // Log failure event
        $eventStmt = $pdo->prepare("
            INSERT INTO ride_events (ride_id, event_type, message)
            VALUES (:ride_id, 'allocation_failed', :msg)
        ");
        $eventStmt->execute([
            ':ride_id' => $ride_id,
            ':msg'     => $failMessage
        ]);

        // Notify passenger
        $notifStmt = $pdo->prepare("
            INSERT INTO notifications (user_id, ride_id, message)
            VALUES (:user_id, :ride_id, :msg)
        ");
        $notifStmt->execute([
            ':user_id' => $ride['passenger_id'],
            ':ride_id' => $ride_id,
            ':msg'     => $failMessage
        ]);

        return null;
    }

    // 3. Compute raw metrics for each candidate
    $candidates = [];
    $now = time();

    foreach ($drivers as $d) {
        $distKm = haversine_distance($pickupLat, $pickupLng, (float) $d['lat'], (float) $d['lng']);
        
        // Urban ETA: ~25 km/h -> 2.4 min/km + 1.5 min reaction/buffer
        $etaMin = max(1.0, round(($distKm / 25.0) * 60.0 + 1.5, 1));

        $workload = (int) $d['rides_today'];
        $acceptance = (float) $d['acceptance_rate']; // e.g. 95.5

        // Idle time in minutes since last ride ended
        if (!empty($d['last_ride_end'])) {
            $lastEndTs = strtotime($d['last_ride_end']);
            $idleMin = max(0, round(($now - $lastEndTs) / 60));
        } else {
            // If never completed a ride today, give max default idle credit (120 mins)
            $idleMin = 120.0;
        }

        $candidates[] = [
            'driver_id'       => (int) $d['user_id'],
            'name'            => $d['name'],
            'phone'           => $d['phone'],
            'vehicle_model'   => $d['vehicle_model'],
            'vehicle_type'    => $d['vehicle_type'],
            'plate'           => $d['plate'],
            'rating'          => (float) $d['rating'],
            'raw_dist'        => $distKm,
            'raw_eta'         => $etaMin,
            'raw_workload'    => $workload,
            'raw_acceptance'  => $acceptance,
            'raw_idle'        => $idleMin
        ];
    }

    // 4. Determine Min & Max for Min-Max Normalization across the candidate pool
    $dists     = array_column($candidates, 'raw_dist');
    $etas      = array_column($candidates, 'raw_eta');
    $workloads = array_column($candidates, 'raw_workload');
    $idles     = array_column($candidates, 'raw_idle');

    $minDist = min($dists);
    $maxDist = max($dists);

    $minEta = min($etas);
    $maxEta = max($etas);

    $minWork = min($workloads);
    $maxWork = max($workloads);

    $minIdle = min($idles);
    $maxIdle = max($idles);

    if ($isEmergency) {
        // Pure distance-based allocation for Medical Emergency Rides (Requirement 3)
        foreach ($candidates as &$c) {
            $c['dist_score']       = ($maxDist > $minDist) ? round(1.0 - (($c['raw_dist'] - $minDist) / ($maxDist - $minDist)), 4) : 1.0000;
            $c['eta_score']        = ($maxEta > $minEta) ? round(1.0 - (($c['raw_eta'] - $minEta) / ($maxEta - $minEta)), 4) : 1.0000;
            $c['workload_score']   = 0.0000;
            $c['acceptance_score'] = 1.0000;
            $c['idle_score']       = 0.0000;
            $c['total_score']      = $c['dist_score'];
        }
        unset($c);

        usort($candidates, function($a, $b) {
            return ($a['raw_dist'] <=> $b['raw_dist']);
        });
    } else {
        // 5. Calculate Normalized Sub-Scores (0 to 1) and Total Composite Weighted Score
        // Weights: Distance (35%), ETA (25%), Workload (15%), Acceptance (15%), Idle (10%)
        $W_DIST = 0.35;
        $W_ETA  = 0.25;
        $W_WORK = 0.15;
        $W_ACC  = 0.15;
        $W_IDLE = 0.10;

        foreach ($candidates as &$c) {
            // Distance Score: Shorter distance is better (Inverse Linear)
            if ($maxDist > $minDist) {
                $c['dist_score'] = round(1.0 - (($c['raw_dist'] - $minDist) / ($maxDist - $minDist)), 4);
            } else {
                $c['dist_score'] = 1.0000;
            }

            // ETA Score: Lower arrival time is better (Inverse Linear)
            if ($maxEta > $minEta) {
                $c['eta_score'] = round(1.0 - (($c['raw_eta'] - $minEta) / ($maxEta - $minEta)), 4);
            } else {
                $c['eta_score'] = 1.0000;
            }

            // Workload Score: Fewer rides completed today is better (Workload leveling)
            if ($maxWork > $minWork) {
                $c['workload_score'] = round(1.0 - (($c['raw_workload'] - $minWork) / ($maxWork - $minWork)), 4);
            } else {
                $c['workload_score'] = 1.0000;
            }

            // Acceptance Score: Higher acceptance rate is better (Direct Percentage [0, 1])
            $c['acceptance_score'] = round(min(1.0, max(0.0, $c['raw_acceptance'] / 100.0)), 4);

            // Idle Score: Longer idle time waiting for ride is prioritized (Direct Linear)
            if ($maxIdle > $minIdle) {
                $c['idle_score'] = round(($c['raw_idle'] - $minIdle) / ($maxIdle - $minIdle), 4);
            } else {
                $c['idle_score'] = 1.0000;
            }

            // Composite Weighted Total
            $c['total_score'] = round(
                ($W_DIST * $c['dist_score']) +
                ($W_ETA  * $c['eta_score']) +
                ($W_WORK * $c['workload_score']) +
                ($W_ACC  * $c['acceptance_score']) +
                ($W_IDLE * $c['idle_score']),
                4
            );
        }
        unset($c);

        // 6. Sort Candidates descending by total_score
        usort($candidates, function($a, $b) {
            if ($b['total_score'] == $a['total_score']) {
                // Secondary tie-breaker: closest distance
                return ($a['raw_dist'] <=> $b['raw_dist']);
            }
            return ($b['total_score'] <=> $a['total_score']);
        });
    }

    $selectedDriver = $candidates[0];

    // 7. Insert Every Candidate Breakdown into allocation_log
    $allocStmt = $pdo->prepare("
        INSERT INTO allocation_log 
            (ride_id, driver_id, distance_km, eta_min, workload_score, acceptance_score, idle_score, total_score, selected)
        VALUES 
            (:ride_id, :driver_id, :distance_km, :eta_min, :workload_score, :acceptance_score, :idle_score, :total_score, :selected)
    ");

    foreach ($candidates as $cand) {
        $isSelected = ($cand['driver_id'] === $selectedDriver['driver_id']) ? 1 : 0;
        $allocStmt->execute([
            ':ride_id'          => $ride_id,
            ':driver_id'        => $cand['driver_id'],
            ':distance_km'      => $cand['raw_dist'],
            ':eta_min'          => $cand['raw_eta'],
            ':workload_score'   => $cand['workload_score'],
            ':acceptance_score' => $cand['acceptance_score'],
            ':idle_score'       => $cand['idle_score'],
            ':total_score'      => $cand['total_score'],
            ':selected'         => $isSelected
        ]);
    }

    // 8. Assign Top Driver to the Ride (Status remains 'requested' until driver accepts)
    $updateRide = $pdo->prepare("
        UPDATE rides
        SET driver_id = :driver_id,
            pickup_eta_min = :pickup_eta,
            status = 'requested'
        WHERE id = :ride_id
    ");
    $updateRide->execute([
        ':driver_id'   => $selectedDriver['driver_id'],
        ':pickup_eta'  => (int) round($selectedDriver['raw_eta']),
        ':ride_id'     => $ride_id
    ]);

    // 9. Record Audit Event in ride_events
    if ($isEmergency) {
        $msg = sprintf(
            "EMERGENCY DISPATCH: Responder %s (%s, %s) dispatched immediately. Distance: %s km, Pickup ETA: ~%s min.",
            $selectedDriver['name'],
            $selectedDriver['vehicle_model'],
            $selectedDriver['plate'],
            $selectedDriver['raw_dist'],
            $selectedDriver['raw_eta']
        );
        $notifMsg = "EMERGENCY: Closest responder {$selectedDriver['name']} ({$selectedDriver['plate']}) dispatched.";
    } elseif ($isWomenOnly) {
        $scorePercent = round($selectedDriver['total_score'] * 100, 1);
        $msg = sprintf(
            "Women-only ride: matched from verified women drivers only. Driver %s (%s, %s, rating ★%s). Score: %s%%.",
            $selectedDriver['name'],
            $selectedDriver['vehicle_model'],
            $selectedDriver['plate'],
            $selectedDriver['rating'],
            $scorePercent
        );
        $notifMsg = "Matched with verified woman driver {$selectedDriver['name']} ({$selectedDriver['vehicle_model']}).";
    } else {
        $scorePercent = round($selectedDriver['total_score'] * 100, 1);
        $msg = sprintf(
            "Driver %s (%s, %s) matched with score %s%% (Distance: %s km, Pickup ETA: %s min). Waiting for driver confirmation.",
            $selectedDriver['name'],
            $selectedDriver['vehicle_model'],
            $selectedDriver['plate'],
            $scorePercent,
            $selectedDriver['raw_dist'],
            $selectedDriver['raw_eta']
        );
        $notifMsg = "Matched with {$selectedDriver['name']} ({$selectedDriver['vehicle_model']}). Waiting for driver acceptance...";
    }

    $eventStmt = $pdo->prepare("
        INSERT INTO ride_events (ride_id, event_type, message)
        VALUES (:ride_id, 'driver_assigned', :msg)
    ");
    $eventStmt->execute([
        ':ride_id' => $ride_id,
        ':msg'     => $msg
    ]);

    // 10. Send Notification to Passenger
    $notifStmt = $pdo->prepare("
        INSERT INTO notifications (user_id, ride_id, message)
        VALUES (:user_id, :ride_id, :message)
    ");
    $notifStmt->execute([
        ':user_id' => $ride['passenger_id'],
        ':ride_id' => $ride_id,
        ':message' => $notifMsg
    ]);

    return $selectedDriver;
}

/**
 * Reassign the ride to the next-best available driver.
 * Excludes drivers who have already rejected or timed out for this ride.
 *
 * @param PDO $pdo
 * @param int $ride_id
 * @param string $reason Reason for reassignment ('rejected' or 'timeout')
 * @return array|null The newly assigned driver or null
 */
function reassign(PDO $pdo, int $ride_id, string $reason = 'rejected'): ?array {
    // 1. Fetch current ride status and passenger
    $stmt = $pdo->prepare("SELECT id, passenger_id, driver_id, status FROM rides WHERE id = :id");
    $stmt->execute([':id' => $ride_id]);
    $ride = $stmt->fetch();

    if (!$ride) {
        return null;
    }

    $passengerId = (int) $ride['passenger_id'];

    // 2. Collect all drivers previously assigned to or evaluated for this ride
    // Find all driver_ids in allocation_log that were previously selected
    $prevStmt = $pdo->prepare("
        SELECT DISTINCT driver_id 
        FROM allocation_log 
        WHERE ride_id = :ride_id AND selected = 1
    ");
    $prevStmt->execute([':ride_id' => $ride_id]);
    $excluded = $prevStmt->fetchAll(PDO::FETCH_COLUMN);

    if ($ride['driver_id'] && !in_array($ride['driver_id'], $excluded)) {
        $excluded[] = (int) $ride['driver_id'];
    }

    // 3. Write passenger notification: "Your driver was unavailable, finding another driver..."
    $notifMsg = "Your driver was unavailable, finding another driver...";
    $notifStmt = $pdo->prepare("
        INSERT INTO notifications (user_id, ride_id, message)
        VALUES (:user_id, :ride_id, :message)
    ");
    $notifStmt->execute([
        ':user_id' => $passengerId,
        ':ride_id' => $ride_id,
        ':message' => $notifMsg
    ]);

    // 4. Write ride_events row
    $reasonText = ($reason === 'timeout') ? 'Driver response timed out' : 'Driver declined the request';
    $eventMsg = "{$reasonText}. Finding the next optimal driver...";
    $eventStmt = $pdo->prepare("
        INSERT INTO ride_events (ride_id, event_type, message)
        VALUES (:ride_id, 'driver_reassigned', :message)
    ");
    $eventStmt->execute([
        ':ride_id' => $ride_id,
        ':message' => $eventMsg
    ]);

    // 5. Attempt allocation excluding previously attempted drivers
    $newDriver = allocate_driver_for_ride($pdo, $ride_id, $excluded);

    if ($newDriver) {
        // Notification for successful match
        $matchedMsg = sprintf(
            "New driver matched! %s (%s, %s) is arriving in ~%s min.",
            $newDriver['name'],
            $newDriver['vehicle_model'],
            $newDriver['plate'],
            (int) round($newDriver['raw_eta'])
        );
        $notifStmt->execute([
            ':user_id' => $passengerId,
            ':ride_id' => $ride_id,
            ':message' => $matchedMsg
        ]);
        return $newDriver;
    } else {
        // No remaining drivers available
        $failMsg = "All nearby drivers are currently busy. Please try booking again in a few moments.";
        $notifStmt->execute([
            ':user_id' => $passengerId,
            ':ride_id' => $ride_id,
            ':message' => $failMsg
        ]);

        $failEvent = $pdo->prepare("
            INSERT INTO ride_events (ride_id, event_type, message)
            VALUES (:ride_id, 'allocation_failed', 'Reassignment failed: No more available drivers.')
        ");
        $failEvent->execute([':ride_id' => $ride_id]);

        return null;
    }
}
