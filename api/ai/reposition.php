<?php
/**
 * RideMatch - API: Proactive Driver Repositioning
 * GET / POST /api/ai/reposition.php
 *
 * Driver consent-driven proactive repositioning:
 * - GET: Fetch pending/accepted recommendation for logged-in driver
 * - POST action=accept: Driver accepts proactive repositioning guidance
 * - POST action=dismiss: Driver dismisses recommendation
 * - POST action=complete: Driver confirms arrival in high-demand zone
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/fare.php';

$pdo = get_db_connection();

$driverId = null;
if (isset($_SESSION['driver_user_id'])) {
    $driverId = (int) $_SESSION['driver_user_id'];
} elseif (isset($_REQUEST['driver_id'])) {
    $driverId = (int) $_REQUEST['driver_id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!$driverId) {
        // Return latest active recommendations across fleet for admin/monitoring
        $stmt = $pdo->query("
            SELECT r.id, r.driver_id, u.name AS driver_name, d.plate, d.vehicle_type,
                   r.from_zone_id, z1.name AS from_zone_name,
                   r.to_zone_id, z2.name AS to_zone_name,
                   r.distance_km, r.expected_demand, r.surge_multiplier,
                   r.reason, r.status, r.created_at,
                   z1.center_lat AS from_lat, z1.center_lng AS from_lng,
                   z2.center_lat AS to_lat, z2.center_lng AS to_lng
            FROM repositioning_recommendations r
            JOIN users u ON r.driver_id = u.id
            JOIN drivers d ON r.driver_id = d.user_id
            JOIN zones z1 ON r.from_zone_id = z1.id
            JOIN zones z2 ON r.to_zone_id = z2.id
            WHERE r.status IN ('pending', 'accepted')
            ORDER BY r.created_at DESC
            LIMIT 30
        ");
        echo json_encode(['success' => true, 'recommendations' => $stmt->fetchAll()]);
        exit;
    }

    // Driver-specific recommendation
    $stmt = $pdo->prepare("
        SELECT r.id, r.driver_id, r.from_zone_id, z1.name AS from_zone_name,
               r.to_zone_id, z2.name AS to_zone_name,
               z2.center_lat AS to_lat, z2.center_lng AS to_lng,
               r.distance_km, r.expected_demand, r.surge_multiplier,
               r.reason, r.status, r.created_at
        FROM repositioning_recommendations r
        JOIN zones z1 ON r.from_zone_id = z1.id
        JOIN zones z2 ON r.to_zone_id = z2.id
        WHERE r.driver_id = :d_id AND r.status IN ('pending', 'accepted')
        ORDER BY r.id DESC
        LIMIT 1
    ");
    $stmt->execute([':d_id' => $driverId]);
    $rec = $stmt->fetch();

    echo json_encode([
        'success' => true,
        'has_recommendation' => !empty($rec),
        'recommendation' => $rec ?: null
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: $_POST;

    $action = $input['action'] ?? '';
    $recId  = isset($input['recommendation_id']) ? (int) $input['recommendation_id'] : null;

    if (!$recId && $driverId) {
        // Find most recent pending/accepted recommendation for this driver
        $findStmt = $pdo->prepare("SELECT id FROM repositioning_recommendations WHERE driver_id = :d_id AND status IN ('pending', 'accepted') ORDER BY id DESC LIMIT 1");
        $findStmt->execute([':d_id' => $driverId]);
        $recId = $findStmt->fetchColumn();
    }

    if (!$recId) {
        echo json_encode(['success' => false, 'error' => 'Recommendation ID is required.']);
        exit;
    }

    // Fetch recommendation details
    $stmt = $pdo->prepare("
        SELECT r.*, z2.name AS to_zone_name, z2.center_lat AS to_lat, z2.center_lng AS to_lng
        FROM repositioning_recommendations r
        JOIN zones z2 ON r.to_zone_id = z2.id
        WHERE r.id = :id
    ");
    $stmt->execute([':id' => $recId]);
    $rec = $stmt->fetch();

    if (!$rec) {
        echo json_encode(['success' => false, 'error' => 'Recommendation not found.']);
        exit;
    }

    if ($action === 'accept') {
        $update = $pdo->prepare("UPDATE repositioning_recommendations SET status = 'accepted', updated_at = NOW() WHERE id = :id");
        $update->execute([':id' => $recId]);

        echo json_encode([
            'success' => true,
            'message' => "Repositioning accepted! Navigating towards {$rec['to_zone_name']}.",
            'status' => 'accepted',
            'destination' => [
                'zone_id'   => (int) $rec['to_zone_id'],
                'zone_name' => $rec['to_zone_name'],
                'lat'       => (float) $rec['to_lat'],
                'lng'       => (float) $rec['to_lng']
            ]
        ]);
        exit;
    }

    if ($action === 'dismiss') {
        $update = $pdo->prepare("UPDATE repositioning_recommendations SET status = 'dismissed', updated_at = NOW() WHERE id = :id");
        $update->execute([':id' => $recId]);

        echo json_encode([
            'success' => true,
            'message' => 'Recommendation dismissed.',
            'status' => 'dismissed'
        ]);
        exit;
    }

    if ($action === 'complete') {
        // Update recommendation to completed
        $update = $pdo->prepare("UPDATE repositioning_recommendations SET status = 'completed', updated_at = NOW() WHERE id = :id");
        $update->execute([':id' => $recId]);

        // Move driver's telemetry coordinates to the destination zone center and ensure status = available
        $moveDriver = $pdo->prepare("
            UPDATE drivers 
            SET lat = :lat, lng = :lng, status = 'available', updated_at = NOW()
            WHERE user_id = :d_id
        ");
        $moveDriver->execute([
            ':lat'  => $rec['to_lat'],
            ':lng'  => $rec['to_lng'],
            ':d_id' => $rec['driver_id']
        ]);

        echo json_encode([
            'success' => true,
            'message' => "Arrived at {$rec['to_zone_name']}! You are now positioned for high-demand bookings.",
            'status' => 'completed',
            'new_location' => [
                'lat' => (float) $rec['to_lat'],
                'lng' => (float) $rec['to_lng']
            ]
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Invalid action. Supported: accept, dismiss, complete.']);
    exit;
}
