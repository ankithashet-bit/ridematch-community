<?php
/**
 * RideMatch - Dev Utility: AI Phase 6 Migration Runner
 * Safe to re-run
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';

try {
    $pdo = get_db_connection();
    $sqlPath = __DIR__ . '/../../sql/migration_phase6_ai.sql';
    
    if (!file_exists($sqlPath)) {
        echo json_encode(['success' => false, 'error' => 'Migration file not found at ' . $sqlPath]);
        exit;
    }

    $sql = file_get_contents($sqlPath);
    // Split by semicolons for statements that are not stored procedures
    // Execute raw SQL directly through PDO
    $pdo->exec($sql);

    // Verify
    $tables = $pdo->query("SHOW TABLES LIKE '%demand%'")->fetchAll(PDO::FETCH_COLUMN);
    $zones = $pdo->query("SELECT id, name, center_lat, center_lng FROM zones LIMIT 3")->fetchAll();

    echo json_encode([
        'success' => true,
        'message' => 'Phase 6 AI Demand & Zone Intelligence migration successfully executed!',
        'verified_tables' => $tables,
        'sample_zones' => $zones
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_PRETTY_PRINT);
}
