<?php
require_once dirname(__DIR__) . '/user/auth.php';
startUserSession();
require dirname(__DIR__) . '/db.php';
$userId = requireLogin(); 

// Generate CSRF token if one does not exist
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Retrieve all users except the current user
$stmt = $pdo->prepare("
    SELECT user_id, username
    FROM `User`
    WHERE user_id != :user_id
    ORDER BY username ASC
");

$stmt->execute([
    'user_id' => $userId
]);

$users = $stmt->fetchAll();

// Retrieve selected recipient from the URL
$recipientId = filter_input(
    INPUT_GET,
    'recipient_id',
    FILTER_VALIDATE_INT
);

$selectedUser = null;

// Find the selected recipient
foreach ($users as $user) {
    if ((int) $user['user_id'] === $recipientId) {
        $selectedUser = $user;
        break;
    }
}

// Reset invalid recipient selections
if ($selectedUser === null) {
    $recipientId = null;
}

// Initialize conversation history
$messages = [];

// Retrieve messages between the two users
if ($selectedUser !== null) {
    $stmt = $pdo->prepare("
        SELECT
            chat_message_id,
            sender_id,
            recipient_id,
            message,
            message_datetime
        FROM ChatMessage
        WHERE
            (sender_id = :sender1 AND recipient_id = :recipient1)
            OR
            (sender_id = :sender2 AND recipient_id = :recipient2)
        ORDER BY message_datetime ASC, chat_message_id ASC
    ");

    $stmt->execute([
        'sender1' => $userId,
        'recipient1' => $recipientId,
        'sender2' => $recipientId,
        'recipient2' => $userId
    ]);

    $messages = $stmt->fetchAll();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat - Compute Market</title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require dirname(__DIR__) . '/nav.php'; ?>
    </header>

    <main>
        <h2>Messages</h2>
        <p>Send private messages to other users.</p>

        <div class="chat-container">



            <aside class="chat-sidebar">
                <h3>Conversations</h3>

                <?php if (empty($users)): ?>
                    <p>No users available.</p>
                <?php else: ?>

                    <?php foreach ($users as $user): ?>

                        <a href="index.php?recipient_id=<?= (int) $user['user_id'] ?>"
                        class="chat-user <?= (int) $user['user_id'] === $recipientId ? 'active' : '' ?>">

                            <?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8') ?>

                        </a>

                    <?php endforeach; ?>

                <?php endif; ?>
            </aside>



            <section class="chat-main">

            <?php if ($selectedUser === null): ?>

                <p>Select a user to start a conversation.</p>

            <?php else: ?>

                <h3>
                    Chat with
                    <?= htmlspecialchars($selectedUser['username'], ENT_QUOTES, 'UTF-8') ?>
                </h3>

                <div class="chat-messages">

                    <?php if (empty($messages)): ?>

                        <p>No messages yet. Start a conversation!</p>

                    <?php else: ?>

                        <?php foreach ($messages as $message): ?>

                            <div class="chat-message <?= (int) $message['sender_id'] === $userId ? 'outgoing' : 'incoming' ?>">

                                <p>
                                    <?= htmlspecialchars($message['message'], ENT_QUOTES, 'UTF-8') ?>
                                </p>

                                <small>
                                    <?= htmlspecialchars($message['message_datetime'], ENT_QUOTES, 'UTF-8') ?>
                                </small>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>





                <form method="post" action="send.php" class="chat-form">

                    <input type="hidden" name="recipient_id"
                        value="<?= (int) $recipientId ?>">

                    <input type="hidden" name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                    <textarea name="message"
                            placeholder="Type a message..."
                            aria-label="Message"
                            rows="3"
                            required></textarea>

                    <button type="submit">Send</button>

                </form>








    <?php endif; ?>

</section>


        </div>
    </main>
</body>
</html>