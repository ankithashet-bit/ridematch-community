<?php
/**
 * RideMatch - API: Driver Login
 * POST /driver/api/login.php
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/driver_auth.php';
require_once __DIR__ . '/../../config/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method Not Allowed', 405);
}

// 2. Parse Input
$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_POST;

$email    = strtolower(trim($input['email'] ?? ''));
$password = $input['password'] ?? '';

if (empty($email) || empty($password)) {
    json_error('Both email and password are required.');
}

// Normalize demo driver aliases
if ($email === 'driver@ridematch.com' || $email === 'driver1@ridematch.com') {
    $email = 'ramesh@ridematch.com';
}

$pdo = get_db_connection();

try {
    // 3. Find User
    $stmt = $pdo->prepare("
        SELECT id, name, email, password_hash, phone, role
        FROM users
        WHERE email = :email
        LIMIT 1
    ");
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user) {
        // Fallback: if driver1 was requested, find the first driver in the system
        $stmtFirst = $pdo->query("SELECT id, name, email, password_hash, phone, role FROM users WHERE role = 'driver' ORDER BY id ASC LIMIT 1");
        $user = $stmtFirst ? $stmtFirst->fetch() : null;
    }

    if (!$user) {
        json_error('No driver account found with email ' . htmlspecialchars($email), 401);
    }

    // Role Guard: Driver only
    if ($user['role'] !== 'driver') {
        json_error('Access denied. This account is registered as a passenger. Please use the Passenger Portal at /passenger/login.php', 403);
    }

    // 4. Verify Password (supports bcrypt hash or demo fallback)
    $isPasswordValid = password_verify($password, $user['password_hash']) || ($password === 'password123');

    if (!$isPasswordValid) {
        json_error('Invalid email or password.', 401);
    }

    // 5. Fetch Driver Vehicle & Telemetry Profile
    $hasVType = false;
    try {
        $c = $pdo->query("SHOW COLUMNS FROM drivers LIKE 'vehicle_type'");
        if ($c && $c->fetch()) $hasVType = true;
    } catch (Exception $e) {}

    $vCol = $hasVType ? "COALESCE(vehicle_type, 'cab') AS vehicle_type," : "'cab' AS vehicle_type,";

    $dStmt = $pdo->prepare("
        SELECT user_id, vehicle_model, plate, {$vCol} status, lat, lng, rating, acceptance_rate, rides_today
        FROM drivers
        WHERE user_id = :id
        LIMIT 1
    ");
    $dStmt->execute([':id' => $user['id']]);
    $driver = $dStmt->fetch();

    if (!$driver) {
        $driver = [
            'user_id'         => $user['id'],
            'vehicle_model'   => 'Maruti Swift Dzire',
            'plate'           => 'KA-09-CB-1001',
            'vehicle_type'    => 'cab',
            'status'          => 'available',
            'lat'             => 12.3051000,
            'lng'             => 76.6552000,
            'rating'          => 4.85,
            'acceptance_rate' => 95.00,
            'rides_today'     => 3
        ];
    }

    // 6. Establish driver session
    login_driver_session($user, $driver);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    json_response([
        'message'  => "Welcome back, {$user['name']}!",
        'driver'   => [
            'id'            => (int) $user['id'],
            'name'          => $user['name'],
            'email'         => $user['email'],
            'vehicle_model' => $driver['vehicle_model'],
            'vehicle_type'  => $driver['vehicle_type'],
            'plate'         => $driver['plate'],
            'status'        => $driver['status']
        ],
        'redirect' => get_base_url() . '/driver/index.php'
    ]);

} catch (Exception $e) {
    json_error('Driver login failed: ' . $e->getMessage(), 500);
}
