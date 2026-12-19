<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Remove all session information
$_SESSION = [];

// End the session
if (ini_get('session.use_cookies')) {
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $cookie['path'], 'domain' => $cookie['domain'],
        'secure' => $cookie['secure'], 'httponly' => $cookie['httponly'], 'samesite' => $cookie['samesite'] ?? 'Lax']);
}
session_destroy();

// Return to the welcome page
header('Location: index.php');
exit;
?>
