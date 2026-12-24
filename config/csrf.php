<?php
/**
 * RideMatch - CSRF Protection Utilities
 */

if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Generate or retrieve existing CSRF token for the session
 */
function get_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate a submitted CSRF token
 */
function verify_csrf_token(?string $token): bool {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Enforce CSRF check on API/Form POST requests
 */
function require_csrf_token(?string $token = null): void {
    if ($token === null) {
        // Look in headers first (e.g. X-CSRF-Token)
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        
        // Then in POST body
        if (!$token && isset($_POST['csrf_token'])) {
            $token = $_POST['csrf_token'];
        }

        // Then in raw JSON input
        if (!$token) {
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true);
            if (is_array($data) && isset($data['csrf_token'])) {
                $token = $data['csrf_token'];
            }
        }
    }

    if (!verify_csrf_token($token)) {
        if (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'error'   => 'Invalid or missing CSRF token. Please refresh the page.'
            ]);
            exit;
        } else {
            die('<div style="font-family:sans-serif;max-width:500px;margin:50px auto;padding:20px;border:1px solid #ef4444;border-radius:8px;background:#fef2f2;color:#991b1b;">'
                . '<h3>Security Validation Failed</h3>'
                . '<p>Invalid or expired CSRF token. Please return to the previous page and try again.</p>'
                . '</div>');
        }
    }
}
