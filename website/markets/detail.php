<?php
require dirname(__DIR__) . '/user/auth.php';
startUserSession();
require dirname(__DIR__) . '/db.php';

$marketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($marketId === false || $marketId === null || $marketId < 1) {
    http_response_code(400);
    exit('Invalid market ID.');
}

$stmt = $pdo->prepare("
    SELECT
        m.name,
        m.description,
        m.resource_type,
        m.quantity,
        m.rental_duration,
        m.creation_date,
        m.expiration_date,
        m.user_id,
        c.name AS category_name,
        p.provider_name,
        u.username AS seller_name
    FROM Market AS m
    JOIN Category AS c ON c.category_id = m.category_id
    JOIN Provider AS p ON p.provider_id = m.provider_id
    JOIN `User` AS u ON u.user_id = m.user_id
    WHERE m.market_id = :market_id
");
$stmt->execute(['market_id' => $marketId]);
$market = $stmt->fetch();

if (!$market) {
    http_response_code(404);
    exit('Market not found.');
}

$tagStmt = $pdo->prepare("
    SELECT t.tag_name
    FROM MarketTag AS mt
    JOIN Tag AS t ON t.tag_id = mt.tag_id
    WHERE mt.market_id = :market_id
    ORDER BY t.tag_name
");
$tagStmt->execute(['market_id' => $marketId]);
$marketTags = $tagStmt->fetchAll(PDO::FETCH_COLUMN);

// Retrieve reviews for the current market listing
$reviewStmt = $pdo->prepare("
    SELECT
        r.rating,
        r.comment,
        r.review_datetime,
        u.username
    FROM MarketReview AS r
    JOIN `User` AS u ON r.user_id = u.user_id
    WHERE r.market_id = :market_id
    ORDER BY r.review_datetime DESC
");

$reviewStmt->execute(['market_id' => $marketId]);
$reviews = $reviewStmt->fetchAll();

// Calculate average rating and total number of reviews
$ratingStmt = $pdo->prepare("
    SELECT
        AVG(rating) AS average_rating,
        COUNT(*) AS total_reviews
    FROM MarketReview
    WHERE market_id = :market_id
");

$ratingStmt->execute(['market_id' => $marketId]);
$ratingSummary = $ratingStmt->fetch();



$canManage = isset($_SESSION['user_id'])
    && (int) $_SESSION['user_id'] === (int) $market['user_id'];

// Generate CSRF token for logged-in users
// so that every logged-in user can receive a CSRF token, allowing them to securely submit reviews;
// previously, it was only the listing owner 
if (isset($_SESSION['user_id']) && !isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// if ($canManage && !isset($_SESSION['csrf_token'])) {
//     $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
// }

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($market['name'], ENT_QUOTES, 'UTF-8') ?> - Compute Market</title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require dirname(__DIR__) . '/nav.php'; ?>
    </header>

    <main>
        <h2><?= htmlspecialchars($market['name'], ENT_QUOTES, 'UTF-8') ?></h2>
        <dl>
            <dt>Description</dt>
            <dd><?= htmlspecialchars($market['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></dd>

            <dt>Category</dt>
            <dd><?= htmlspecialchars($market['category_name'], ENT_QUOTES, 'UTF-8') ?></dd>

            <dt>Resource type</dt>
            <dd><?= htmlspecialchars($market['resource_type'], ENT_QUOTES, 'UTF-8') ?></dd>

            <dt>Quantity</dt>
            <dd><?= (int) $market['quantity'] ?></dd>

            <dt>Rental duration (hours)</dt>
            <dd><?= (int) $market['rental_duration'] ?></dd>

            <dt>Provider</dt>
            <dd><?= htmlspecialchars($market['provider_name'], ENT_QUOTES, 'UTF-8') ?></dd>

            <dt>Tags</dt>
            <dd>
                <?php if ($marketTags): ?>
                    <?= htmlspecialchars(implode(', ', $marketTags), ENT_QUOTES, 'UTF-8') ?>
                <?php else: ?>
                    No tags
                <?php endif; ?>
            </dd>

            <dt>Seller</dt>
            <dd>
                <a href="../user/public_profile.php?id=<?= (int) $market['user_id'] ?>">
                    <?= htmlspecialchars($market['seller_name'], ENT_QUOTES, 'UTF-8') ?>
                </a>
            </dd>

            <dt>Created</dt>
            <dd><?= htmlspecialchars($market['creation_date'], ENT_QUOTES, 'UTF-8') ?></dd>

            <dt>Expires</dt>
            <dd><?= htmlspecialchars($market['expiration_date'], ENT_QUOTES, 'UTF-8') ?></dd>    
        </dl>


        <?php if (isset($_SESSION['user_id']) && !$canManage): ?>
            <p>
                <a class="button-link"
                href="../chat/index.php?recipient_id=<?= (int) $market['user_id'] ?>">
                    Message Seller
                </a>
            </p>
        <?php endif; ?>




         <p><a class="button-link" href="trade.php?id=<?= (int) $marketId ?>">Trade</a></p>
        <?php if ($canManage): ?>
            <p><a class="button-link" href="edit.php?id=<?= (int) $marketId ?>">Edit this listing</a></p>
            <form method="post" action="delete.php" onsubmit="return confirm('Delete this listing?');">
                <input type="hidden" name="market_id" value="<?= (int) $marketId ?>">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                >
                <button type="submit">Delete this listing</button>
            </form>
        <?php endif; ?>
        <!-- <p><a class="button-link" href="index.php">Back to markets</a></p> -->
    



        <hr>


        <h2>Market Reviews</h2>


        <?php if ($ratingSummary['total_reviews'] > 0): ?>
            <p>
                <strong>Average Rating:</strong>
                <?= number_format((float) $ratingSummary['average_rating'], 2) ?>/5
            </p>
            <p>
                Total Reviews: <?= (int) $ratingSummary['total_reviews'] ?>
            </p>
        <?php else: ?>
            <p>This listing has not been rated yet.</p>
        <?php endif; ?>






        <?php if (empty($reviews)): ?>
            <p>No reviews yet.</p>
        <?php else: ?>
            <?php foreach ($reviews as $review): ?>
                <div class="review">
                    <p>
                        <strong>
                            <?= htmlspecialchars($review['username'], ENT_QUOTES, 'UTF-8') ?>
                        </strong>
                    </p>
                    <p>Rating: <?= (int) $review['rating'] ?>/5</p>
                    <p>
                        <?= htmlspecialchars($review['comment'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                    </p>
                    <p>
                        <?= htmlspecialchars($review['review_datetime'], ENT_QUOTES, 'UTF-8') ?>
                    </p>
                </div>
                <hr>
            <?php endforeach; ?>
        <?php endif; ?>




        <h2>Write a Review</h2>

        <?php if (isset($_SESSION['user_id'])): ?>
            <form method="post" action="../reviews/create.php">
                <input type="hidden" name="market_id"
                    value="<?= (int) $marketId ?>">
                <input type="hidden" name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <label for="rating">Rating:</label>
                <select name="rating" id="rating" required>
                    <option value="5">5 - Excellent</option>
                    <option value="4">4 - Good</option>
                    <option value="3">3 - Average</option>
                    <option value="2">2 - Poor</option>
                    <option value="1">1 - Terrible</option>
                </select>

                <label for="comment">Comment:</label>
                <textarea name="comment" id="comment" rows="4"></textarea>

                <button type="submit">Submit Review</button>
            </form>
        <?php else: ?>
            <p><a href="../user/login.php">Log in</a> to write a review.</p>
        <?php endif; ?>
        <p><a class="button-link" href="index.php">Back to markets</a></p>
    
    
    </main>
</body>
</html>
