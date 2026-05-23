<?php
// Base URL for CSS/JS and links. Must match your app URL path.
// Examples: '/smart-gym' when URL is http://localhost/ ... or '' if app is at http://localhost/

if (!defined('BASE_URL')) {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $dir = dirname($script);
    if (preg_match('#/(member|admin|api)(/|$)#', $dir)) {
        $dir = dirname($dir);
    }
    if ($dir === '/' || $dir === '' || $dir === '.') {
        $dir = '';
    }
    define('BASE_URL', $dir);
}

// ─── Manual UPI Payment Configuration ──────────────────────────────────
// Update with your gym's official UPI ID (e.g., smartgym@upi)
if (!defined('GYM_UPI_ID')) define('GYM_UPI_ID', 'smartgym@okaxis');
if (!defined('GYM_NAME'))   define('GYM_NAME',   'Smart Gym');
