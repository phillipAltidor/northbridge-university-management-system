<?php

require_once __DIR__ . '/bootstrap.php';


// Make sure the user is logged in
function require_login(): void
{
    if (empty($_SESSION['user_id'])) {

        header(
            'Location: ' . app_url('login.php')
        );

        exit;
    }

    global $pdo;
    require_once __DIR__ . '/../config/database.php';
    $statement = $pdo->prepare('SELECT l.user_ID,l.user_Email,l.user_Password,l.user_Type,l.lock_var,l.no_Of_Tries FROM Login l JOIN User u ON u.user_ID=l.user_ID AND u.user_Type=l.user_Type WHERE l.user_ID = ?');
    $statement->execute([(int) $_SESSION['user_id']]);
    $account = $statement->fetch(PDO::FETCH_ASSOC);
    $current = $account['user_Password'] ?? null;
    require_once __DIR__.'/account/Access.php';
    try {$accessAllowed=$account && \Northbridge\Account\Access::decision($account,\Northbridge\Account\Access::state($pdo,(int)$_SESSION['user_id']))['allowed'];}
    catch (Throwable) {$accessAllowed=false;}

    if (!$current || !$accessAllowed || (int)($account['lock_var'] ?? 1) !== 0
        || ($account['user_Type'] ?? null) !== ($_SESSION['user_type'] ?? null)
        || !isset($_SESSION['auth_version']) || !hash_equals($_SESSION['auth_version'], hash('sha256', (string) $current))) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['login_notice'] = 'Your session ended. Please sign in again.';
        header('Location: ' . app_url('login.php'));
        exit;
    }
}


// Make sure the user has permission to view the page
function require_role(array $roles): void
{
    require_login();

    $userType = $_SESSION['user_type'] ?? '';

    if (!in_array($userType, $roles, true)) {

        http_response_code(403);

        exit(
            '403 - You do not have permission to view this page.'
        );
    }
}


// Safely display information on a page
function e($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


// Build URLs that work from the PHP dev server or an XAMPP subfolder
function app_base_path(): string
{
    $configured = runtime_base_path();
    if ($configured !== null) return $configured;
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    $directory = str_replace('\\', '/', dirname($scriptName));
    $parts = array_values(array_filter(explode('/', $directory), 'strlen'));

    if (!$parts) {
        return '';
    }

    $portalDirectories = [
        'admin',
        'student',
        'faculty',
        'statistics'
    ];

    if (in_array(end($parts), $portalDirectories, true)) {
        array_pop($parts);
    }

    if (!$parts) {
        return '';
    }

    return '/' . implode('/', $parts);
}


function app_url(string $path): string
{
    return app_base_path() . '/' . ltrim($path, '/');
}


// Send each type of user to the correct dashboard
function role_home(string $role): string
{
    switch ($role) {

        case 'Student':
            return app_url('home.php');

        case 'Faculty':
            return app_url('home.php');

        case 'Admin':
            return app_url('home.php');

        case 'StatStaff':
            return app_url('home.php');

        default:
            return app_url('index.php');
    }
}

?>
