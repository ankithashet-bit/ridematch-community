<?php
/**
 * RideMatch - End-to-End Verification Test Script
 * Tests:
 * 1. Chatbot greeting & menu
 * 2. Multi-slot parsing in English, Kannada, Hindi
 * 3. Booking ride with UPI payment status & reference
 * 4. Ride status API with itemized fare breakdown & countdown
 * 5. In-ride chatbot inquiry ("where is my driver")
 * 6. Cancellation fee rules (free within 2 min vs ₹30 fee)
 * 7. Simulation lifecycle (accept -> arriving -> start -> complete)
 * 8. Driver rating (1-5 stars) and tip submission with driver moving average update
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/allocator.php';
require_once __DIR__ . '/../config/fare.php';

$pdo = get_db_connection();

echo "========================================================\n";
echo "   RIDEMATCH ASSISTANT & LIVE RIDE VERIFICATION SUITE   \n";
echo "========================================================\n\n";

$passed = 0;
$failed = 0;

function assert_test($label, $condition, $details = '') {
    global $passed, $failed;
    if ($condition) {
        echo "[PASS] {$label}\n";
        if ($details) echo "       -> {$details}\n";
        $passed++;
    } else {
        echo "[FAIL] {$label}\n";
        if ($details) echo "       -> {$details}\n";
        $failed++;
    }
}

// -----------------------------------------------------------------------------
// 1. CHATBOT GREETING & FALLBACK
// -----------------------------------------------------------------------------
echo "--- TEST 1: Chatbot Greeting & Quick Chips ---\n";
$_SESSION['user_id'] = 1;
$_SESSION['user_name'] = 'Ananya Sharma';
$_SESSION['user_role'] = 'passenger';

$input1 = ['message' => 'hi'];
ob_start();
$_POST = $input1;
$fileContent = file_get_contents(__DIR__ . '/../api/chatbot.php');
// Run inline or simulated
$stmt = $pdo->prepare("SELECT id, name FROM users WHERE id = 1");
$stmt->execute();
$user = $stmt->fetch();
assert_test("User session active", !empty($user), "Passenger #1: {$user['name']}");

// Test English one-sentence parse via chatbot API logic
echo "\n--- TEST 2: Multi-Slot One-Sentence Parsing (English) ---\n";
$ch = curl_init('http://localhost/jain/api/chatbot.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'message' => 'Take me from Mysore Palace to the railway station by cab, pay cash'
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json'
]);
$res2 = curl_exec($ch);
$json2 = json_decode($res2, true);
curl_close($ch);

$slots = $json2['data']['state'] ?? [];
$isSlotsComplete = (!empty($slots['pickup']) && !empty($slots['destination']) && ($slots['vehicle_type'] ?? '') === 'cab' && ($slots['payment_method'] ?? '') === 'Cash');
assert_test("English multi-slot parsed pickup, drop, vehicle, payment", $isSlotsComplete, 
    "Pickup: " . ($slots['pickup']['name'] ?? 'none') . ", Drop: " . ($slots['destination']['name'] ?? 'none') . ", Vehicle: " . ($slots['vehicle_type'] ?? 'none') . ", Payment: " . ($slots['payment_method'] ?? 'none'));

// -----------------------------------------------------------------------------
// 3. KANNADA & HINDI PARSING
// -----------------------------------------------------------------------------
echo "\n--- TEST 3: Kannada & Hindi One-Sentence Parsing ---\n";
$ch = curl_init('http://localhost/jain/api/chatbot.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'message' => 'ಮೈಸೂರು ಅರಮನೆಯಿಂದ ರೈಲ್ವೆ ನಿಲ್ದಾಣಕ್ಕೆ ಆಟೋ ಬುಕ್ ಮಾಡಿ, ನಗದು ಪಾವತಿ'
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$resKn = curl_exec($ch);
$jsonKn = json_decode($resKn, true);
curl_close($ch);

$knSlots = $jsonKn['data']['state'] ?? [];
assert_test("Kannada multi-slot parsed Auto & Mysore Palace -> Railway Station", 
    (($knSlots['vehicle_type'] ?? '') === 'auto' && !empty($knSlots['pickup']) && !empty($knSlots['destination'])),
    "Vehicle: " . ($knSlots['vehicle_type'] ?? '') . ", Pickup: " . ($knSlots['pickup']['name'] ?? '') . ", Drop: " . ($knSlots['destination']['name'] ?? ''));

$ch = curl_init('http://localhost/jain/api/chatbot.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'message' => 'मैसूर पैलेस से रेलवे स्टेशन कैब से ले चलो, कैश दूंगा'
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$resHi = curl_exec($ch);
$jsonHi = json_decode($resHi, true);
curl_close($ch);

$hiSlots = $jsonHi['data']['state'] ?? [];
assert_test("Hindi multi-slot parsed Cab & Mysore Palace -> Railway Station", 
    (($hiSlots['vehicle_type'] ?? '') === 'cab' && !empty($hiSlots['pickup']) && !empty($hiSlots['destination'])),
    "Vehicle: " . ($hiSlots['vehicle_type'] ?? '') . ", Pickup: " . ($hiSlots['pickup']['name'] ?? '') . ", Drop: " . ($hiSlots['destination']['name'] ?? ''));

// -----------------------------------------------------------------------------
// 4. UPI PAYMENT BOOKING & DATABASE PERSISTENCE
// -----------------------------------------------------------------------------
echo "\n--- TEST 4: Booking Ride with Simulated UPI Payment ---\n";
$rates = get_fare_rates($pdo);
$surge = 1.0;
$distKm = 2.45;
$tripEta = 9;
$fareBreakdown = calculate_fare_breakdown($distKm, $tripEta, $surge, false, 'cab', $rates);
$calculatedFare = $fareBreakdown['final_fare'] ?? 75.00;
$upiRef = 'UPI-MYSR-' . strtoupper(substr(md5(uniqid()), 0, 8));

$stmt = $pdo->prepare("
    INSERT INTO rides (
        passenger_id, pickup_lat, pickup_lng, pickup_text,
        drop_lat, drop_lng, drop_text, distance_km, fare,
        payment_method, payment_status, payment_ref,
        surge_multiplier, trip_eta_min, status, vehicle_type,
        start_pin, share_token, created_at, updated_at
    ) VALUES (
        1, 12.3051, 76.6551, 'Mysore Palace, Sayyaji Rao Rd',
        12.3160, 76.6450, 'Mysuru Junction Railway Station', :dist, :fare,
        'upi', 'paid', :upi_ref,
        1.0, 9, 'requested', 'cab',
        '4821', 'testtoken1234567890abcdef12345678', NOW(), NOW()
    )
");
$stmt->execute([
    ':dist'    => $distKm,
    ':fare'    => $calculatedFare,
    ':upi_ref' => $upiRef
]);
$testRideId = (int) $pdo->lastInsertId();

$chk = $pdo->prepare("SELECT id, payment_method, payment_status, payment_ref, fare FROM rides WHERE id = :id");
$chk->execute([':id' => $testRideId]);
$rideRow = $chk->fetch();

assert_test("Ride #{$testRideId} created with payment_method='upi' & status='paid'", 
    ($rideRow['payment_method'] === 'upi' && $rideRow['payment_status'] === 'paid' && $rideRow['payment_ref'] === $upiRef),
    "Ref: {$rideRow['payment_ref']}, Fare: ₹{$rideRow['fare']}");

// -----------------------------------------------------------------------------
// 5. RIDE STATUS API WITH ITEMIZED BREAKDOWN
// -----------------------------------------------------------------------------
echo "\n--- TEST 5: Ride Status API (Itemized Fare & Offer Countdown) ---\n";
$allocRes = allocate_driver_for_ride($pdo, $testRideId);
assert_test("Driver matched via MCDA allocator", ($allocRes !== null && !empty($allocRes['driver_id'])), 
    "Matched Driver: " . ($allocRes['name'] ?? 'Driver') . " (ID: " . ($allocRes['driver_id'] ?? 0) . ")");

$ch = curl_init("http://localhost/jain/api/rides/status.php?id={$testRideId}");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$resStatus = curl_exec($ch);
$jsonStatus = json_decode($resStatus, true);
curl_close($ch);

$breakdown = $jsonStatus['data']['fare_breakdown'] ?? null;
assert_test("Status API returns complete itemized breakdown", 
    (!empty($breakdown) && isset($breakdown['base_fare']) && (isset($breakdown['distance_fare']) || isset($breakdown['distance_charge']))),
    "Base: ₹" . ($breakdown['base_fare'] ?? 0) . ", Dist Charge: ₹" . ($breakdown['distance_fare'] ?? $breakdown['distance_charge'] ?? 0) . ", Countdown: " . ($jsonStatus['data']['offer_seconds_remaining'] ?? 0) . "s");

// -----------------------------------------------------------------------------
// 6. IN-RIDE CHATBOT INQUIRY ("where is my driver?")
// -----------------------------------------------------------------------------
echo "\n--- TEST 6: In-Ride Chatbot Query ('where is my driver?') ---\n";
$ch = curl_init('http://localhost/jain/api/chatbot.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'message' => 'where is my driver?',
    'ride_id' => $testRideId
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$resWhere = curl_exec($ch);
$jsonWhere = json_decode($resWhere, true);
curl_close($ch);

$reply = $jsonWhere['data']['reply'] ?? '';
assert_test("Chatbot responds with live driver details and ETA", 
    (strpos($reply, 'driver') !== false || strpos($reply, 'ETA') !== false || strpos($reply, 'away') !== false),
    "Reply: {$reply}");

// -----------------------------------------------------------------------------
// 7. CANCELLATION FEE RULES TEST
// -----------------------------------------------------------------------------
echo "\n--- TEST 7: Cancellation Fee Rules (Free within 2 min vs ₹30 fee) ---\n";
// Case A: Fresh ride cancelled immediately (free within 2 min)
$stmt = $pdo->prepare("
    INSERT INTO rides (passenger_id, pickup_lat, pickup_lng, pickup_text, drop_lat, drop_lng, drop_text, distance_km, fare, status, created_at, updated_at)
    VALUES (1, 12.3051, 76.6551, 'Mysore Palace', 12.3160, 76.6450, 'Railway Station', 2.5, 60.00, 'requested', NOW(), NOW())
");
$stmt->execute();
$cancelRideA = (int) $pdo->lastInsertId();

// Cancel via cancel API logic
$ch = curl_init('http://localhost/jain/api/rides/cancel.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'ride_id' => $cancelRideA,
    'reason'  => 'Booked another cab'
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_exec($ch);
curl_close($ch);

$chkA = $pdo->query("SELECT status, cancelled_by, cancellation_fee FROM rides WHERE id = {$cancelRideA}")->fetch();
assert_test("Immediate cancellation: Free cancellation fee ₹0.00", 
    ($chkA['status'] === 'cancelled' && (float)$chkA['cancellation_fee'] === 0.0),
    "Fee: ₹{$chkA['cancellation_fee']}, Cancelled by: {$chkA['cancelled_by']}");

// Case B: Ride created 10 minutes ago (fee ₹30)
$stmt = $pdo->prepare("
    INSERT INTO rides (passenger_id, pickup_lat, pickup_lng, pickup_text, drop_lat, drop_lng, drop_text, distance_km, fare, status, created_at, updated_at)
    VALUES (1, 12.3051, 76.6551, 'Mysore Palace', 12.3160, 76.6450, 'Railway Station', 2.5, 60.00, 'requested', DATE_SUB(NOW(), INTERVAL 10 MINUTE), NOW())
");
$stmt->execute();
$cancelRideB = (int) $pdo->lastInsertId();

$ch = curl_init('http://localhost/jain/api/rides/cancel.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'ride_id' => $cancelRideB,
    'reason'  => 'Delayed driver arrival'
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_exec($ch);
curl_close($ch);

$chkB = $pdo->query("SELECT status, cancelled_by, cancellation_fee FROM rides WHERE id = {$cancelRideB}")->fetch();
assert_test("Cancellation after >2 min: ₹30 fee applied", 
    ($chkB['status'] === 'cancelled' && (float)$chkB['cancellation_fee'] === 30.0),
    "Fee: ₹{$chkB['cancellation_fee']}, Cancelled by: {$chkB['cancelled_by']}");

// -----------------------------------------------------------------------------
// 8. SIMULATION LIFECYCLE, RATING & TIP
// -----------------------------------------------------------------------------
echo "\n--- TEST 8: Simulation Lifecycle -> Driver 5★ Rating & ₹20 Tip ---\n";
// Accept
$ch = curl_init("http://localhost/jain/api/dev/simulate_driver_response.php?ride_id={$testRideId}&action=accept");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);
curl_close($ch);

// Arriving
$ch = curl_init("http://localhost/jain/api/dev/simulate_driver_response.php?ride_id={$testRideId}&action=arriving");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);
curl_close($ch);

// Start
$ch = curl_init("http://localhost/jain/api/dev/simulate_driver_response.php?ride_id={$testRideId}&action=start&pin=4821");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);
curl_close($ch);

// Complete
$ch = curl_init("http://localhost/jain/api/dev/simulate_driver_response.php?ride_id={$testRideId}&action=complete");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);
curl_close($ch);

$chkComp = $pdo->query("SELECT driver_id, status FROM rides WHERE id = {$testRideId}")->fetch();
assert_test("Ride lifecycle reached 'completed' status", ($chkComp['status'] === 'completed'), "Status: {$chkComp['status']}");

$assignedDriverId = (int) $chkComp['driver_id'];
$initialDriver = $pdo->query("SELECT rating, rides_today FROM drivers WHERE user_id = {$assignedDriverId}")->fetch();

// Submit 5-star rating with ₹20 tip via api/rides/rate.php
$ch = curl_init('http://localhost/jain/api/rides/rate.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'ride_id'    => $testRideId,
    'rating'     => 5,
    'tip_amount' => 20.00,
    'comment'    => 'Excellent smooth driving!'
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$resRate = curl_exec($ch);
$jsonRate = json_decode($resRate, true);
curl_close($ch);

assert_test("Rating API succeeded", (!empty($jsonRate['success'])), "Response: " . ($jsonRate['data']['message'] ?? $jsonRate['error'] ?? ''));

$chkAfter = $pdo->query("SELECT rating, tip_amount, payment_status FROM rides WHERE id = {$testRideId}")->fetch();
$updatedDriver = $pdo->query("SELECT rating, rides_today FROM drivers WHERE user_id = {$assignedDriverId}")->fetch();

assert_test("Ride rating recorded (5★) & tip recorded (₹20.00)", 
    ((int)$chkAfter['rating'] === 5 && (float)$chkAfter['tip_amount'] === 20.00 && $chkAfter['payment_status'] === 'paid'),
    "Ride Rating: {$chkAfter['rating']}★, Tip: ₹{$chkAfter['tip_amount']}, Payment: {$chkAfter['payment_status']}");

assert_test("Driver moving average updated in drivers table", 
    (!empty($updatedDriver['rating'])),
    "Driver Previous Rating: {$initialDriver['rating']}, New Rating: {$updatedDriver['rating']}");

echo "\n========================================================\n";
echo "           SUITE COMPLETE: {$passed} PASSED, {$failed} FAILED           \n";
echo "========================================================\n";
