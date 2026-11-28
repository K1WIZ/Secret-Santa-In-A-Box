-- Playful reminder messages and successful-send history (safe to reapply).
CREATE TABLE IF NOT EXISTS reminder_messages (
    id INT PRIMARY KEY,
    message VARCHAR(500) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS reminder_message_history (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    pair_id INT NOT NULL,
    message_id INT NOT NULL,
    sent_at DATETIME NOT NULL,
    FOREIGN KEY (pair_id) REFERENCES secret_santa_pairs(id) ON DELETE CASCADE,
    FOREIGN KEY (message_id) REFERENCES reminder_messages(id),
    INDEX idx_reminder_message_pair (pair_id, message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO reminder_messages (id, message) VALUES
(1, 'Your wishlist is so empty, even the tumbleweeds brought their own gifts.'),
(2, 'Santa checked your list twice. Both times, it was blank.'),
(3, 'Your Secret Santa signed up to give gifts, not solve a festive escape room.'),
(4, 'The elves have made toys faster than you have made a wishlist.'),
(5, 'Even the Grinch had a list. Just saying.'),
(6, 'Your wishlist is currently giving strong invisible ink energy.'),
(7, 'Help your Secret Santa retire from the professional guessing business.'),
(8, 'Rudolph can guide a sleigh through fog, but even he cannot find your wishes.'),
(9, 'Your wishlist has fewer entries than a snowman has beach holidays.'),
(10, 'Santa sees you when you are sleeping. He also sees you avoiding this wishlist.'),
(11, 'The North Pole called. Your blank wishlist has been promoted to modern art.'),
(12, 'Your Secret Santa is one wild guess away from buying you novelty socks.'),
(13, 'Your wishlist is on a silent night streak. Time for a little noise.'),
(14, 'Somewhere, an elf is refreshing your wishlist and sighing into hot cocoa.'),
(15, 'You have wrapped up absolutely nothing on this wishlist. Impressive commitment.'),
(16, 'Your Secret Santa needs a hint, not a Christmas miracle.'),
(17, 'The gingerbread house has a shopping list. What is your excuse?'),
(18, 'Your wishlist is emptier than the cookie plate after Santa visits.'),
(19, 'Congratulations! Your blank wishlist has baffled the entire elf department.'),
(20, 'Deck the halls, not your wishlist with awkward silence.'),
(21, 'Your Secret Santa cannot gift-wrap a question mark. We checked.'),
(22, 'Even a lump of coal needs a little direction. Add a wish.'),
(23, 'Your wishlist is playing hide-and-seek, and the elves are losing patience.'),
(24, 'All we want for Christmas is three tiny clues about what you want.'),
(25, 'The reindeer finished their flight plan before you finished one wish.'),
(26, 'Your Secret Santa has enough mystery in their life without this blank page.'),
(27, 'You are currently the hardest person to shop for in a room full of elves.'),
(28, 'That wishlist will not fill itself. We already asked the Christmas magic department.'),
(29, 'Your Secret Santa is ready to sleigh. Your wishlist is still on snooze.'),
(30, 'Plot twist: the real Christmas miracle would be you adding a wish today.')
ON DUPLICATE KEY UPDATE id = VALUES(id);

