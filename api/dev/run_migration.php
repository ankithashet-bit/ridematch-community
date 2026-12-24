<?php
/**
 * RideMatch - Dev Utility: Automatic Database Migration Runner
 * /api/dev/run_migration.php
 *
 * Runs /sql/migration_phase5.sql directly via PDO so the user does not need
 * to manually open phpMyAdmin. Safe to run repeatedly (Idempotent).
 */

require_once __DIR__ . '/../../config/db.php';

$pdo = get_db_connection();
$sqlFile = __DIR__ . '/../../sql/migration_phase5.sql';

if (!file_exists($sqlFile)) {
    die("Migration file not found: " . htmlspecialchars($sqlFile));
}

$sql = file_get_contents($sqlFile);

$errors = [];
$executed = 0;

try {
    // Enable multi-queries or execute statements individually
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, 1);
    $pdo->exec($sql);
    $success = true;

    // Ensure demo accounts exist with active bcrypt hashes for 'password123'
    $hash = password_hash('password123', PASSWORD_BCRYPT);
    $pdo->prepare("
        INSERT INTO users (id, name, email, password_hash, phone, role) VALUES 
        (1, 'Ananya Sharma', 'passenger@ridematch.com', :h1, '+91 9876543210', 'passenger'),
        (2, 'Rahul Verma', 'rahul@ridematch.com', :h2, '+91 9845012345', 'passenger'),
        (3, 'Ramesh Kumar', 'ramesh@ridematch.com', :h3, '+91 9448110022', 'driver'),
        (9, 'Deepa Hegde', 'deepa@ridematch.com', :h4, '+91 9448770088', 'driver')
        ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)
    ")->execute([':h1' => $hash, ':h2' => $hash, ':h3' => $hash, ':h4' => $hash]);

    // Ensure driver profile exists for Ramesh and Deepa
    $pdo->exec("
        INSERT INTO drivers (user_id, vehicle_model, plate, vehicle_type, status, lat, lng, rating, acceptance_rate, rides_today)
        VALUES 
        (3, 'Maruti Swift Dzire', 'KA-09-CB-1001', 'cab', 'available', 12.3080, 76.6530, 4.85, 96.0, 4),
        (9, 'Tata Nexon EV', 'KA-09-CB-5544', 'cab', 'available', 12.3010, 76.6490, 4.90, 98.0, 2)
        ON DUPLICATE KEY UPDATE status = 'available'
    ");
} catch (Exception $e) {
    $success = false;
    $errors[] = $e->getMessage();
}

// Verify columns and tables
$tables = [];
$rideCols = [];
$driverCols = [];
$userCols = [];
$safePlacesCount = 0;
$womenDriversCount = 0;
$ambulanceCount = 0;

try {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $rideCols = $pdo->query("SHOW COLUMNS FROM rides")->fetchAll(PDO::FETCH_COLUMN);
    $driverCols = $pdo->query("SHOW COLUMNS FROM drivers")->fetchAll(PDO::FETCH_COLUMN);
    $userCols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    
    if (in_array('safe_places', $tables)) {
        $safePlacesCount = (int)$pdo->query("SELECT COUNT(*) FROM safe_places")->fetchColumn();
    }
    if (in_array('women_verified', $driverCols)) {
        $womenDriversCount = (int)$pdo->query("SELECT COUNT(*) FROM drivers WHERE women_verified = 1")->fetchColumn();
    }
    if (in_array('vehicle_type', $driverCols)) {
        $ambulanceCount = (int)$pdo->query("SELECT COUNT(*) FROM drivers WHERE vehicle_type = 'ambulance'")->fetchColumn();
    }
} catch (Exception $e) {
    $errors[] = $e->getMessage();
}

$isJson = (isset($_GET['format']) && $_GET['format'] === 'json') || 
          (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);

if ($isJson) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => empty($errors),
        'errors'  => $errors,
        'summary' => [
            'tables'               => $tables,
            'rides_columns'        => $rideCols,
            'drivers_columns'      => $driverCols,
            'users_columns'        => $userCols,
            'safe_places_count'    => $safePlacesCount,
            'verified_women_count' => $womenDriversCount,
            'ambulance_count'      => $ambulanceCount
        ]
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>RideMatch - Database Migration Status</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f8fafc; color: #1e293b; padding: 2rem; max-width: 800px; margin: 0 auto; }
        .card { background: #fff; border-radius: 8px; border: 1px solid #e2e8f0; padding: 1.5rem; margin-bottom: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .success { color: #059669; font-weight: 700; }
        .error { color: #dc2626; font-weight: 700; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 12px; font-weight: 600; background: #e0e7ff; color: #3730a3; margin: 2px; }
        .btn { display: inline-block; padding: 8px 16px; border-radius: 6px; background: #4f46e5; color: #fff; text-decoration: none; font-weight: 600; font-size: 14px; }
    </style>
</head>
<body>
    <div class="card">
        <h2>RideMatch Database Migration (Phase 5 &amp; Phase 2)</h2>
        <?php if (empty($errors)): ?>
            <p class="success">Migration executed successfully!</p>
        <?php else: ?>
            <p class="error">Migration encountered notices/errors:</p>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><code><?php echo htmlspecialchars($err); ?></code></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h3>Verified Schema Status</h3>
        <ul>
            <li><strong>Database Tables:</strong> <?php echo count($tables); ?> tables (<?php echo implode(', ', $tables); ?>)</li>
            <li><strong>Safe Places (Hospitals &amp; Police):</strong> <?php echo $safePlacesCount; ?> locations seeded</li>
            <li><strong>Verified Women Drivers:</strong> <?php echo $womenDriversCount; ?> drivers active</li>
            <li><strong>Emergency Ambulances:</strong> <?php echo $ambulanceCount; ?> ambulances on call</li>
            <li><strong>Rides Columns:</strong> 
                <?php foreach ($rideCols as $c): ?>
                    <span class="badge"><?php echo htmlspecialchars($c); ?></span>
                <?php endforeach; ?>
            </li>
        </ul>

        <p style="margin-top: 1.5rem;">
            <a href="../../passenger/book.php" class="btn">Proceed to Passenger Booking &rarr;</a>
        </p>
    </div>
</body>
</html>
