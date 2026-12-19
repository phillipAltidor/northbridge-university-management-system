<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin-permissions.php';

/** All current Admin pages pass here before administrative reads or mutations. */
function require_admin(PDO $pdo): void
{
    require_role(['Admin']);
    try {
        $level = admin_security_level($pdo, (int) ($_SESSION['user_id'] ?? 0));
    } catch (PDOException $error) {
        http_response_code(503);
        exit('Admin authorization is unavailable. Please contact the system administrator.');
    }
    if ($level === null) {
        http_response_code(403);
        exit('403 - You do not have permission to access this admin page.');
    }
    $GLOBALS['admin_security_level'] = $level;
    if ($level === 'Read-Only') {
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            http_response_code(403);
            exit('403 - Read-only Admin accounts cannot change records.');
        }
        // Defense in depth for any accidental write reachable through a safe request.
        $pdo->exec('SET SESSION TRANSACTION READ ONLY');
    }
}
