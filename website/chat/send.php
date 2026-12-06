<?php
require_once dirname(__DIR__) . '/user/auth.php';
startUserSession();
require dirname(__DIR__) . '/db.php';
$userId = requireLogin();




// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

// Validate CSRF token
$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    !isset($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    http_response_code(403);
    exit('Invalid CSRF token.');
}



// Retrieve submitted data
$recipientId = filter_input(
    INPUT_POST,
    'recipient_id',
    FILTER_VALIDATE_INT
);

$message = $_POST['message'] ?? '';

// Validate recipient ID
if (!$recipientId || $recipientId < 1) {
    http_response_code(400);
    exit('Invalid recipient.');
}

// Prevent users from messaging themselves
if ($recipientId === $userId) {
    http_response_code(400);
    exit('You cannot message yourself.');
}

// Validate message content
if (!is_string($message) || trim($message) === '') {
    http_response_code(400);
    exit('Message cannot be empty.');
}

$message = trim($message);

// Verify that the recipient exists
$stmt = $pdo->prepare("
    SELECT user_id
    FROM `User`
    WHERE user_id = :recipient_id
");

$stmt->execute([
    'recipient_id' => $recipientId
]);

if (!$stmt->fetch()) {
    http_response_code(404);
    exit('Recipient not found.');
}

// Insert message into the database
try {
    $stmt = $pdo->prepare("
        INSERT INTO ChatMessage (
            sender_id,
            recipient_id,
            message,
            message_datetime
        )
        VALUES (
            :sender_id,
            :recipient_id,
            :message,
            NOW()
        )
    ");

    $stmt->execute([
        'sender_id' => $userId,
        'recipient_id' => $recipientId,
        'message' => $message
    ]);

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Unable to send message.');
}


// Redirect back to the conversation
header('Location: index.php?recipient_id=' . $recipientId);
exit;