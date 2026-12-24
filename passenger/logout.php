<?php
/**
 * RideMatch - Passenger Logout Page
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

logout_passenger();
header("Location: " . get_base_url() . "/passenger/login.php");
exit;
