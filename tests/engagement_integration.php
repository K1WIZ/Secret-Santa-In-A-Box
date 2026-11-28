<?php
// Destructive integration test: requires the disposable santa_test database.
require '/var/www/html/vendor/autoload.php';
$config = require '/var/www/html/config.php';
if (getenv('DB_NAME') !== 'santa_test') {
    throw new RuntimeException('This test requires the disposable santa_test database.');
}
$pdo = new PDO($config['db']['dsn'], $config['db']['user'], $config['db']['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sql = file_get_contents('/schema/init-db.sql');
$sql = preg_replace('/\b(CREATE DATABASE IF NOT EXISTS|USE) secret_santa\b/', '$1 santa_test', $sql);
$baseSchema = strstr($sql, '-- Apply once', true);
$pdo->exec($baseSchema);
// Verify the upgrade path from the old schema, then the fresh-install schema.
$pdo->exec(file_get_contents('/schema/migrations/002_engagement.sql'));
$pdo->exec($sql);
file_get_contents('http://mailhog:8025/api/v1/messages', false,
    stream_context_create(['http' => ['method' => 'DELETE']]));
function verify(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
}
function request(string $key, ?array $post = null, bool $admin = false): string {
    static $cookies = [];
    $path = $admin ? 'admin_secret_santa.php' : 'wishes.php';
    $headers = 'Cookie: ' . ($cookies[$key] ?? '') . "\r\n";
    $options = ['ignore_errors' => true, 'follow_location' => 0, 'header' => $headers];
    if ($post !== null) {
        $options['method'] = 'POST';
        $options['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $options['content'] = http_build_query($post);
    }
    $body = file_get_contents('http://localhost/' . $path . '?key=' . rawurlencode($key), false,
        stream_context_create(['http' => $options]));
    foreach ($http_response_header as $header) {
        if (preg_match('/^Set-Cookie: ([^;]+)/i', $header, $match)) { $cookies[$key] = $match[1]; }
    }
    return (string)$body;
}
function token(string $key, bool $admin = false): string {
    $body = request($key, null, $admin);
    if (!preg_match('/name="csrf_token" value="([^"]+)"/', $body, $match)) {
        throw new RuntimeException('No CSRF token in response: ' . $body);
    }
    return $match[1];
}
function runReminders(string $environment = ''): int {
    exec($environment . ' php /var/www/html/wishlist_reminders.php 2>&1', $output, $code);
    return $code;
}
$year = (int)date('Y');
$pdo->exec('DELETE FROM secret_santa_pairs; DELETE FROM participants; DELETE FROM app_settings');
$insert = $pdo->prepare('INSERT INTO participants (id, first_name, last_name, email, family_unit, wish_key) VALUES (?, ?, ?, ?, ?, ?)');
foreach ([1 => 'giver-private', 2 => 'recipient-private', 3 => 'outsider-private', 4 => 'unassigned-private'] as $id => $key) {
    $insert->execute([$id, 'Person' . $id, 'Test', "person$id@example.test", $id, $key]);
}
$pdo->exec("INSERT INTO secret_santa_pairs (id, year, giver_id, receiver_id, created_at) VALUES
    (1, $year, 1, 2, DATE_SUB(NOW(), INTERVAL 8 DAY)),
    (2, $year, 2, 3, DATE_SUB(NOW(), INTERVAL 8 DAY)),
    (3, $year, 3, 1, DATE_SUB(NOW(), INTERVAL 8 DAY))");
$adminToken = token('integration-test', true);
request('integration-test', ['csrf_token' => $adminToken, 'action' => 'save_reminders', 'reminder_days' => '3'], true);
verify($pdo->query('SELECT value FROM app_settings')->fetchColumn() === '3', 'Admin saves reminder interval');
request('integration-test', ['csrf_token' => $adminToken, 'action' => 'save_reminders', 'reminder_days' => '-1'], true);
verify($pdo->query('SELECT value FROM app_settings')->fetchColumn() === '3', 'Invalid interval rejected');
$giverToken = token('giver-private');
$recipientToken = token('recipient-private');
$outsiderToken = token('outsider-private');
request('giver-private', ['action' => 'ask_question', 'message' => 'Bad CSRF']);
verify((int)$pdo->query('SELECT COUNT(*) FROM anonymous_questions')->fetchColumn() === 0, 'CSRF required for questions');
request('giver-private', ['csrf_token' => $giverToken, 'action' => 'ask_question', 'message' => '<script>test</script> What size?']);
$q = (int)$pdo->query('SELECT id FROM anonymous_questions LIMIT 1')->fetchColumn();
verify($q > 0, 'Giver can ask assigned recipient');
verify($pdo->query('SELECT wish_item1 FROM participants WHERE id = 1')->fetchColumn() === null, 'Question submission leaves wishlist untouched');
$recipientPage = request('recipient-private');
verify(str_contains($recipientPage, '&lt;script&gt;test&lt;/script&gt;') && !str_contains($recipientPage, 'giver-private') && !str_contains($recipientPage, 'Person1'), 'Recipient sees escaped question without giver identity or key');
verify(!str_contains(request('outsider-private'), 'What size?'), 'Other participants cannot read conversation');
request('outsider-private', ['csrf_token' => $outsiderToken, 'action' => 'answer_question', 'question_id' => $q, 'message' => 'Forged']);
verify($pdo->query("SELECT answer FROM anonymous_questions WHERE id = $q")->fetchColumn() === null, 'Other participants cannot reply');
request('recipient-private', ['csrf_token' => $recipientToken, 'action' => 'answer_question', 'question_id' => $q, 'message' => 'Medium please']);
verify(str_contains(request('giver-private'), 'Medium please'), 'Giver receives recipient reply');
request('recipient-private', ['csrf_token' => $recipientToken, 'action' => 'answer_question', 'question_id' => $q, 'message' => 'Overwrite']);
verify($pdo->query("SELECT answer FROM anonymous_questions WHERE id = $q")->fetchColumn() === 'Medium please', 'Answered questions cannot be overwritten');
request('giver-private', ['csrf_token' => $giverToken, 'action' => 'ask_question', 'message' => 'Too soon']);
verify((int)$pdo->query('SELECT COUNT(*) FROM anonymous_questions')->fetchColumn() === 1, 'Questions are rate limited');
$pdo->exec("UPDATE participants SET is_active = 0 WHERE id = 1; UPDATE participants SET wish_item2 = 'Book' WHERE id = 3");
verify(runReminders() === 0, 'Reminder job succeeds');
verify((int)$pdo->query('SELECT COUNT(*) FROM wishlist_reminders')->fetchColumn() === 1, 'Only assigned IN recipients with empty wishlists reminded');
verify((int)$pdo->query('SELECT pair_id FROM wishlist_reminders')->fetchColumn() === 1, 'Reminder belongs to correct recipient assignment');
$before = json_decode(file_get_contents('http://mailhog:8025/api/v2/messages'), true)['total'];
verify(runReminders() === 0 && json_decode(file_get_contents('http://mailhog:8025/api/v2/messages'), true)['total'] === $before, 'Immediate rerun does not send again');
$pdo->exec('UPDATE wishlist_reminders SET last_sent_at = DATE_SUB(NOW(), INTERVAL 4 DAY)');
verify(runReminders('SMTP_HOST=127.0.0.1 SMTP_PORT=1') === 1, 'SMTP failures return failure status');
verify(strtotime($pdo->query('SELECT last_sent_at FROM wishlist_reminders')->fetchColumn()) < time() - 86400, 'Failed SMTP does not advance reminder timestamp');
request('recipient-private', ['csrf_token' => $recipientToken, 'wish_item1' => 'A puzzle']);
verify(runReminders() === 0, 'Completing wishlist stops further reminders');
$messages = json_decode(file_get_contents('http://mailhog:8025/api/v2/messages'), true);
verify($messages['total'] >= 4, 'Question, reply, reminder and wishlist notifications delivered through SMTP');
$questionEmails = array_filter($messages['items'], static fn($m) => str_contains($m['Content']['Headers']['Subject'][0] ?? '', 'anonymous conversation'));
verify(count($questionEmails) === 2, 'Exactly one question and one reply notification');
foreach ($questionEmails as $message) {
    $to = $message['To'][0]['Mailbox'];
    $body = $message['Content']['Body'];
    verify(!str_contains($body, $to === 'person2' ? 'giver-private' : 'recipient-private'), 'Notification never shares other participant portal key');
}
$pdo->exec('DELETE FROM secret_santa_pairs WHERE id = 1');
verify((int)$pdo->query('SELECT COUNT(*) FROM anonymous_questions')->fetchColumn() === 0 && (int)$pdo->query('SELECT COUNT(*) FROM wishlist_reminders')->fetchColumn() === 0, 'Deleting assignment removes questions and reminder history');
echo "All engagement integration checks passed.\n";
