<?php
declare(strict_types=1);

/** Process environment takes precedence over an optional private configuration file. */
function runtime_value(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    if ($value !== false) return $value;
    return isset($_ENV[$key]) && is_scalar($_ENV[$key]) ? (string) $_ENV[$key] : $default;
}

function load_env(string $path): void
{
    if (!is_file($path) || !is_readable($path)) throw new RuntimeException('Configuration file is unavailable.');
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if (!preg_match('/^[A-Z][A-Z0-9_]*$/D', $key)) throw new RuntimeException('Configuration key is invalid.');
        $value = trim($value);
        if (strlen($value) >= 2 && in_array($value[0], ["\"", "'"], true) && $value[strlen($value)-1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        $processValue = getenv($key);
        $_ENV[$key] = $processValue === false ? $value : $processValue;
        // Existing policy/evidence readers use getenv(); retain their interface
        // without letting a file replace a service-owned process setting.
        if ($processValue === false && preg_match('/^(?:APP_|DB_|MAIL_|NORTHBRIDGE_)/D', $key)) {
            putenv($key . '=' . $_ENV[$key]);
        }
    }
}

function runtime_is_production(): bool
{
    return runtime_value('APP_ENV', 'local') === 'production';
}

function runtime_load_environment(): void
{
    static $loaded = false;
    if ($loaded) return;
    $root = realpath(dirname(__DIR__));
    $explicit = runtime_value('APP_CONFIG_FILE');
    if ($explicit !== null && $explicit !== '') {
        $file = realpath($explicit);
        if (!$file || !is_file($file) || !is_readable($file)) throw new RuntimeException('Private configuration is unavailable.');
        if (runtime_is_production() && (str_starts_with($file, $root . DIRECTORY_SEPARATOR) || (fileperms($file) & 0007))) {
            throw new RuntimeException('Production configuration must be private and outside the application.');
        }
        load_env($file);
    } elseif (!runtime_is_production() && is_file($root . '/.env')) {
        $file = realpath($root . '/.env');
        load_env($file);
    }
    // A file may select production; apply its privacy rules after loading too.
    if (runtime_is_production() && isset($file) && (str_starts_with($file, $root . DIRECTORY_SEPARATOR) || (fileperms($file) & 0007))) {
        throw new RuntimeException('Production configuration must be private and outside the application.');
    }
    $loaded = true;
}

/** Reject test authority in both production and production-like staging. */
function runtime_assert_safe_environment(): void
{
    runtime_load_environment();
    $mode = runtime_value('APP_ENV', 'local');
    if (!in_array($mode, ['local', 'demo', 'test', 'testing', 'staging', 'production'], true)) throw new RuntimeException('Application environment is invalid.');
    if (!in_array($mode, ['production', 'staging'], true)) return;
    $variables = array_merge($_ENV, getenv());
    foreach ($variables as $key => $value) {
        $fixture = str_starts_with((string) $key, 'NORTHBRIDGE_')
            && (str_contains((string) $key, 'FIXTURE') || str_starts_with((string) $key, 'NORTHBRIDGE_ATTENDANCE_SIMULATION_') || preg_match('/_TEST(?:S|_POLICIES)?(?:_|$)/D', (string) $key));
        if (($fixture || in_array($key, ['MAIL_DEMO_RECIPIENT', 'NORTHBRIDGE_REHEARSAL_DB'], true))
            && !in_array(strtolower(trim((string) $value)), ['', '0', 'false', 'off', 'no'], true)) {
            throw new RuntimeException('Test configuration is forbidden in this environment.');
        }
    }
}

function runtime_base_path(): ?string
{
    $raw = runtime_value('APP_BASE_PATH');
    $url = runtime_value('APP_BASE_URL');
    if ($raw === null && $url !== null && $url !== '') $raw = parse_url($url, PHP_URL_PATH) ?: '';
    if ($raw === null) return null;
    $raw = rtrim($raw, '/');
    if ($raw !== '' && (!preg_match('~^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+$~D', $raw))) throw new RuntimeException('Application base path is invalid.');
    return $raw;
}

function runtime_session_settings(): array
{
    runtime_assert_safe_environment();
    $production = runtime_is_production();
    $settings = ['strict' => true, 'onlyCookies' => true, 'httpOnly' => true, 'sameSite' => 'Lax',
        'secure' => $production, 'path' => (runtime_base_path() ?: '') . '/',
        'name' => runtime_value('APP_SESSION_NAME', $production ? 'NORTHBRIDGESESSID' : session_name()),
        'savePath' => runtime_value('APP_SESSION_PATH')];
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $settings['name'])) throw new RuntimeException('Session name is invalid.');
    if ($production) {
        $url = runtime_value('APP_BASE_URL', '');
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || rtrim($parts['path'] ?? '', '/') !== (runtime_base_path() ?? '')) throw new RuntimeException('An exact HTTPS application URL is required.');
        if (in_array(strtolower($parts['host']), ['localhost', '127.0.0.1', '::1'], true)) throw new RuntimeException('Production requires its public application hostname.');
        $storage = is_string($settings['savePath']) ? realpath($settings['savePath']) : false;
        $root = realpath(dirname(__DIR__));
        if (!$storage || !is_dir($storage) || !is_writable($storage) || str_starts_with($storage, $root . '/')
            || preg_match('~^/(?:private/)?(?:tmp|var/tmp)(?:/|$)~D', $storage)) throw new RuntimeException('Private persistent session storage is required.');
        $settings['savePath'] = $storage;
    }
    return $settings;
}

function runtime_start_session(): void
{
    $settings = runtime_session_settings();
    if (session_status() === PHP_SESSION_ACTIVE) {
        $cookie = session_get_cookie_params();
        if (runtime_is_production() && (!(bool) ini_get('session.use_strict_mode') || !(bool) ini_get('session.cookie_secure')
            || !(bool) ini_get('session.cookie_httponly') || ini_get('session.cookie_samesite') !== 'Lax'
            || !(bool) ini_get('session.use_only_cookies') || (bool) ini_get('session.use_trans_sid')
            || $cookie['domain'] !== '' || $cookie['path'] !== $settings['path']
            || session_save_path() !== $settings['savePath'] || session_name() !== $settings['name'])) {
            throw new RuntimeException('A session was started before production security was configured.');
        }
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_name($settings['name']);
    if ($settings['savePath'] !== null && $settings['savePath'] !== '') session_save_path($settings['savePath']);
    session_set_cookie_params(['lifetime' => 0, 'path' => $settings['path'], 'domain' => '',
        'secure' => $settings['secure'], 'httponly' => true, 'samesite' => $settings['sameSite']]);
    if (!session_start()) throw new RuntimeException('Session storage is unavailable.');
}

/** No connection is made here; callers can validate configuration independently. */
function runtime_mysql_option(string $name): int
{
    $constant = (class_exists('Pdo\\Mysql') ? 'Pdo\\Mysql::' : 'PDO::MYSQL_') . $name;
    if (!defined($constant)) throw new RuntimeException('The PDO MySQL driver is required.');
    return constant($constant);
}

function runtime_database_configuration(): array
{
    runtime_assert_safe_environment();
    $production = runtime_is_production();
    $defaults = ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_NAME' => 'northbridge_university', 'DB_USER' => 'root', 'DB_PASS' => ''];
    $config = [];
    foreach ($defaults as $key => $default) {
        $config[$key] = runtime_value($key, $production ? null : $default);
        if ($config[$key] === null || ($production && trim($config[$key]) === '')) throw new RuntimeException('Required database configuration is missing.');
    }
    if (!ctype_digit($config['DB_PORT']) || (int) $config['DB_PORT'] < 1 || (int) $config['DB_PORT'] > 65535
        || !preg_match('/^[A-Za-z0-9_]+$/D', $config['DB_NAME']) || preg_match('/[;\x00-\x20]/', $config['DB_HOST'])) throw new RuntimeException('Database connection configuration is invalid.');
    if ($production && strtolower($config['DB_USER']) === 'root') throw new RuntimeException('A restricted production database account is required.');
    $target = runtime_value('NORTHBRIDGE_REHEARSAL_DB');
    if ($target !== null && $target !== '') {
        if (!in_array($config['DB_HOST'], ['127.0.0.1', 'localhost'], true) || !preg_match('/^northbridge_ow_rebuild_2026_[4-9][0-9]*$/D', $target)) throw new RuntimeException('Invalid local rehearsal database.');
        $config['DB_NAME'] = $target;
    }
    $config['options'] = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    // Serialization frame for SQL timestamps, distinct from the New York academic calendar.
    $zone=runtime_value('DB_SESSION_TIME_ZONE',$production?null:'SYSTEM');
    if(!is_string($zone)||$zone===''||$production&&$zone==='SYSTEM'||$zone!=='SYSTEM'&&!preg_match('/^(?:[+-](?:0[0-9]|1[0-3]):[0-5][0-9]|\+14:00)$/D',$zone))throw new RuntimeException('An explicit reviewed database serialization timezone is required.');
    $config['DB_SESSION_TIME_ZONE']=$zone;
    if($zone!=='SYSTEM')$config['options'][runtime_mysql_option('ATTR_INIT_COMMAND')]="SET SESSION time_zone = '$zone'";

    $ca = runtime_value('DB_SSL_CA', '');
    if ($production && $ca === '') throw new RuntimeException('Verified database TLS is required in production.');
    if ($ca !== '') {
        if (!is_file($ca) || !is_readable($ca)) throw new RuntimeException('Database trust certificate is unavailable.');
        $config['options'][runtime_mysql_option('ATTR_SSL_CA')] = $ca;
        $config['options'][runtime_mysql_option('ATTR_SSL_VERIFY_SERVER_CERT')] = true;
    }
    return $config;
}
