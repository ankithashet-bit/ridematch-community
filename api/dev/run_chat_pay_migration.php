<?php
/**
 * RideMatch - Dev Utility: Chatbot & Payment Migration Runner
 * Safe to re-run
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/db.php';

try {
    $pdo = get_db_connection();
    $sqlPath = __DIR__ . '/../../sql/migration_chat_pay.sql';
    
    if (!file_exists($sqlPath)) {
        echo json_encode(['success' => false, 'error' => 'Migration file not found at ' . $sqlPath]);
        exit;
    }

    $sql = file_get_contents($sqlPath);
    $pdo->exec($sql);

    $cols = $pdo->query("SHOW COLUMNS FROM rides LIKE 'payment%'")->fetchAll();

    echo json_encode([
        'success' => true,
        'message' => 'Chat & Payment migration successfully executed!',
        'columns' => $cols
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_PRETTY_PRINT);
}
