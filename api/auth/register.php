<?php
/**
 * RideMatch - API: Passenger Registration
 * POST /api/auth/register
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method Not Allowed', 405);
}

// Parse request payload (JSON or POST)
$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_POST;

$name     = trim($input['name'] ?? '');
$email    = strtolower(trim($input['email'] ?? ''));
$password = $input['password'] ?? '';
$phone    = trim($input['phone'] ?? '');
$gender   = strtolower(trim($input['gender'] ?? 'undisclosed'));
if (!in_array($gender, ['female', 'male', 'other', 'undisclosed'])) {
    $gender = 'undisclosed';
}

// Validation
if (empty($name)) {
    json_error('Full name is required.');
}
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_error('A valid email address is required.');
}
if (empty($password) || strlen($password) < 6) {
    json_error('Password must be at least 6 characters.');
}
if (empty($phone)) {
    json_error('Phone number is required.');
}

$pdo = get_db_connection();

// Check if email already registered
$checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
$checkStmt->execute([':email' => $email]);
if ($checkStmt->fetch()) {
    json_error('An account with this email address already exists.');
}

// Hash password securely
$passwordHash = password_hash($password, PASSWORD_BCRYPT);

// Check if gender column exists in users
$hasGenderCol = false;
try {
    $gc = $pdo->query("SHOW COLUMNS FROM users LIKE 'gender'");
    if ($gc && $gc->fetch()) $hasGenderCol = true;
} catch (Exception $e) {}

$genderColSql = $hasGenderCol ? ", gender" : "";
$genderValSql = $hasGenderCol ? ", :gender" : "";

try {
    $insertParams = [
        ':name'          => $name,
        ':email'         => $email,
        ':password_hash' => $passwordHash,
        ':phone'         => $phone
    ];
    if ($hasGenderCol) {
        $insertParams[':gender'] = $gender;
    }

    $insertStmt = $pdo->prepare("
        INSERT INTO users (name, email, password_hash, phone, role{$genderColSql})
        VALUES (:name, :email, :password_hash, :phone, 'passenger'{$genderValSql})
    ");
    $insertStmt->execute($insertParams);

    $userId = (int) $pdo->lastInsertId();

    $user = [
        'id'     => $userId,
        'name'   => $name,
        'email'  => $email,
        'phone'  => $phone,
        'gender' => $gender,
        'role'   => 'passenger'
    ];

    // Log the user into session
    login_passenger_session($user);

    // Initial welcome notification
    $notifStmt = $pdo->prepare("
        INSERT INTO notifications (user_id, ride_id, message)
        VALUES (:user_id, NULL, 'Welcome to RideMatch! Book your first ride in Mysuru.')
    ");
    $notifStmt->execute([':user_id' => $userId]);

    json_response([
        'message'  => 'Registration successful.',
        'user'     => $user,
        'redirect' => get_base_url() . '/passenger/book.php'
    ], 201);

} catch (Exception $e) {
    json_error('Registration failed: ' . $e->getMessage(), 500);
}
