<?php
require 'includes/db.php';
try {
    execute("ALTER TABLE payments ADD COLUMN duration_months INT DEFAULT 1");
    echo "Column duration_months added successfully.\n";
} catch (Exception $e) {
    if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
        echo "Column already exists.\n";
    } else {
        echo "Error: " . $e->getMessage() . "\n";
    }
}
?>
