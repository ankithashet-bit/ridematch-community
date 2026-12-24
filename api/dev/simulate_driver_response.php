<?php
/**
 * RideMatch - Dev Simulation API: Driver Response Simulator
 * /api/dev/simulate_driver_response.php?ride_id=&action=accept|arriving|start|complete|reject|ignore
 *
 * Enables complete end-to-end testing of the passenger experience without
 * needing the separate driver interface.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/allocator.php';

$rideId = isset($_REQUEST['ride_id']) ? (int) $_REQUEST['ride_id'] : 0;
$action = strtolower(trim($_REQUEST['action'] ?? ''));

if ($rideId <= 0) {
    json_error('Invalid or missing ride_id.');
}

if (!in_array($action, ['accept', 'arriving', 'start', 'ongoing', 'complete', 'completed', 'reject', 'ignore', 'timeout'])) {
    json_error("Invalid action '{$action}'. Supported: accept, arriving, start, complete, reject, ignore.");
}

$pdo = get_db_connection();

// Check optional columns in rides
$hasStartPinCol = false;
try {
    $c = $pdo->query("SHOW COLUMNS FROM rides LIKE 'start_pin'");
    if ($c && $c->fetch()) $hasStartPinCol = true;
} catch (Exception $e) {}

$pinSql = $hasStartPinCol ? ", r.start_pin" : ", NULL AS start_pin";

// Fetch Ride & Driver Details
$stmt = $pdo->prepare("
    SELECT 
        r.id, r.passenger_id, r.driver_id, r.status, r.fare, r.drop_text{$pinSql},
        u.name AS driver_name, d.vehicle_model, d.plate
    FROM rides r
    LEFT JOIN users u ON r.driver_id = u.id
    LEFT JOIN drivers d ON r.driver_id = d.user_id
    WHERE r.id = :id
");
$stmt->execute([':id' => $rideId]);
$ride = $stmt->fetch();

if (!$ride) {
    json_error("Ride #{$rideId} not found.", 404);
}

$driverName = $ride['driver_name'] ?? 'Driver';
$driverId = $ride['driver_id'];
$passengerId = (int) $ride['passenger_id'];

try {
    switch ($action) {
        case 'accept':
            if ($ride['status'] !== 'requested') {
                json_error("Cannot accept a ride with status '{$ride['status']}'.");
            }

            // Update ride status to 'accepted'
            $pdo->prepare("UPDATE rides SET status = 'accepted', updated_at = NOW() WHERE id = :id")
                ->execute([':id' => $rideId]);

            // Set driver to busy
            if ($driverId) {
                $pdo->prepare("UPDATE drivers SET status = 'busy', updated_at = NOW() WHERE user_id = :d_id")
                    ->execute([':d_id' => $driverId]);
            }

            // Write event
            $pdo->prepare("INSERT INTO ride_events (ride_id, event_type, message) VALUES (:id, 'accepted', :msg)")
                ->execute([
                    ':id'  => $rideId,
                    ':msg' => "Driver {$driverName} accepted the ride booking."
                ]);

            // Write passenger notification
            $pdo->prepare("INSERT INTO notifications (user_id, ride_id, message) VALUES (:u_id, :r_id, :msg)")
                ->execute([
                    ':u_id' => $passengerId,
                    ':r_id' => $rideId,
                    ':msg'  => "{$driverName} ({$ride['vehicle_model']}, {$ride['plate']}) accepted your ride!"
                ]);

            json_response([
                'message'    => "Ride #{$rideId} accepted by driver {$driverName}.",
                'new_status' => 'accepted'
            ]);
            break;

        case 'arriving':
            $pdo->prepare("UPDATE rides SET status = 'arriving', updated_at = NOW() WHERE id = :id")
                ->execute([':id' => $rideId]);

            $pdo->prepare("INSERT INTO ride_events (ride_id, event_type, message) VALUES (:id, 'arriving', :msg)")
                ->execute([
                    ':id'  => $rideId,
                    ':msg' => "Driver {$driverName} has arrived at the pickup location."
                ]);

            $pdo->prepare("INSERT INTO notifications (user_id, ride_id, message) VALUES (:u_id, :r_id, :msg)")
                ->execute([
                    ':u_id' => $passengerId,
                    ':r_id' => $rideId,
                    ':msg'  => "Your driver {$driverName} has arrived at the pickup point!"
                ]);

            json_response([
                'message'    => "Driver {$driverName} marked as arriving.",
                'new_status' => 'arriving'
            ]);
            break;

        case 'start':
        case 'ongoing':
            // If ride has a start_pin required, verify it
            if (!empty($ride['start_pin'])) {
                $providedPin = trim($_REQUEST['pin'] ?? '');
                if (empty($providedPin) || $providedPin !== $ride['start_pin']) {
                    json_error("Start ride failed: Invalid Ride PIN '{$providedPin}'. Driver must enter the passenger's 4-digit start PIN (Correct PIN: {$ride['start_pin']}).", 400);
                }
            }

            $pdo->prepare("UPDATE rides SET status = 'ongoing', updated_at = NOW() WHERE id = :id")
                ->execute([':id' => $rideId]);

            $pdo->prepare("INSERT INTO ride_events (ride_id, event_type, message) VALUES (:id, 'ongoing', :msg)")
                ->execute([
                    ':id'  => $rideId,
                    ':msg' => "Trip started. Driver {$driverName} is navigating to {$ride['drop_text']}."
                ]);

            $pdo->prepare("INSERT INTO notifications (user_id, ride_id, message) VALUES (:u_id, :r_id, :msg)")
                ->execute([
                    ':u_id' => $passengerId,
                    ':r_id' => $rideId,
                    ':msg'  => "Your ride to {$ride['drop_text']} is underway."
                ]);

            json_response([
                'message'    => "Ride #{$rideId} started (ongoing).",
                'new_status' => 'ongoing'
            ]);
            break;

        case 'complete':
        case 'completed':
            $pdo->prepare("UPDATE rides SET status = 'completed', updated_at = NOW() WHERE id = :id")
                ->execute([':id' => $rideId]);

            if ($driverId) {
                // Free up driver, increment rides_today, update last_ride_end
                $pdo->prepare("
                    UPDATE drivers 
                    SET status = 'available',
                        rides_today = rides_today + 1,
                        last_ride_end = NOW(),
                        updated_at = NOW()
                    WHERE user_id = :d_id
                ")->execute([':d_id' => $driverId]);
            }

            $pdo->prepare("INSERT INTO ride_events (ride_id, event_type, message) VALUES (:id, 'completed', :msg)")
                ->execute([
                    ':id'  => $rideId,
                    ':msg' => "Trip completed safely. Fare charged: ₹{$ride['fare']}."
                ]);

            $pdo->prepare("INSERT INTO notifications (user_id, ride_id, message) VALUES (:u_id, :r_id, :msg)")
                ->execute([
                    ':u_id' => $passengerId,
                    ':r_id' => $rideId,
                    ':msg'  => "Trip completed! Total fare ₹{$ride['fare']}. Thank you for choosing RideMatch."
                ]);

            json_response([
                'message'    => "Ride #{$rideId} marked as completed.",
                'new_status' => 'completed',
                'fare'       => $ride['fare']
            ]);
            break;

        case 'reject':
            // Driver declined -> invoke reassignment
            $newDriver = reassign($pdo, $rideId, 'rejected');

            json_response([
                'message'          => "Driver {$driverName} rejected the ride. Reassignment triggered.",
                'new_status'       => 'requested',
                'reassigned'       => ($newDriver !== null),
                'new_driver'       => $newDriver
            ]);
            break;

        case 'ignore':
        case 'timeout':
            // Driver response timed out -> invoke reassignment
            $newDriver = reassign($pdo, $rideId, 'timeout');

            json_response([
                'message'          => "Driver {$driverName} timed out. Reassignment triggered.",
                'new_status'       => 'requested',
                'reassigned'       => ($newDriver !== null),
                'new_driver'       => $newDriver
            ]);
            break;
    }
} catch (Exception $e) {
    json_error('Simulation failed: ' . $e->getMessage(), 500);
}
