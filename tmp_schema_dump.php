<?php
include 'includes/db.php';
ob_start();
$tables = ['users', 'members', 'workout_plans', 'diet_plans', 'attendance', 'payments', 'progress', 'activity_log'];
foreach ($tables as $table) {
    echo "--- Table: $table ---\n";
    try {
        $stmt = $pdo->query("DESCRIBE $table");
        while ($row = $stmt->fetch()) {
            echo "{$row['Field']} - {$row['Type']} - {$row['Null']} - {$row['Key']} - {$row['Default']}\n";
        }
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
    }
    echo "\n";
}
file_put_contents('tmp_schema_output.txt', ob_get_clean());
