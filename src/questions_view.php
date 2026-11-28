<?php if (!isset($conversations, $me)) { http_response_code(403); exit; } ?>
<div class="section" id="questions">
    <div class="section-inner">
        <h2>Anonymous Questions</h2>
        <p>Ask your recipient about sizes, preferences, or gift ideas. Your name is hidden from them.
            Avoid details that reveal who you are. Each question can receive one reply.</p>
        <?php if ($questionMessage): ?><p role="status"><?php echo h($questionMessage); ?></p><?php endif; ?>
        <?php if ($questionError): ?><p role="alert"><?php echo h($questionError); ?></p><?php endif; ?>
        <?php if ($recipient): ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="ask_question">
            <label for="question">Ask your recipient a question</label>
            <textarea id="question" name="message" rows="3" maxlength="2000" required></textarea>
            <button type="submit">Send Anonymous Question</button>
        </form>
        <?php endif; ?>
        <?php foreach ($conversations as $conversation): ?>
            <?php $incoming = (int)$conversation['receiver_id'] === (int)$me['id']; ?>
            <h3><?php echo $incoming ? 'From your Secret Santa' : 'To your recipient'; ?></h3>
            <p><?php echo nl2br(h($conversation['question'])); ?></p>
            <?php if ($conversation['answer'] !== null): ?>
                <p><strong>Reply:</strong> <?php echo nl2br(h($conversation['answer'])); ?></p>
            <?php elseif ($incoming): ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="answer_question">
                    <input type="hidden" name="question_id" value="<?php echo h($conversation['id']); ?>">
                    <label for="answer-<?php echo h($conversation['id']); ?>">Your reply</label>
                    <textarea id="answer-<?php echo h($conversation['id']); ?>" name="message" rows="3" maxlength="2000" required></textarea>
                    <button type="submit">Send Reply</button>
                </form>
            <?php else: ?><p>Waiting for a reply.</p><?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>
