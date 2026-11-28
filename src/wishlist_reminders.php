<?php
// Run daily from cron. This command never generates or changes assignments.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/engagement.php';
$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['app']['timezone']);
$pdo = new PDO($config['db']['dsn'], $config['db']['user'], $config['db']['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
// A database lock prevents concurrent cron runs sending duplicate reminders.
if ((int)$pdo->query("SELECT GET_LOCK('santa_wishlist_reminders', 0)")->fetchColumn() !== 1) {
    exit("Another reminder run is active.\n");
}
$failed = false;
try {
    $days = reminderDays($pdo);
    if ($days === 0) {
        exit("Wishlist reminders are disabled.\n");
    }
    $stmt = $pdo->prepare('SELECT p.*, pairs.id AS pair_id, pairs.created_at, r.last_sent_at
        FROM secret_santa_pairs pairs
        JOIN participants p ON p.id = pairs.receiver_id
        LEFT JOIN wishlist_reminders r ON r.pair_id = pairs.id
        WHERE pairs.year = :year AND p.is_active = 1');
    $stmt->execute([':year' => (int)date('Y')]);
    foreach ($stmt->fetchAll() as $participant) {
        if (!reminderDue($participant, $days, time()) || empty($participant['wish_key'])) {
            continue;
        }
        try {
            $message = nextReminderMessage($pdo, (int)$participant['pair_id']);
            engagementMail($config, $participant, 'A little Secret Santa wishlist reminder',
                'Your Secret Santa is waiting for inspiration! Add at least one wish to complete your wishlist and stop these reminders.', '#mine', $message['message']);
            // Only advance the rotation after delivery succeeds. Save both
            // records together so the message history and schedule stay aligned.
            $pdo->beginTransaction();
            $sentAt = date('Y-m-d H:i:s');
            $save = $pdo->prepare('INSERT INTO wishlist_reminders (pair_id, last_sent_at) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE last_sent_at = VALUES(last_sent_at)');
            $save->execute([$participant['pair_id'], $sentAt]);
            $history = $pdo->prepare('INSERT INTO reminder_message_history (pair_id, message_id, sent_at) VALUES (?, ?, ?)');
            $history->execute([$participant['pair_id'], $message['id'], $sentAt]);
            $pdo->commit();
            echo "Reminder sent for assignment {$participant['pair_id']}.\n";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $failed = true;
            error_log('Wishlist reminder failed for assignment ' . $participant['pair_id'] . ': ' . $e->getMessage());
        }
    }
} finally {
    $pdo->query("SELECT RELEASE_LOCK('santa_wishlist_reminders')");
}
exit($failed ? 1 : 0);
