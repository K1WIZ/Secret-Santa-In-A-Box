<?php
require __DIR__ . '/../src/engagement.php';
date_default_timezone_set('America/New_York');
function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
$empty = ['wish_item1' => null, 'wish_item2' => '  ', 'wish_item3' => '', 'created_at' => '2026-11-26 12:00:00', 'last_sent_at' => null];
$due = strtotime('2026-11-29 12:00:00');
check(!wishlistFilled($empty), 'Whitespace is not a completed wishlist');
check(!reminderDue($empty, 0, $due), 'Disabled reminders never send');
check(!reminderDue($empty, 3, $due - 1), 'No send before first interval');
check(reminderDue($empty, 3, $due), 'First send is due at interval boundary');
foreach (['wish_item1', 'wish_item2', 'wish_item3'] as $field) {
    $filled = array_replace($empty, [$field => 'A book']);
    check(!reminderDue($filled, 3, $due), 'Any nonblank wish stops reminders');
}
$sent = array_replace($empty, ['last_sent_at' => '2026-11-29 13:00:00']);
check(!reminderDue($sent, 3, strtotime('2026-12-02 12:59:59')), 'Repeat waits for last successful send');
check(reminderDue($sent, 3, strtotime('2026-12-02 13:00:00')), 'Repeat sends at next interval');
check(reminderDue($empty, 1, strtotime('2026-12-20')), 'Missed cron runs remain eligible');
echo "Wishlist completion and reminder scheduling checks passed.\n";
