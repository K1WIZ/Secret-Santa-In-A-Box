<?php
// Included after authentication and CSRF validation in wishes.php.
if (!isset($me, $pdo, $year)) {
    http_response_code(403);
    exit;
}
$questionMessage = $_SESSION['question_message'] ?? '';
unset($_SESSION['question_message']);
$questionError = '';
$questionAction = $_POST['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($questionAction, ['ask_question', 'answer_question'], true)) {
    $text = trim((string)($_POST['message'] ?? ''));
    if ($text === '' || mb_strlen($text) > 2000) {
        $questionError = 'Please enter a message between 1 and 2,000 characters.';
    } else {
        try {
            $pdo->beginTransaction();
            if ($questionAction === 'ask_question') {
                // Resolve the recipient server-side, never from a submitted participant ID.
                $lookup = $pdo->prepare('SELECT pairs.id AS pair_id, p.email, p.wish_key
                    FROM secret_santa_pairs pairs JOIN participants p ON p.id = pairs.receiver_id
                    WHERE pairs.year = ? AND pairs.giver_id = ? FOR UPDATE');
                $lookup->execute([$year, $me['id']]);
                $destination = $lookup->fetch();
                if (!$destination) {
                    throw new RuntimeException('No current assignment was found.');
                }
                $recent = $pdo->prepare('SELECT COUNT(*) FROM anonymous_questions WHERE pair_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)');
                $recent->execute([$destination['pair_id']]);
                if ((int)$recent->fetchColumn() > 0) {
                    throw new RuntimeException('Please wait a minute before asking another question.');
                }
                $insert = $pdo->prepare('INSERT INTO anonymous_questions (pair_id, question) VALUES (?, ?)');
                $insert->execute([$destination['pair_id'], $text]);
                $notice = 'Your Secret Santa has asked an anonymous question. Open your portal to read and reply.';
            } else {
                $lookup = $pdo->prepare('SELECT q.id, q.answer, p.email, p.wish_key
                    FROM anonymous_questions q JOIN secret_santa_pairs pairs ON pairs.id = q.pair_id
                    JOIN participants p ON p.id = pairs.giver_id
                    WHERE q.id = ? AND pairs.year = ? AND pairs.receiver_id = ? FOR UPDATE');
                $lookup->execute([(int)($_POST['question_id'] ?? 0), $year, $me['id']]);
                $destination = $lookup->fetch();
                if (!$destination || $destination['answer'] !== null) {
                    throw new RuntimeException('This question is unavailable or has already been answered.');
                }
                $update = $pdo->prepare('UPDATE anonymous_questions SET answer = ?, answered_at = NOW() WHERE id = ?');
                $update->execute([$text, $destination['id']]);
                $notice = 'Your recipient has answered your anonymous question. Open your portal to read the reply.';
            }
            $pdo->commit();
            $_SESSION['question_message'] = 'Your message has been saved.';
            try {
                engagementMail($config, $destination, 'Secret Santa: new anonymous conversation update', $notice, '#questions');
                $_SESSION['question_message'] .= ' An email notification has been sent.';
            } catch (Throwable $e) {
                error_log('Anonymous question notification failed: ' . $e->getMessage());
                $_SESSION['question_message'] .= ' Email notification failed; the message is available in the portal.';
            }
            header('Location: wishes.php?key=' . rawurlencode($key) . '#questions', true, 303);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $questionError = $e instanceof RuntimeException && !$e instanceof PDOException
                ? $e->getMessage() : 'Unable to save your message. Please try again.';
            error_log('Anonymous question save: ' . $e->getMessage());
        }
    }
}
// Select only conversations in which the authenticated participant has a role.
$questions = $pdo->prepare('SELECT q.*, pairs.giver_id, pairs.receiver_id
    FROM anonymous_questions q JOIN secret_santa_pairs pairs ON pairs.id = q.pair_id
    WHERE pairs.year = ? AND (pairs.giver_id = ? OR pairs.receiver_id = ?)
    ORDER BY q.created_at, q.id');
$questions->execute([$year, $me['id'], $me['id']]);
$conversations = $questions->fetchAll();
