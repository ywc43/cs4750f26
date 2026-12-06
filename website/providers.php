<?php
require_once __DIR__ . '/user/auth.php';
startUserSession();

require __DIR__ . '/db.php';

$reviewNotice = $_SESSION['provider_review_notice'] ?? '';
unset($_SESSION['provider_review_notice']);

// Generate CSRF token for logged-in users
if (isset($_SESSION['user_id']) && !isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Retrieve all providers
$stmt = $pdo->query("
    SELECT provider_id, provider_name
    FROM Provider
    ORDER BY provider_name ASC
");

$providers = $stmt->fetchAll();

// Retrieve all provider reviews
$reviewStmt = $pdo->query("
    SELECT
        r.provider_id,
        r.rating,
        r.comment,
        r.review_datetime,
        u.username
    FROM ProviderReview AS r
    JOIN `User` AS u ON r.user_id = u.user_id
    ORDER BY r.review_datetime DESC
");

$reviews = $reviewStmt->fetchAll();

// Group reviews by provider ID
$reviewsByProvider = [];

foreach ($reviews as $review) {
    $reviewsByProvider[$review['provider_id']][] = $review;
}

// Calculate average rating and review count for each provider
$ratingStmt = $pdo->query("
    SELECT
        provider_id,
        AVG(rating) AS average_rating,
        COUNT(*) AS total_reviews
    FROM ProviderReview
    GROUP BY provider_id
");

$ratingSummaries = $ratingStmt->fetchAll();

// Organize rating summaries by provider ID
$ratingsByProvider = [];

foreach ($ratingSummaries as $summary) {
    $ratingsByProvider[$summary['provider_id']] = $summary;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Providers - Compute Market</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require __DIR__ . '/nav.php'; ?>
    </header>

    <main>
        <h2>Providers</h2>
        <p>Explore computing resource providers.</p>
        <?php if ($reviewNotice !== ''): ?>
            <p class="alert alert-success" role="status"><?= htmlspecialchars($reviewNotice, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <?php if (empty($providers)): ?>
            <p>No providers available.</p>
        <?php else: ?>
            <?php foreach ($providers as $provider): ?>
                <section class="provider">
                    <h3>
                        <?= htmlspecialchars($provider['provider_name'], ENT_QUOTES, 'UTF-8') ?>
                    </h3>

                    <?php
                    $ratingSummary = $ratingsByProvider[$provider['provider_id']] ?? null;
                    ?>
                    <div class="provider-rating">
                        <?php if ($ratingSummary !== null): ?>
                            <?php $reviewCount = (int) $ratingSummary['total_reviews']; ?>
                            <p>
                                <strong>Average rating:</strong>
                                <?= number_format((float) $ratingSummary['average_rating'], 2) ?>/5
                            </p>
                            <p><?= $reviewCount ?> <?= $reviewCount === 1 ? 'review' : 'reviews' ?></p>
                        <?php else: ?>
                            <p>Not rated yet.</p>
                        <?php endif; ?>
                    </div>
                    <?php
                    $providerReviews = $reviewsByProvider[$provider['provider_id']] ?? [];
                    ?>
                    <?php if (empty($providerReviews)): ?>
                        <p>No reviews yet.</p>
                    <?php else: ?>
                        <details>
                            <summary>Read reviews (<?= count($providerReviews) ?>)</summary>
                            <div class="provider-reviews">
                                <?php foreach ($providerReviews as $review): ?>
                                    <div class="review">
                                        <p>
                                            <strong>
                                                <?= htmlspecialchars($review['username'], ENT_QUOTES, 'UTF-8') ?>
                                            </strong>
                                            &mdash; <?= (int) $review['rating'] ?>/5
                                        </p>
                                        <?php if (trim((string) ($review['comment'] ?? '')) !== ''): ?>
                                            <p><?= htmlspecialchars($review['comment'], ENT_QUOTES, 'UTF-8') ?></p>
                                        <?php endif; ?>
                                        <p class="review-date">
                                            <?= htmlspecialchars($review['review_datetime'], ENT_QUOTES, 'UTF-8') ?>
                                        </p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>

                    <details>
                        <summary>Write a review</summary>
                        <?php if (isset($_SESSION['user_id'])): ?>
                            <form class="market-form" method="post" action="reviews/provider_create.php">
                                <input type="hidden" name="provider_id"
                                    value="<?= (int) $provider['provider_id'] ?>">
                                <input type="hidden" name="csrf_token"
                                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                <label for="rating-<?= (int) $provider['provider_id'] ?>">Rating:</label>
                                <select id="rating-<?= (int) $provider['provider_id'] ?>" name="rating" required>
                                    <option value="5">5 - Excellent</option>
                                    <option value="4">4 - Good</option>
                                    <option value="3">3 - Average</option>
                                    <option value="2">2 - Poor</option>
                                    <option value="1">1 - Terrible</option>
                                </select>
                                <label for="comment-<?= (int) $provider['provider_id'] ?>">Comment:</label>
                                <textarea id="comment-<?= (int) $provider['provider_id'] ?>" name="comment" rows="4"></textarea>
                                <button type="submit">Submit Review</button>
                            </form>
                        <?php else: ?>
                            <p><a href="user/login.php">Log in</a> to write a review.</p>
                        <?php endif; ?>
                    </details>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>



    </main>
</body>
</html>