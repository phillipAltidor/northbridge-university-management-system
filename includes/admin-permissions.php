<?php
declare(strict_types=1);
require_once __DIR__.'/account/Access.php';

/** Stored authorization is read afresh; client input and session level claims are ignored. */
function admin_security_level(PDO $pdo, int $adminID, bool $lock = false): ?string
{
    if ($adminID < 1 || !\Northbridge\Account\Access::permitted($pdo,$adminID,$lock)) return null;
    $stmt = $pdo->prepare(
        "SELECT a.security_Level FROM Admin a
         JOIN User u ON u.user_ID=a.admin_ID JOIN Login l ON l.user_ID=a.admin_ID
         WHERE a.admin_ID=? AND u.user_Type='Admin' AND l.user_Type='Admin'"
        . ($lock ? ' FOR SHARE' : '')
    );
    $stmt->execute([$adminID]);
    $level = $stmt->fetchColumn();
    return in_array($level, ['Write', 'Read-Only'], true) ? $level : null;
}

function admin_can_write(PDO $pdo, int $adminID, bool $lock = false): bool
{
    return admin_security_level($pdo, $adminID, $lock) === 'Write';
}
