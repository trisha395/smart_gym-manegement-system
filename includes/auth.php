<?php
// Authentication System
// Session-based authentication with password hashing

session_start();

// Load config for BASE_URL (defines the subdirectory prefix, e.g. /smart-gym)
if (!defined('BASE_URL')) {
    require_once __DIR__ . '/config.php';
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

// Check if user is admin
function isAdmin() {
    return isLoggedIn() && $_SESSION['role'] === 'admin';
}

// Check if user is member
function isMember() {
    return isLoggedIn() && $_SESSION['role'] === 'member';
}

// Verify admin access - redirect if not admin
function requireAdmin() {
    if (!isAdmin()) {
        header('Location: ' . rtrim(defined('BASE_URL') ? BASE_URL : '', '/') . '/login.php?error=unauthorized');
        exit();
    }
}

// Verify member access - redirect if not member
function requireMember() {
    if (!isMember()) {
        header('Location: ' . rtrim(defined('BASE_URL') ? BASE_URL : '', '/') . '/login.php?error=unauthorized');
        exit();
    }
}

// Verify login - redirect if not logged in
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . rtrim(defined('BASE_URL') ? BASE_URL : '', '/') . '/login.php?error=login_required');
        exit();
    }
}

// Login user
function loginUser($email, $password) {
    include_once __DIR__ . '/db.php';
    
    // Prevent SQL injection - use prepared statement
    $query = "SELECT id, name, email, password, role FROM users WHERE email = ?";
    $user = fetchOne($query, [$email]);
    
    if ($user) {
        // Normalize role to lowercase for consistent checks (isAdmin/isMember)
        $role = strtolower(trim($user['role'] ?? 'member'));
        // Try bcrypt first (hashed password)
        if (password_verify($password, $user['password'])) {
            // Password is correct (hashed)
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $role;
            
            // Log activity
            logActivity($user['id'], 'Login', 'User logged in');
            
            return true;
        }
        // Fallback: try plain text comparison (for legacy/plain text passwords)
        elseif ($password === $user['password']) {
            // Password is correct (plain text)
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $role;
            
            // Hash and update the password for security (upgrade to bcrypt)
            $hashed = password_hash($password, PASSWORD_BCRYPT);
            $updateQuery = "UPDATE users SET password = ? WHERE id = ?";
            executeQuery($updateQuery, [$hashed, $user['id']]);
            
            // Log activity
            logActivity($user['id'], 'Login', 'User logged in');
            
            return true;
        }
    }
    
    return false;
}

// Logout user
function logoutUser() {
    if (isset($_SESSION['user_id'])) {
        include_once __DIR__ . '/db.php';
        if (isset($GLOBALS['pdo']) && $GLOBALS['pdo']) {
            logActivity($_SESSION['user_id'], 'Logout', 'User logged out');
        }
    }
    
    $_SESSION = [];
    session_destroy();
    
    setcookie(session_name(), '', time() - 3600, '/');
}

// Log admin activities
function logActivity($admin_id, $action, $description) {
    include_once __DIR__ . '/db.php';
    
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $query = "INSERT INTO activity_log (admin_id, action, description, ip_address) 
              VALUES (?, ?, ?, ?)";
    
    execute($query, [$admin_id, $action, $description, $ip_address]);
}

// Hash password
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
}

// Verify password
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Get current user info
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    include_once __DIR__ . '/db.php';
    $query = "SELECT * FROM users WHERE id = ?";
    return fetchOne($query, [$_SESSION['user_id']]);
}

// Get member profile
function getMemberProfile($member_id) {
    include_once __DIR__ . '/db.php';
    
    $query = "SELECT m.*, u.name, u.email FROM members m 
              JOIN users u ON m.user_id = u.id 
              WHERE m.id = ?";
    
    return fetchOne($query, [$member_id]);
}

// Check authentication token (for API calls if needed)
function verifyToken($token) {
    // Basic implementation - can be extended with JWT
    return hash_equals($token, $_SESSION['token'] ?? '');
}

// Regenerate session ID for security (do this on login)
function regenerateSessionId() {
    session_regenerate_id(true);
}

// CSRF token generation
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Verify CSRF token
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Sanitize input
function sanitizeInput($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

// Validate email
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}
?>
