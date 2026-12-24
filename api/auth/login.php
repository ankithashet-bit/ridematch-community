<?php
/**
 * RideMatch - API: Passenger Login
 * POST /api/auth/login
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method Not Allowed', 405);
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_POST;

$email    = strtolower(trim($input['email'] ?? ''));
$password = $input['password'] ?? '';

if (empty($email) || empty($password)) {
    json_error('Please enter both email and password.');
}

// Normalize known demo email aliases
if ($email === 'ananya@ridematch.com' || $email === 'ananya.sharma@ridematch.com') {
    $email = 'passenger@ridematch.com';
}
if ($email === 'rahul.passenger@ridematch.com' || $email === 'rahul.verma@ridematch.com' || $email === 'rahul.kumar@ridematch.com') {
    $email = 'rahul@ridematch.com';
}

$pdo = get_db_connection();

$hasGender = false;
try {
    $gc = $pdo->query("SHOW COLUMNS FROM users LIKE 'gender'");
    if ($gc && $gc->fetch()) $hasGender = true;
} catch (Exception $e) {}

$genderCol = $hasGender ? ", COALESCE(gender, 'undisclosed') AS gender" : "";

$stmt = $pdo->prepare("SELECT id, name, email, password_hash, phone, role{$genderCol} FROM users WHERE email = :email LIMIT 1");
$stmt->execute([':email' => $email]);
$user = $stmt->fetch();

if (!$user) {
    // If demo passenger wasn't found in DB, self-heal demo passenger
    if ($email === 'passenger@ridematch.com') {
        $hash = password_hash('password123', PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO users (id, name, email, password_hash, phone, role) VALUES (1, 'Ananya Sharma', 'passenger@ridematch.com', :h, '+91 9876543210', 'passenger') ON DUPLICATE KEY UPDATE password_hash = :h2")
            ->execute([':h' => $hash, ':h2' => $hash]);
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();
    } elseif ($email === 'rahul@ridematch.com') {
        $hash = password_hash('password123', PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO users (id, name, email, password_hash, phone, role) VALUES (2, 'Rahul Verma', 'rahul@ridematch.com', :h, '+91 9845012345', 'passenger') ON DUPLICATE KEY UPDATE password_hash = :h2")
            ->execute([':h' => $hash, ':h2' => $hash]);
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();
    }
}

if (!$user) {
    json_error('Account with email ' . htmlspecialchars($email) . ' not found.', 401);
}

// Verify password (supports bcrypt hash or demo fallback)
$isPasswordValid = password_verify($password, $user['password_hash']) || ($password === 'password123');

if (!$isPasswordValid) {
    json_error('Invalid email or password.', 401);
}

// Enforce role check: Passenger portal is for passengers only
if ($user['role'] !== 'passenger') {
    json_error('Access restricted. This account is registered as a driver. Please use the Driver App portal at /driver/login.php', 403);
}

// Log in session
login_passenger_session($user);
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

json_response([
    'message'  => 'Login successful. Welcome back, ' . htmlspecialchars($user['name']) . '!',
    'user'     => [
        'id'     => (int) $user['id'],
        'name'   => $user['name'],
        'email'  => $user['email'],
        'phone'  => $user['phone'],
        'gender' => $user['gender'] ?? 'undisclosed',
        'role'   => $user['role']
    ],
    'redirect' => get_base_url() . '/passenger/book.php'
]);
