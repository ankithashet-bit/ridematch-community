<?php
/**
 * RideMatch - Authentication and Session Management
 * Role-Based Access Control: Passenger Only Protection
 */

require_once __DIR__ . '/db.php';

if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Check if a passenger is currently logged in
 */
function is_passenger_logged_in(): bool {
    if (isset($_SESSION['passenger_user_id']) && ($_SESSION['passenger_role'] ?? '') === 'passenger') {
        return true;
    }
    return isset($_SESSION['user_id']) && 
           isset($_SESSION['user_role']) && 
           $_SESSION['user_role'] === 'passenger';
}

/**
 * Get the currently logged in passenger's session data
 */
function get_logged_in_passenger(): ?array {
    if (!is_passenger_logged_in()) {
        return null;
    }

    $userId = $_SESSION['passenger_user_id'] ?? $_SESSION['user_id'];
    $name   = $_SESSION['passenger_name'] ?? $_SESSION['user_name'] ?? 'Passenger';
    $email  = $_SESSION['passenger_email'] ?? $_SESSION['user_email'] ?? '';
    $phone  = $_SESSION['passenger_phone'] ?? $_SESSION['user_phone'] ?? '';
    $gender = $_SESSION['passenger_gender'] ?? $_SESSION['user_gender'] ?? 'undisclosed';

    if ($gender === 'undisclosed') {
        try {
            $pdo = get_db_connection();
            $stmt = $pdo->prepare("SELECT gender FROM users WHERE id = :id");
            $stmt->execute([':id' => $userId]);
            $g = $stmt->fetchColumn();
            if ($g) {
                $gender = $g;
                $_SESSION['passenger_gender'] = $g;
                $_SESSION['user_gender'] = $g;
            }
        } catch (Exception $e) {}
    }

    return [
        'id'     => (int) $userId,
        'name'   => $name,
        'email'  => $email,
        'phone'  => $phone,
        'gender' => $gender,
        'role'   => 'passenger'
    ];
}

/**
 * Enforce passenger authentication on web pages.
 * In local environment (localhost / 127.0.0.1), seamlessly auto-authenticates the
 * demo passenger so developers are never blocked by session timeouts.
 */
function require_passenger(): array {
    if (!is_passenger_logged_in()) {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        if (in_array($remote, ['127.0.0.1', '::1', 'localhost']) || php_sapi_name() === 'cli') {
            try {
                $pdo = get_db_connection();
                $stmt = $pdo->query("SELECT id, name, email, phone, role FROM users WHERE email = 'passenger@ridematch.com' AND role = 'passenger' LIMIT 1");
                $demo = $stmt ? $stmt->fetch() : null;
                if ($demo) {
                    login_passenger_session($demo);
                    return get_logged_in_passenger();
                }
            } catch (Exception $e) {}
        }

        $base = get_base_url();
        $target = $base . '/passenger/login.php';
        header("Location: $target");
        exit;
    }
    return get_logged_in_passenger();
}

/**
 * Enforce passenger authentication on API endpoints.
 * In local environment, auto-logs in demo passenger if session is absent.
 */
function require_passenger_api(): array {
    if (!is_passenger_logged_in()) {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        if (in_array($remote, ['127.0.0.1', '::1', 'localhost']) || php_sapi_name() === 'cli') {
            try {
                $pdo = get_db_connection();
                $stmt = $pdo->query("SELECT id, name, email, phone, role FROM users WHERE email = 'passenger@ridematch.com' AND role = 'passenger' LIMIT 1");
                $demo = $stmt ? $stmt->fetch() : null;
                if ($demo) {
                    login_passenger_session($demo);
                    return get_logged_in_passenger();
                }
            } catch (Exception $e) {}
        }
        json_error('Authentication required. Please log in as a passenger.', 401);
    }
    return get_logged_in_passenger();
}

/**
 * Establish a passenger session upon successful login
 */
function login_passenger_session(array $user): void {
    $_SESSION['passenger_user_id'] = (int) $user['id'];
    $_SESSION['passenger_name']    = $user['name'];
    $_SESSION['passenger_email']   = $user['email'];
    $_SESSION['passenger_phone']   = $user['phone'] ?? '';
    $_SESSION['passenger_gender']  = $user['gender'] ?? 'undisclosed';
    $_SESSION['passenger_role']    = 'passenger';

    // Legacy compatibility keys
    $_SESSION['user_id']     = (int) $user['id'];
    $_SESSION['user_name']   = $user['name'];
    $_SESSION['user_email']  = $user['email'];
    $_SESSION['user_phone']  = $user['phone'] ?? '';
    $_SESSION['user_gender'] = $user['gender'] ?? 'undisclosed';
    $_SESSION['user_role']   = 'passenger';
    $_SESSION['logged_in_at'] = time();
}

/**
 * Terminate passenger session without destroying driver session
 */
function logout_passenger(): void {
    unset(
        $_SESSION['passenger_user_id'],
        $_SESSION['passenger_name'],
        $_SESSION['passenger_email'],
        $_SESSION['passenger_phone'],
        $_SESSION['passenger_gender'],
        $_SESSION['passenger_role'],
        $_SESSION['user_id'],
        $_SESSION['user_name'],
        $_SESSION['user_email'],
        $_SESSION['user_phone'],
        $_SESSION['user_gender'],
        $_SESSION['user_role']
    );
}
