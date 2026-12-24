<?php
/**
 * RideMatch - API: Passenger Logout
 * POST /api/auth/logout
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';

logout_passenger();

json_response([
    'message'  => 'Successfully logged out.',
    'redirect' => get_base_url() . '/passenger/login.php'
]);
