<?php
declare(strict_types=1);
require_once __DIR__ . '/environment.php';
try {
    runtime_assert_safe_environment();
    if (runtime_is_production()) {
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        ini_set('zend.exception_ignore_args', '1');
    }
    runtime_start_session();
} catch (Throwable $error) {
    if (PHP_SAPI === 'cli') throw $error;
    error_log('Northbridge runtime/session configuration refused.');
    http_response_code(503);
    exit('Sign-in is temporarily unavailable. Contact the system administrator.');
}
