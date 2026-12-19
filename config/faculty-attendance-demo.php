<?php
declare(strict_types=1);

$directory = runtime_value('NORTHBRIDGE_CLASS_ATTENDANCE_DIR');
if (runtime_value('APP_ENV', 'local') !== 'local' || !$directory) {
    return null;
}

$storage = realpath($directory);
$webRoot = realpath(dirname(__DIR__));
if (!$storage || $storage === $webRoot || str_starts_with($storage, $webRoot . DIRECTORY_SEPARATOR)) {
    return null;
}

$manifest = $storage . '/attendance-manifest.json';
if (!is_readable($manifest)) {
    return null;
}

$metadata = json_decode(file_get_contents($manifest), true);
$digest = $metadata['archiveSHA256'] ?? '';
if (!is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D', $digest)) {
    return null;
}

return [
    'path' => $storage . '/fall-attendance.sqlite',
    'sha256' => $digest,
    'corrections' => $storage . '/fall-corrections.sqlite',
];
