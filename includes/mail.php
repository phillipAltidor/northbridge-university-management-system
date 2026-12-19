<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
require_once __DIR__ . '/environment.php';

function portal_mailer(): PHPMailer
{
    runtime_assert_safe_environment();
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) throw new RuntimeException('Email dependencies are not installed.');
    require_once $autoload;
    if (getenv('NORTHBRIDGE_INTEGRATED_147_FIXTURES') === '1') {
        require_once __DIR__.'/account/PreviewMailbox.php';
        $pdo=$GLOBALS['pdo']??null;
        if(!$pdo instanceof PDO)throw new RuntimeException('The isolated mail target could not be verified.');
        $directory=\Northbridge\Account\PreviewMailbox::directory($pdo);
        if($directory===null)throw new RuntimeException('Private test delivery is not configured.');
        return new \Northbridge\Account\PreviewMailbox($pdo,$directory);
    }
    reset_demo_recipient();
    foreach (['MAIL_HOST', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_FROM_ADDRESS'] as $key) {
        if (trim(runtime_value($key, '')) === '') throw new RuntimeException('Email configuration is incomplete.');
    }
    $encryption = runtime_value('MAIL_ENCRYPTION', 'ssl');
    if (!in_array($encryption, ['ssl', 'tls'], true)) throw new RuntimeException('Encrypted SMTP is required.');
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = runtime_value('MAIL_HOST', '');
    $mail->Port = (int) runtime_value('MAIL_PORT', '465');
    $mail->SMTPAuth = true;
    $mail->Username = runtime_value('MAIL_USERNAME', '');
    $mail->Password = runtime_value('MAIL_PASSWORD', '');
    $mail->SMTPSecure = $encryption === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->SMTPDebug = 0;
    $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom(runtime_value('MAIL_FROM_ADDRESS', ''), runtime_value('MAIL_FROM_NAME', 'Northbridge University'));
    return $mail;
}

function reset_demo_recipient(): string
{
    runtime_assert_safe_environment();
    if(getenv('NORTHBRIDGE_INTEGRATED_147_FIXTURES')==='1')return '';
    $recipient = trim(runtime_value('MAIL_DEMO_RECIPIENT', ''));
    if ($recipient === '') return '';
    if (!in_array(runtime_value('APP_ENV', ''), ['local', 'demo'], true)) {
        throw new RuntimeException('Demo email routing is not allowed in this environment.');
    }
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Demo email recipient is invalid.');
    }
    return $recipient;
}

function reset_email(string $recipient, ?string $code = null): PHPMailer
{
    $mail = portal_mailer();
    $demoRecipient = reset_demo_recipient();
    $mail->addAddress($demoRecipient !== '' ? $demoRecipient : $recipient);
    if ($code !== null) {
        $mail->Subject = 'Northbridge University password reset code';
        $mail->Body = "Your password reset code is: $code\n\nThis code expires in 10 minutes and can be used once.\nIf you did not request a reset, ignore this email. Do not share this code.\n\nNorthbridge University";
    } else {
        $mail->Subject = 'Your Northbridge University password was changed';
        $mail->Body = "Your Northbridge University password was changed. Existing account access restrictions still apply.\n\nIf you did not make this change, contact your administrator immediately.\n\nNorthbridge University";
    }
    if ($demoRecipient !== '') {
        $mail->Subject = '[DEMO] ' . $mail->Subject;
        $mail->Body = "DEMO EMAIL: requested account $recipient\nDelivery redirected to the demo inbox.\n\n" . $mail->Body;
    }
    return $mail;
}

function send_reset_code(string $recipient, string $code): void
{
    reset_email($recipient, $code)->send();
}

function send_password_changed_notice(string $recipient): void
{
    reset_email($recipient)->send();
}

/** Build a queued high-importance notice; the worker alone decides when to send. */
function notification_email(array $row): PHPMailer
{
    if(!is_string($row['notification_ID']??null)||!preg_match('/^[a-f0-9]{32}$/D',$row['notification_ID']))throw new RuntimeException('Invalid notification identity.');
    $mail=portal_mailer();$mail->addAddress($row['recipient']);$mail->Subject=$row['subject'];$mail->Body=$row['body_Text'];
    $mail->Priority=1;$mail->addCustomHeader('Importance','high');$mail->addCustomHeader('X-MSMail-Priority','High');
    $from=$mail->From;if(!filter_var($from,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Configured sender is invalid.');$domain=substr(strrchr($from,'@'),1);
    $mail->MessageID='<nb-'.$row['notification_ID'].'@'.$domain.'>';return$mail;
}
