<?php
require __DIR__ . '/auth.php';
startUserSession();
require dirname(__DIR__) . '/db.php';

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($userId === false || $userId === null) {
    http_response_code(400);
    exit('Invalid user ID.');
}

$stmt = $pdo->prepare(
    'SELECT username, join_date FROM `User` AS u
     WHERE user_id = :user_id
       AND EXISTS (SELECT 1 FROM Market AS m WHERE m.user_id = u.user_id)'
);
$stmt->execute(['user_id' => $userId]);
$seller = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$seller) {
    http_response_code(404);
    exit('Seller profile not found.');
}

$stmt = $pdo->prepare(
    'SELECT market_id, name, resource_type, quantity, rental_duration, expiration_date
     FROM Market WHERE user_id = :user_id ORDER BY creation_date DESC'
);
$stmt->execute(['user_id' => $userId]);
$markets = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($seller['username'], ENT_QUOTES, 'UTF-8') ?> - Compute Market</title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require dirname(__DIR__) . '/nav.php'; ?>
    </header>
    <main>
        <h2><?= htmlspecialchars($seller['username'], ENT_QUOTES, 'UTF-8') ?>'s Seller Profile</h2>
        <p>Member since <?= htmlspecialchars(date('F j, Y', strtotime($seller['join_date'])), ENT_QUOTES, 'UTF-8') ?></p>
        <h3>Listings</h3>
        <?php if (!$markets): ?>
            <p>This seller has no listings.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr><th>Market</th><th>Resource type</th><th>Quantity</th><th>Duration (hours)</th><th>Expires</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($markets as $market): ?>
                        <tr>
                            <td><a href="../markets/detail.php?id=<?= (int) $market['market_id'] ?>"><?= htmlspecialchars($market['name'], ENT_QUOTES, 'UTF-8') ?></a></td>
                            <td><?= htmlspecialchars($market['resource_type'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= (int) $market['quantity'] ?></td>
                            <td><?= (int) $market['rental_duration'] ?></td>
                            <td><?= htmlspecialchars($market['expiration_date'], ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <p><a class="button-link" href="../markets/index.php">Back to markets</a></p>
    </main>
</body>
</html>
