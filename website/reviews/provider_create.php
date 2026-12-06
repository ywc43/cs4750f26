<?php
require_once dirname(__DIR__) . '/user/auth.php';
startUserSession();

require dirname(__DIR__) . '/db.php';

$userId = requireLogin();

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

// Validate CSRF token
$token = $_POST['csrf_token'] ?? '';

if (!is_string($token)
    || !isset($_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403);
    exit('Invalid CSRF token.');
}

// Retrieve submitted form data
$providerId = filter_input(INPUT_POST, 'provider_id', FILTER_VALIDATE_INT);
$rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
$comment = $_POST['comment'] ?? '';

// Validate provider ID
if (!$providerId || $providerId < 1) {
    http_response_code(400);
    exit('Invalid provider ID.');
}

// Validate rating
if (!$rating || $rating < 1 || $rating > 5) {
    http_response_code(400);
    exit('Rating must be between 1 and 5.');
}

// Validate comment
if (!is_string($comment)) {
    http_response_code(400);
    exit('Invalid comment.');
}

$comment = trim($comment);

// Insert provider review into the database
try {
    $stmt = $pdo->prepare("
        INSERT INTO ProviderReview (
            user_id,
            provider_id,
            rating,
            comment,
            review_datetime
        )
        VALUES (
            :user_id,
            :provider_id,
            :rating,
            :comment,
            NOW()
        )
    ");

    $stmt->execute([
        'user_id' => $userId,
        'provider_id' => $providerId,
        'rating' => $rating,
        'comment' => $comment
    ]);

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Unable to submit provider review.');
}

$_SESSION['provider_review_notice'] = 'Thanks! Your provider review is now posted.';

// Redirect after successful review submission
header('Location: ../providers.php');
exit;