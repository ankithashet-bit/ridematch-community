<?php
/**
 * RideMatch - Emergency Contacts API
 * GET /api/emergency_contacts/index.php -> list user's emergency contacts (max 3)
 * POST /api/emergency_contacts/index.php -> add or edit contact (action=save | action=delete)
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/csrf.php';

$passenger = require_passenger_api();
$userId = (int) $passenger['id'];
$pdo = get_db_connection();

// Ensure emergency_contacts table exists
try {
    $pdo->query("SELECT 1 FROM emergency_contacts LIMIT 1");
} catch (Exception $e) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS emergency_contacts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            name VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            relation VARCHAR(50) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ec_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->prepare("SELECT id, name, phone, relation, created_at FROM emergency_contacts WHERE user_id = :uid ORDER BY id ASC LIMIT 3");
    $stmt->execute([':uid' => $userId]);
    $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    json_response([
        'contacts' => $contacts,
        'count'    => count($contacts),
        'max'      => 3
    ]);
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true) ?: $_POST;

    $action = strtolower(trim($input['action'] ?? 'save'));

    if ($action === 'delete') {
        $contactId = (int) ($input['id'] ?? 0);
        if ($contactId <= 0) {
            json_error('Invalid contact ID.', 400);
        }
        $delStmt = $pdo->prepare("DELETE FROM emergency_contacts WHERE id = :id AND user_id = :uid");
        $delStmt->execute([':id' => $contactId, ':uid' => $userId]);

        json_response(['message' => 'Emergency contact deleted successfully.']);
    }

    // Save action (Add or Update)
    $contactId = (int) ($input['id'] ?? 0);
    $name = trim($input['name'] ?? '');
    $phone = trim($input['phone'] ?? '');
    $relation = trim($input['relation'] ?? 'Family');

    if (empty($name) || strlen($name) > 100) {
        json_error('Please enter a valid contact name (1-100 characters).', 400);
    }
    if (empty($phone) || strlen($phone) < 8 || strlen($phone) > 20) {
        json_error('Please enter a valid phone number (8-20 characters).', 400);
    }

    if ($contactId > 0) {
        // Update existing contact
        $upd = $pdo->prepare("UPDATE emergency_contacts SET name = :name, phone = :phone, relation = :rel WHERE id = :id AND user_id = :uid");
        $upd->execute([
            ':name' => $name,
            ':phone' => $phone,
            ':rel'  => $relation,
            ':id'   => $contactId,
            ':uid'  => $userId
        ]);
        json_response(['message' => 'Emergency contact updated successfully.', 'id' => $contactId]);
    } else {
        // Check current count (max 3)
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM emergency_contacts WHERE user_id = :uid");
        $countStmt->execute([':uid' => $userId]);
        $currentCount = (int) $countStmt->fetchColumn();

        if ($currentCount >= 3) {
            json_error('Maximum limit of 3 emergency contacts reached. Please delete one before adding a new contact.', 400);
        }

        $ins = $pdo->prepare("INSERT INTO emergency_contacts (user_id, name, phone, relation) VALUES (:uid, :name, :phone, :rel)");
        $ins->execute([
            ':uid'   => $userId,
            ':name'  => $name,
            ':phone' => $phone,
            ':rel'   => $relation
        ]);
        $newId = (int) $pdo->lastInsertId();

        json_response(['message' => 'Emergency contact added successfully.', 'id' => $newId]);
    }
}

json_error('Method Not Allowed', 405);
