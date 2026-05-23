<?php
// One-time setup script to hash passwords in the database
// Run this ONCE, then delete the file

require_once 'includes/db.php';

// Hash the demo passwords
$hashed_admin = password_hash('admin123', PASSWORD_BCRYPT);
$hashed_member = password_hash('member123', PASSWORD_BCRYPT);

try {
    // Update admin password
    $query1 = "UPDATE users SET password = ? WHERE email = 'admin@smartgym.com'";
    $stmt = $GLOBALS['pdo']->prepare($query1);
    $stmt->execute([$hashed_admin]);
    
    // Update member passwords
    $query2 = "UPDATE users SET password = ? WHERE email IN ('john@gmail.com', 'jane@gmail.com', 'mike@gmail.com')";
    $stmt = $GLOBALS['pdo']->prepare($query2);
    $stmt->execute([$hashed_member]);
    
    echo "<h2 style='color: green;'>✓ Passwords successfully hashed and updated!</h2>";
    echo "<p>You can now log in with the demo credentials.</p>";
    echo "<p><strong>Admin:</strong> admin@smartgym.com / admin123</p>";
    echo "<p><strong>Member:</strong> john@gmail.com / member123</p>";
    echo "<p style='color: red;'><strong>IMPORTANT:</strong> Delete this file (setup_passwords.php) from your server after running it once.</p>";
    
} catch (Exception $e) {
    echo "<h2 style='color: red;'>✗ Error: " . $e->getMessage() . "</h2>";
}
?>
