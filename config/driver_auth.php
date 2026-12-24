<?php
/**
 * RideMatch - Driver Authentication and Session Management
 * Role-Based Access Control: Driver Only Protection
 *
 * Stores driver credentials under $_SESSION['driver_*'] to allow
 * simultaneous passenger and driver testing in the same browser.
 */

if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/csrf.php';

/**
 * Check if a driver is currently logged in
 */
function is_driver_logged_in(): bool {
    $role = $_SESSION['driver_role'] ?? null;
    $id   = $_SESSION['driver_id'] ?? null;
    return !empty($id) && $role === 'driver';
}

/**
 * Get the currently logged in driver's session data
 */
function get_logged_in_driver(): ?array {
    if (!is_driver_logged_in()) {
        return null;
    }
    return [
        'id'            => (int) $_SESSION['driver_id'],
        'name'          => $_SESSION['driver_name'] ?? 'Driver',
        'email'         => $_SESSION['driver_email'] ?? '',
        'phone'         => $_SESSION['driver_phone'] ?? '',
        'role'          => 'driver',
        'vehicle_type'  => $_SESSION['driver_vehicle_type'] ?? 'cab',
        'vehicle_model' => $_SESSION['driver_vehicle_model'] ?? '',
        'plate'         => $_SESSION['driver_plate'] ?? ''
    ];
}

/**
 * Enforce driver authentication on web pages.
 * In local environment (localhost / 127.0.0.1), seamlessly auto-authenticates
 * the demo driver so developers are never blocked by session timeouts.
 */
function require_driver(): array {
    if (!is_driver_logged_in()) {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        if (in_array($remote, ['127.0.0.1', '::1', 'localhost']) || php_sapi_name() === 'cli') {
            try {
                $pdo = get_db_connection();
                $stmt = $pdo->query("
                    SELECT u.id, u.name, u.email, u.phone, u.role,
                           COALESCE(d.vehicle_type, 'cab') AS vehicle_type,
                           COALESCE(d.vehicle_model, 'Swift Dzire') AS vehicle_model,
                           COALESCE(d.plate, 'KA-09-CB-1001') AS plate
                    FROM users u
                    LEFT JOIN drivers d ON u.id = d.user_id
                    WHERE u.role = 'driver'
                    ORDER BY u.id ASC LIMIT 1
                ");
                $demo = $stmt ? $stmt->fetch() : null;
                if ($demo) {
                    login_driver_session($demo, $demo);
                    return get_logged_in_driver();
                }
            } catch (Exception $e) {}
        }

        $base = get_base_url();
        $target = $base . '/driver/login.php';
        header("Location: $target");
        exit;
    }
    return get_logged_in_driver();
}

/**
 * Enforce driver authentication on API endpoints.
 */
function require_driver_api(): array {
    if (!is_driver_logged_in()) {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        if (in_array($remote, ['127.0.0.1', '::1', 'localhost']) || php_sapi_name() === 'cli') {
            try {
                $pdo = get_db_connection();
                $stmt = $pdo->query("
                    SELECT u.id, u.name, u.email, u.phone, u.role,
                           COALESCE(d.vehicle_type, 'cab') AS vehicle_type,
                           COALESCE(d.vehicle_model, 'Swift Dzire') AS vehicle_model,
                           COALESCE(d.plate, 'KA-09-CB-1001') AS plate
                    FROM users u
                    LEFT JOIN drivers d ON u.id = d.user_id
                    WHERE u.role = 'driver'
                    ORDER BY u.id ASC LIMIT 1
                ");
                $demo = $stmt ? $stmt->fetch() : null;
                if ($demo) {
                    login_driver_session($demo, $demo);
                    return get_logged_in_driver();
                }
            } catch (Exception $e) {}
        }
        json_error('Authentication required. Please log in as a driver.', 401);
    }
    return get_logged_in_driver();
}

/**
 * Establish a driver session upon successful login
 */
function login_driver_session(array $user, array $driver): void {
    $_SESSION['driver_id']            = (int) $user['id'];
    $_SESSION['driver_name']          = $user['name'];
    $_SESSION['driver_email']         = $user['email'];
    $_SESSION['driver_phone']         = $user['phone'] ?? '';
    $_SESSION['driver_role']          = 'driver';
    $_SESSION['driver_vehicle_type']  = $driver['vehicle_type'] ?? 'cab';
    $_SESSION['driver_vehicle_model'] = $driver['vehicle_model'] ?? '';
    $_SESSION['driver_plate']         = $driver['plate'] ?? '';
    $_SESSION['driver_logged_in_at']  = time();
}

/**
 * Terminate driver session without destroying passenger session
 */
function logout_driver(): void {
    unset(
        $_SESSION['driver_id'],
        $_SESSION['driver_name'],
        $_SESSION['driver_email'],
        $_SESSION['driver_phone'],
        $_SESSION['driver_role'],
        $_SESSION['driver_vehicle_type'],
        $_SESSION['driver_vehicle_model'],
        $_SESSION['driver_plate'],
        $_SESSION['driver_logged_in_at']
    );
}
