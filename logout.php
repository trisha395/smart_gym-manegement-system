<?php
// Logout Page
// Destroy session and redirect to login

require_once 'includes/auth.php';
require_once 'includes/config.php';

logoutUser();

// Redirect to login page with success message
header('Location: ' . rtrim(BASE_URL, '/') . '/login.php?logout=success');
exit();
?>
