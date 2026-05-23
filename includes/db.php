<?php
// Database Configuration
// Hostinger Production Database

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASSWORD', '');
define('DB_NAME', 'smart_gym');

try {
    // Create PDO connection
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASSWORD,
        array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        )
    );
    $GLOBALS['pdo'] = $pdo; // So DB is available when this file is included from a function (e.g. logout)
} catch (PDOException $e) {
    // Hide error details in production for security
    error_log('DB Connection Error: ' . $e->getMessage());
    die('Database connection failed. Please contact the administrator.');
}

// Helper function for secure database queries
function executeQuery($query, $params = []) {
    $pdo = $GLOBALS['pdo'] ?? null;
    if ($pdo === null) {
        return false;
    }
    try {
        $statement = $pdo->prepare($query);
        $statement->execute($params);
        return $statement;
    } catch (PDOException $e) {
        error_log('Query Error: ' . $e->getMessage());
        return false;
    }
}

// Fetch single row
function fetchOne($query, $params = []) {
    $result = executeQuery($query, $params);
    return $result ? $result->fetch() : false;
}

// Fetch all rows
function fetchAll($query, $params = []) {
    $result = executeQuery($query, $params);
    return $result ? $result->fetchAll() : [];
}

// Execute insert, update, delete
function execute($query, $params = []) {
    $result = executeQuery($query, $params);
    return $result ? $result->rowCount() : 0;
}

// Get last insert ID
function lastInsertId() {
    $pdo = $GLOBALS['pdo'] ?? null;
    return $pdo ? $pdo->lastInsertId() : null;
}
?>
