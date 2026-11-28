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

function nextReminderMessage(PDO $pdo, int $pairId): array
{
    // Least-used messages form a shuffled cycle. Exclude the last successful
    // message as well, so a new cycle cannot start with an immediate repeat.
    $stmt = $pdo->prepare('SELECT m.id, m.message
        FROM reminder_messages m
        LEFT JOIN reminder_message_history h ON h.message_id = m.id AND h.pair_id = ?
        WHERE m.id <> COALESCE((SELECT message_id FROM reminder_message_history
            WHERE pair_id = ? ORDER BY id DESC LIMIT 1), 0)
        GROUP BY m.id, m.message
        ORDER BY COUNT(h.id), RAND() LIMIT 1');
    $stmt->execute([$pairId, $pairId]);
    $message = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($message === false) {
        throw new RuntimeException('No reminder message available; apply migration 003_reminder_messages.sql.');
    }
    return $message;
}

function engagementMail(array $config, array $participant, string $subject, string $text, string $anchor, ?string $reminderMessage = null): void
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
    $url = rtrim($config['app']['base_url'], '/') . '/wishes.php?key=' . rawurlencode($participant['wish_key']) . $anchor;
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $title = $escape($subject);
    $message = nl2br($escape($text));
    $portalUrl = $escape($url);
    $isReminder = $anchor === '#mine';
    $heading = $isReminder ? '🎁 Share Your Christmas Wishes 🎁' : '💌 A Secret Santa Message 💌';
    $button = $isReminder ? 'Enter My Wishes' : 'Open My Conversation';
    $reminderHeading = $isReminder && $reminderMessage !== null
        ? '<h2 style="font-size:22px;line-height:1.4;color:#b30000;margin:0 0 24px;">' . $escape($reminderMessage) . '</h2>'
        : '';
    $mail->isHTML(true);
    $mail->Body = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$title}</title>
</head>
<body style="margin:0;padding:0;background:#0b1b33;font-family:Arial,Helvetica,sans-serif;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#0b1b33;">
    <tr><td align="center" style="padding:24px 12px;">
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;">
        <tr><td align="center" bgcolor="#006600" style="background-color:#006600;background-image:linear-gradient(135deg,#b30000,#006600);border-radius:12px;padding:28px 20px;color:#ffffff;">
          <h1 style="font-size:28px;line-height:1.3;margin:0 0 12px;color:#ffffff;">🎄 Secret Santa 🎄</h1>
          <p style="font-size:18px;line-height:1.5;margin:0 0 22px;color:#ffffff;">{$heading}</p>
          <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#ffffff;border-radius:10px;">
            <tr><td align="center" style="padding:28px 20px;">
              <p style="font-size:16px;line-height:1.6;color:#333333;margin:0 0 24px;">{$message}</p>
              {$reminderHeading}
              <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                <tr><td align="center" bgcolor="#b30000" style="background:#b30000;border-radius:6px;">
                  <a href="{$portalUrl}" style="display:inline-block;border:1px solid #b30000;border-radius:6px;padding:14px 22px;font-size:16px;font-weight:bold;text-decoration:none;color:#ffffff;">{$button}</a>
                </td></tr>
              </table>
              <p style="font-size:13px;line-height:1.6;color:#666666;margin:22px 0 0;">A little holiday magic starts with you. Happy gifting! 🎁</p>
              <p style="font-size:12px;line-height:1.6;color:#666666;margin:16px 0 0;">Button not working? <a href="{$portalUrl}" style="color:#006600;text-decoration:underline;">Open your private portal</a>.</p>
            </td></tr>
          </table>
          <p style="font-size:12px;line-height:1.6;color:#ffffff;margin:18px 0 0;">Keep this link private — it opens your personal Secret Santa portal.</p>
        </td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
    $mail->AltBody = $text . ($isReminder && $reminderMessage !== null ? "\n\n" . $reminderMessage : '')
        . "\n\n{$button}: " . $url;
    $mail->send();
}
