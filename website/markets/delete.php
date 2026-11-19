<?php
session_start();
require dirname(__DIR__) . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!is_string($csrfToken) || !isset($_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    http_response_code(403);
    exit('Invalid form submission.');
}

$marketId = filter_var(
    $_POST['market_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
if ($marketId === false || $marketId === null) {
    http_response_code(400);
    exit('Invalid market ID.');
}

// Temporary shared demo identity; replace with the session user ID after login is added.
$demoUserId = 3;
$stmt = $pdo->prepare(
    'SELECT market_id FROM Market WHERE market_id = :market_id AND user_id = :user_id'
);
$stmt->execute([
    'market_id' => $marketId,
    'user_id' => $demoUserId,
]);
if (!$stmt->fetch()) {
    http_response_code(404);
    exit('Market not found or not deletable by the demo user.');
}

$referenceStmt = $pdo->prepare("
    SELECT
        EXISTS(SELECT 1 FROM `Order` WHERE market_id = :order_market_id) AS has_orders,
        EXISTS(SELECT 1 FROM MarketReview WHERE market_id = :review_market_id) AS has_reviews,
        EXISTS(SELECT 1 FROM MarketTag WHERE market_id = :tag_market_id) AS has_tags
");
$referenceStmt->execute([
    'order_market_id' => $marketId,
    'review_market_id' => $marketId,
    'tag_market_id' => $marketId,
]);
$references = $referenceStmt->fetch();

if ($references['has_orders'] || $references['has_reviews'] || $references['has_tags']) {
    http_response_code(409);
    exit('This listing has related orders, reviews, or tags and cannot be deleted.');
}

$deleteStmt = $pdo->prepare(
    'DELETE FROM Market WHERE market_id = :market_id AND user_id = :user_id'
);
$deleteStmt->execute([
    'market_id' => $marketId,
    'user_id' => $demoUserId,
]);

if ($deleteStmt->rowCount() !== 1) {
    http_response_code(404);
    exit('Market not found or no longer deletable.');
}

header('Location: index.php?deleted=1');
exit;
