<?php
/**
 * RideMatch - API: Driver Registration
 * POST /driver/api/register
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/driver_auth.php';
require_once __DIR__ . '/../../config/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method Not Allowed', 405);
}

// 1. Verify CSRF Token
require_csrf_token();

// 2. Parse Input (support JSON & URL-encoded Form)
$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_POST;

$name         = trim($input['name'] ?? '');
$email        = strtolower(trim($input['email'] ?? ''));
$phone        = trim($input['phone'] ?? '');
$password     = $input['password'] ?? '';
$vehicleType  = strtolower(trim($input['vehicle_type'] ?? 'cab'));
$vehicleModel = trim($input['vehicle_model'] ?? '');
$plate        = strtoupper(trim($input['plate'] ?? ''));

// 3. Validation
$errors = [];

if (empty($name) || mb_strlen($name) < 2) {
    $errors[] = 'Full name must be at least 2 characters.';
}

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'A valid email address is required.';
}

if (empty($phone) || strlen($phone) < 7) {
    $errors[] = 'A valid phone number is required.';
}

if (empty($password) || strlen($password) < 8) {
    $errors[] = 'Password must be at least 8 characters in length.';
}

if (!in_array($vehicleType, ['bike', 'auto', 'cab', 'suv'])) {
    $errors[] = 'Vehicle type must be one of: Bike, Auto, Cab, SUV.';
}

if (empty($vehicleModel) || mb_strlen($vehicleModel) < 2) {
    $errors[] = 'Vehicle model (e.g. Maruti Dzire, Bajaj RE) is required.';
}

// Plate format validation: e.g. KA-09-AB-1234 or KA09AB1234 (standard Indian vehicle format)
$cleanedPlate = preg_replace('/[^A-Z0-9]/', '', $plate);
if (empty($cleanedPlate) || strlen($cleanedPlate) < 6 || strlen($cleanedPlate) > 12) {
    $errors[] = 'Invalid vehicle registration plate. Example format: KA-09-AB-1234.';
}

if (!empty($errors)) {
    json_error(implode(' ', $errors), 422);
}

$pdo = get_db_connection();

try {
    // 4. Check uniqueness of email in users table
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    if ($stmt->fetch()) {
        json_error('This email address is already registered. Please log in instead.', 409);
    }

    // 5. Check uniqueness of plate in drivers table
    $stmt = $pdo->prepare("SELECT user_id FROM drivers WHERE plate = :plate LIMIT 1");
    $stmt->execute([':plate' => $plate]);
    if ($stmt->fetch()) {
        json_error('This vehicle registration plate is already registered to another driver.', 409);
    }

    // 6. Check if is_real column exists in drivers table (resilience)
    $hasIsReal = false;
    try {
        $c = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'is_real'");
        if ($c && $c->fetch()) $hasIsReal = true;
    } catch (Exception $e) {}

    // 7. Insert within transaction
    $pdo->beginTransaction();

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $userStmt = $pdo->prepare("
        INSERT INTO users (name, email, password_hash, phone, role, created_at)
        VALUES (:name, :email, :password_hash, :phone, 'driver', NOW())
    ");
    $userStmt->execute([
        ':name'          => $name,
        ':email'         => $email,
        ':password_hash' => $passwordHash,
        ':phone'         => $phone
    ]);
    $userId = (int) $pdo->lastInsertId();

    $isRealColSql = $hasIsReal ? ", is_real" : "";
    $isRealValSql = $hasIsReal ? ", 1" : "";

    $driverStmt = $pdo->prepare("
        INSERT INTO drivers (
            user_id, vehicle_model, plate, vehicle_type, status,
            lat, lng, rating, acceptance_rate, rides_today{$isRealColSql}
        ) VALUES (
            :user_id, :vehicle_model, :plate, :vehicle_type, 'offline',
            12.3051000, 76.6552000, 5.00, 100.00, 0{$isRealValSql}
        )
    ");
    $driverStmt->execute([
        ':user_id'       => $userId,
        ':vehicle_model' => $vehicleModel,
        ':plate'         => $plate,
        ':vehicle_type'  => $vehicleType
    ]);

    $pdo->commit();

    // 8. Log driver into DRIVER_SESSION
    $userData = [
        'id'    => $userId,
        'name'  => $name,
        'email' => $email,
        'phone' => $phone,
        'role'  => 'driver'
    ];
    $driverData = [
        'vehicle_type'  => $vehicleType,
        'vehicle_model' => $vehicleModel,
        'plate'         => $plate
    ];
    login_driver_session($userData, $driverData);

    json_response([
        'message'  => 'Registration successful! Welcome to the RideMatch Driver platform.',
        'redirect' => get_base_url() . '/driver/index.php'
    ], 201);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_error('Driver registration failed: ' . $e->getMessage(), 500);
}
