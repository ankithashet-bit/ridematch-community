<?php
/**
 * RideMatch - Database Connection & Core Utilities
 * Standard XAMPP PDO MySQL Configuration
 */

// Set application default timezone to Indian Standard Time (Mysuru, Karnataka)
date_default_timezone_set('Asia/Kolkata');

// Start session if not started and running in a web server environment
if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database Credentials
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'ridematch');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

// Shared Configuration Flags
// USE_REAL_GPS: true enables real browser navigator.geolocation; false forces simulated Mysore Palace location
define('USE_REAL_GPS', getenv('USE_REAL_GPS') !== false ? filter_var(getenv('USE_REAL_GPS'), FILTER_VALIDATE_BOOLEAN) : true);

/**
 * Get singleton PDO Database Connection
 *
 * @return PDO
 * @throws Exception
 */
function get_db_connection(): PDO {
    static $pdo = null;

    if ($pdo === null) {
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 3,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
        ];

        $hosts = array_values(array_unique([DB_HOST, '127.0.0.1', 'localhost']));
        $lastException = null;

        foreach ($hosts as $host) {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, DB_PORT, DB_NAME);
            try {
                $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                break;
            } catch (PDOException $e) {
                $lastException = $e;
            }
        }

        if (!$pdo && $lastException) {
            // Check if request is an API call
            $is_api = (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false);
            if ($is_api) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'error'   => 'Database connection failed. Please ensure MySQL is running in XAMPP and database "ridematch" is imported. Error: ' . $lastException->getMessage()
                ]);
                exit;
            } else {
                die('<div style="font-family:sans-serif;max-width:600px;margin:50px auto;padding:24px;border:1px solid #f87171;border-radius:8px;background:#fef2f2;color:#991b1b;">'
                    . '<h2 style="margin-top:0;">Database Connection Error</h2>'
                    . '<p>Could not connect to the RideMatch MySQL database.</p>'
                    . '<p><strong>Troubleshooting:</strong></p>'
                    . '<ol>'
                    . '<li>Start <strong>Apache</strong> and <strong>MySQL</strong> in the XAMPP Control Panel.</li>'
                    . '<li>Open <a href="http://localhost/phpmyadmin" target="_blank">phpMyAdmin</a>.</li>'
                    . '<li>Import <code>/sql/schema.sql</code> and <code>/sql/seed.sql</code>.</li>'
                    . '</ol>'
                    . '<p><small>Details: ' . htmlspecialchars($lastException->getMessage()) . '</small></p>'
                    . '</div>');
            }
        }
    }

    return $pdo;
}

/**
 * Standardized JSON success response
 * Format: { "success": true, "data": ... }
 */
function json_response($data = null, int $statusCode = 200): void {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($statusCode);
    }
    echo json_encode([
        'success' => true,
        'data'    => $data
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Standardized JSON error response
 * Format: { "success": false, "error": ... }
 */
function json_error(string $message, int $statusCode = 400, array $extra = []): void {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($statusCode);
    }
    $response = array_merge([
        'success' => false,
        'error'   => $message
    ], $extra);
    echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Dynamically compute project base URL
 * Works seamlessly whether hosted under /ridematch/, /jain/, or root.
 */
function get_base_url(): string {
    // 1. Match project root directory relative to DOCUMENT_ROOT if available
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']);
        $projRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
        if (str_starts_with($projRoot, $docRoot)) {
            $rel = substr($projRoot, strlen($docRoot));
            return rtrim(str_replace('\\', '/', $rel), '/');
        }
    }

    // 2. Fallback: strip known project subfolders from SCRIPT_NAME
    $script_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = preg_replace('#/(passenger|driver|api|config|sql|assets)(/.*)?$#i', '', $script_dir);
    return rtrim($base ?: '', '/');
}
