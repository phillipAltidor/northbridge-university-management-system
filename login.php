<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth.php';
$portalRoles = require __DIR__ . '/config/portal-roles.php';
$roleInput = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['role'] ?? '') : ($_GET['role'] ?? '');
if (!is_string($roleInput) || ($roleInput !== '' && !isset($portalRoles[$roleInput]))) {
    header('Location: index.php');
    exit;
}
$selectedRole = $roleInput;
$loginURL = 'login.php' . ($selectedRole !== '' ? '?role=' . rawurlencode($selectedRole) : '');

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . role_home($_SESSION['user_type']));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    require __DIR__ . '/includes/login-page.php';
    exit;
}

require_once __DIR__ . '/config/database.php';

$email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

if ($email === '' || $password === '') {
    $_SESSION['login_error'] = 'Please enter your email and password.';
    header('Location: ' . $loginURL);
    exit;
}

require_once __DIR__ . '/includes/login-service.php';
try {
    $user = (new PortalLoginService($pdo))->attempt($email, $password, $selectedRole);
} catch (Throwable $failure) {
    error_log('Login service failed.');
    $_SESSION['login_error'] = 'Sign-in is temporarily unavailable. Please try again later.';
    header('Location: ' . $loginURL); exit;
}
if (!$user['allowed']) {
    $_SESSION['login_error'] = match ($user['reason']) {
        'portal' => 'Unable to sign in to this portal. Check your credentials and selected portal.',
        'locked' => 'This account is locked. Contact an administrator.',
        'restricted' => 'Account access is restricted. Contact an administrator.',
        'attempt-limit' => 'Account locked after 3 unsuccessful attempts.',
        default => 'Invalid email or password.',
    };
    header('Location: ' . $loginURL); exit;
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['user_ID'];
$_SESSION['user_type'] = $user['user_Type'];
$_SESSION['auth_version'] = $user['auth_version'];
$_SESSION['email'] = $user['user_Email'];
$_SESSION['name'] = $user['first_Name'] . ' ' . $user['last_Name'];

header('Location: ' . role_home($user['user_Type']));
exit;
?>
