<?php
/**
 * RideMatch - Shared Ride State Transitions & Actions
 * Reused across:
 * - Real Driver Interface (POST /driver/api/respond, advance, cancel)
 * - Dev Simulator (/api/dev/simulate_driver_response.php)
 * - Auto-Driver Mode (DEMO_AUTO_DRIVER)
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/allocator.php';

/**
 * Accept a requested ride on behalf of a driver.
 *
 * @param PDO $pdo
 * @param int $rideId
 * @param int|null $driverId
 * @return array
 * @throws Exception
 */
function accept_ride(PDO $pdo, int $rideId, ?int $driverId = null): array {
    $stmt = $pdo->prepare("
        SELECT r.id, r.passenger_id, r.driver_id, r.status, r.drop_text, r.fare,
               u.name AS driver_name, d.vehicle_model, d.plate
        FROM rides r
        LEFT JOIN users u ON r.driver_id = u.id
        LEFT JOIN drivers d ON r.driver_id = d.user_id
        WHERE r.id = :id
    ");
    $stmt->execute([':id' => $rideId]);
    $ride = $stmt->fetch();

    if (!$ride) {
        throw new InvalidArgumentException("Ride #{$rideId} not found.");
    }

    if ($ride['status'] !== 'requested') {
        throw new RuntimeException("Cannot accept ride with status '{$ride['status']}'.");
    }

    $assignedDriverId = $driverId ?: (int) $ride['driver_id'];
    if ($driverId && (int) $ride['driver_id'] !== (int) $driverId) {
        throw new RuntimeException("Ride #{$rideId} is not assigned to driver #{$driverId}.");
    }

    $driverName = $ride['driver_name'] ?? 'Driver';
    $vModel     = $ride['vehicle_model'] ?? 'Vehicle';
    $vPlate     = $ride['plate'] ?? '';
    $passengerId = (int) $ride['passenger_id'];

    // 1. Update ride status
    $pdo->prepare("UPDATE rides SET status = 'accepted', updated_at = NOW() WHERE id = :id")
        ->execute([':id' => $rideId]);

    // 2. Set driver status to busy
    if ($assignedDriverId) {
        $pdo->prepare("UPDATE drivers SET status = 'busy', updated_at = NOW() WHERE user_id = :d_id")
            ->execute([':d_id' => $assignedDriverId]);
    }

    // 3. Log event
    $pdo->prepare("INSERT INTO ride_events (ride_id, event_type, message) VALUES (:id, 'accepted', :msg)")
        ->execute([
            ':id'  => $rideId,
            ':msg' => "Driver {$driverName} accepted the ride booking."
        ]);

    // 4. Send passenger notification
    $pdo->prepare("INSERT INTO notifications (user_id, ride_id, message) VALUES (:u_id, :r_id, :msg)")
        ->execute([
            ':u_id' => $passengerId,
            ':r_id' => $rideId,
            ':msg'  => "{$driverName} ({$vModel}, {$vPlate}) accepted your ride!"
        ]);

    return [
        'success'    => true,
        'message'    => "Ride #{$rideId} accepted by driver {$driverName}.",
        'new_status' => 'accepted'
    ];
}

/**
 * Driver declines a ride request. Drops acceptance rate and triggers reassignment.
 *
 * @param PDO $pdo
 * @param int $rideId
 * @param int $driverId
 * @param string $reason
 * @return array
 */
function reject_ride(PDO $pdo, int $rideId, int $driverId, string $reason = 'rejected'): array {
    $stmt = $pdo->prepare("
        SELECT r.id, r.passenger_id, u.name AS driver_name
        FROM rides r
        LEFT JOIN users u ON u.id = :d_id
        WHERE r.id = :id
    ");
    $stmt->execute([':id' => $rideId, ':d_id' => $driverId]);
    $ride = $stmt->fetch();

    $driverName = $ride['driver_name'] ?? 'Driver';

    // 1. Drop acceptance rate (e.g. -2.00%, clamped at 0)
    $pdo->prepare("
        UPDATE drivers 
        SET acceptance_rate = GREATEST(0.00, acceptance_rate - 2.00),
            updated_at = NOW() 
        WHERE user_id = :d_id
    ")->execute([':d_id' => $driverId]);

    // 2. Log event
    $pdo->prepare("INSERT INTO ride_events (ride_id, event_type, message) VALUES (:id, 'driver_rejected', :msg)")
        ->execute([
            ':id'  => $rideId,
            ':msg' => "Driver {$driverName} declined the ride request."
        ]);

    // 3. Reassign to next best candidate
    $newDriver = reassign($pdo, $rideId, 'rejected');

    return [
        'success'    => true,
        'message'    => "Driver {$driverName} rejected ride #{$rideId}. Reassigned to next candidate.",
        'new_status' => 'requested',
        'reassigned' => ($newDriver !== null),
        'new_driver' => $newDriver
    ];
}

/**
 * Driver request countdown expired without response. Drops acceptance rate and triggers reassignment.
 *
 * @param PDO $pdo
 * @param int $rideId
 * @param int $driverId
 * @return array
 */
function timeout_ride(PDO $pdo, int $rideId, int $driverId): array {
    $stmt = $pdo->prepare("
        SELECT r.id, r.passenger_id, u.name AS driver_name
        FROM rides r
        LEFT JOIN users u ON u.id = :d_id
        WHERE r.id = :id
    ");
    $stmt->execute([':id' => $rideId, ':d_id' => $driverId]);
    $ride = $stmt->fetch();

    $driverName = $ride['driver_name'] ?? 'Driver';

    // 1. Drop acceptance rate slightly (-1.00%, clamped at 0)
    $pdo->prepare("
        UPDATE drivers 
        SET acceptance_rate = GREATEST(0.00, acceptance_rate - 1.00),
            updated_at = NOW() 
        WHERE user_id = :d_id
    ")->execute([':d_id' => $driverId]);

    // 2. Log event
    $pdo->prepare("INSERT INTO ride_events (ride_id, event_type, message) VALUES (:id, 'driver_timeout', :msg)")
        ->execute([
            ':id'  => $rideId,
            ':msg' => "Driver {$driverName} response timed out after 20 seconds."
        ]);

    // 3. Reassign
    $newDriver = reassign($pdo, $rideId, 'timeout');

    return [
        'success'    => true,
        'message'    => "Driver {$driverName} timed out on ride #{$rideId}. Reassigned to next candidate.",
        'new_status' => 'requested',
        'reassigned' => ($newDriver !== null),
        'new_driver' => $newDriver
    ];
}

/**
 * Advance ride status: arriving -> ongoing -> completed.
 *
 * @param PDO $pdo
 * @param int $rideId
 * @param string $nextState ('arriving', 'ongoing', 'completed')
 * @param int|null $driverId
 * @return array
 */
function advance_ride(PDO $pdo, int $rideId, string $nextState, ?int $driverId = null, ?string $pin = null): array {
    $stmt = $pdo->prepare("
        SELECT r.id, r.passenger_id, r.driver_id, r.status, r.drop_text, r.fare,
               r.drop_lat, r.drop_lng,
               u.name AS driver_name, d.vehicle_model, d.plate
        FROM rides r
        LEFT JOIN users u ON r.driver_id = u.id
        LEFT JOIN drivers d ON r.driver_id = d.user_id
        WHERE r.id = :id
    ");
    $stmt->execute([':id' => $rideId]);
    $ride = $stmt->fetch();

    if (!$ride) {
        throw new InvalidArgumentException("Ride #{$rideId} not found.");
    }

    $assignedDriverId = $driverId ?: (int) $ride['driver_id'];
    $driverName       = $ride['driver_name'] ?? 'Driver';
    $passengerId      = (int) $ride['passenger_id'];
    $currentStatus    = $ride['status'];

    $nextState = strtolower(trim($nextState));
    if ($nextState === 'start')    $nextState = 'ongoing';
    if ($nextState === 'complete') $nextState = 'completed';

    switch ($nextState) {
        case 'arriving':
            if ($currentStatus !== 'accepted') {
                throw new RuntimeException("Cannot mark as 'arriving' from status '{$currentStatus}'.");
            }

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

            return [
                'success'    => true,
                'message'    => "Driver {$driverName} marked as arriving.",
                'new_status' => 'arriving'
            ];

        case 'ongoing':
            if ($currentStatus !== 'arriving' && $currentStatus !== 'accepted') {
                throw new RuntimeException("Cannot start trip from status '{$currentStatus}'.");
            }

            // Verify Start PIN if required by ride
            try {
                $chkPin = $pdo->query("SHOW COLUMNS FROM rides LIKE 'start_pin'");
                if ($chkPin && $chkPin->fetch()) {
                    $pinStmt = $pdo->prepare("SELECT start_pin FROM rides WHERE id = :id");
                    $pinStmt->execute([':id' => $rideId]);
                    $expectedPin = $pinStmt->fetchColumn();
                    if (!empty($expectedPin)) {
                        if (empty($pin) || trim($pin) !== trim($expectedPin)) {
                            throw new RuntimeException("Invalid PIN, ask passenger for the 4-digit code displayed on their screen");
                        }
                    }
                }
            } catch (RuntimeException $re) {
                throw $re;
            } catch (Exception $e) {}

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

            return [
                'success'    => true,
                'message'    => "Ride #{$rideId} started (ongoing).",
                'new_status' => 'ongoing'
            ];

        case 'completed':
            if ($currentStatus !== 'ongoing') {
                throw new RuntimeException("Cannot complete trip from status '{$currentStatus}'. Trip must be ongoing.");
            }

            // 1. Mark ride completed
            $pdo->prepare("UPDATE rides SET status = 'completed', updated_at = NOW() WHERE id = :id")
                ->execute([':id' => $rideId]);

            // 2. Update driver: status='available', rides_today+1, last_ride_end=NOW(), position=drop-off
            if ($assignedDriverId) {
                $pdo->prepare("
                    UPDATE drivers 
                    SET status = 'available',
                        rides_today = rides_today + 1,
                        last_ride_end = NOW(),
                        lat = :drop_lat,
                        lng = :drop_lng,
                        updated_at = NOW()
                    WHERE user_id = :d_id
                ")->execute([
                    ':drop_lat' => $ride['drop_lat'],
                    ':drop_lng' => $ride['drop_lng'],
                    ':d_id'     => $assignedDriverId
                ]);
            }

            // 3. Events & Notifications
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

            return [
                'success'    => true,
                'message'    => "Ride #{$rideId} marked as completed.",
                'new_status' => 'completed',
                'fare'       => (float) $ride['fare']
            ];

        default:
            throw new InvalidArgumentException("Unsupported state transition to '{$nextState}'.");
    }
}

/**
 * Driver cancels an accepted ride before trip starts.
 * Reassigns ride to next available driver.
 *
 * @param PDO $pdo
 * @param int $rideId
 * @param int $driverId
 * @param string $reason
 * @return array
 */
function cancel_ride_driver(PDO $pdo, int $rideId, int $driverId, string $reason): array {
    $stmt = $pdo->prepare("
        SELECT r.id, r.passenger_id, r.status, u.name AS driver_name
        FROM rides r
        LEFT JOIN users u ON u.id = :d_id
        WHERE r.id = :id
    ");
    $stmt->execute([':id' => $rideId, ':d_id' => $driverId]);
    $ride = $stmt->fetch();

    if (!$ride) {
        throw new InvalidArgumentException("Ride #{$rideId} not found.");
    }

    if (!in_array($ride['status'], ['accepted', 'arriving'])) {
        throw new RuntimeException("Cannot cancel ride in status '{$ride['status']}'. Free cancellation only before ride starts.");
    }

    $driverName = $ride['driver_name'] ?? 'Driver';
    $cleanReason = trim($reason) ?: 'Driver issue';

    // 1. Free driver back to available
    $pdo->prepare("UPDATE drivers SET status = 'available', updated_at = NOW() WHERE user_id = :d_id")
        ->execute([':d_id' => $driverId]);

    // 2. Log event
    $pdo->prepare("INSERT INTO ride_events (ride_id, event_type, message) VALUES (:id, 'driver_cancelled', :msg)")
        ->execute([
            ':id'  => $rideId,
            ':msg' => "Driver {$driverName} cancelled ride before trip start: {$cleanReason}. Reassigning..."
        ]);

    // 3. Trigger reassignment
    $newDriver = reassign($pdo, $rideId, 'driver_cancelled');

    return [
        'success'    => true,
        'message'    => "Ride cancelled by driver. Reassigned to another driver.",
        'new_status' => 'requested',
        'reassigned' => ($newDriver !== null),
        'new_driver' => $newDriver
    ];
}
