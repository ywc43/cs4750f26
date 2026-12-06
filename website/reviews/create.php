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

if (!is_string($token) ||
    !isset($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403);
    exit('Invalid CSRF token.');
}

// Retrieve submitted review data
$marketId = filter_input(INPUT_POST, 'market_id', FILTER_VALIDATE_INT);
$rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
$comment = $_POST['comment'] ?? '';

// Validate market ID
if (!$marketId || $marketId < 1) {
    http_response_code(400);
    exit('Invalid market ID.');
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

// Insert the review into the database
try {
    $stmt = $pdo->prepare("
        INSERT INTO MarketReview
            (user_id, market_id, rating, comment, review_datetime)
        VALUES
            (:user_id, :market_id, :rating, :comment, NOW())
    ");

    $stmt->execute([
        'user_id' => $userId,
        'market_id' => $marketId,
        'rating' => $rating,
        'comment' => $comment
    ]);

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Unable to submit review.');
}

$_SESSION['market_review_notice'] = 'Thanks! Your review is now on this listing.';

// Redirect back to the market listing
header('Location: ../markets/detail.php?id=' . $marketId);
exit;