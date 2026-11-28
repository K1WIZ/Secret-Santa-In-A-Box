<?php
// Shared helpers for participant engagement. Callers load Composer first.
function wishlistFilled(array $participant): bool
{
    foreach (['wish_item1', 'wish_item2', 'wish_item3'] as $field) {
        if (trim((string)($participant[$field] ?? '')) !== '') {
            return true;
        }
    }
    return false;
}

function reminderDue(array $participant, int $days, int $now): bool
{
    if ($days <= 0 || wishlistFilled($participant)) {
        return false;
    }
    $since = strtotime($participant['last_sent_at'] ?? $participant['created_at']);
    return $since !== false && $now >= strtotime("+{$days} days", $since);
}

function reminderDays(PDO $pdo): int
{
    $value = $pdo->query("SELECT value FROM app_settings WHERE name = 'wishlist_reminder_days'")->fetchColumn();
    return $value === false ? 0 : (int)$value;
}

function engagementMail(array $config, array $participant, string $subject, string $text, string $anchor): void
{
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $smtp = $config['smtp'];
    $mail->isSMTP();
    $mail->Host = $smtp['host'];
    $mail->Port = $smtp['port'];
    $mail->Timeout = 30;
    $mail->SMTPAuth = !empty($smtp['username']);
    $mail->SMTPAutoTLS = $mail->SMTPAuth;
    $mail->SMTPSecure = $mail->SMTPAuth ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : '';
    $mail->Username = $smtp['username'];
    $mail->Password = $smtp['password'];
    $mail->setFrom($smtp['from_email'], $smtp['from_name']);
    $mail->addAddress($participant['email']);
    $mail->CharSet = 'UTF-8';
    $mail->Subject = $subject;
    // Never include the other participant's identity or private portal key.
    $url = $config['app']['base_url'] . '/wishes.php?key=' . rawurlencode($participant['wish_key']) . $anchor;
    $mail->Body = $text . "\n\nOpen your private portal: " . $url;
    $mail->send();
}
