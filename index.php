<?php
/**
 * RideMatch - Entry Point
 * Redirects to Passenger Booking or Login Portal
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/auth.php';

$base_url = get_base_url();

if (is_passenger_logged_in()) {
    header("Location: " . $base_url . "/passenger/book.php");
} else {
    header("Location: " . $base_url . "/passenger/login.php");
}
exit;
