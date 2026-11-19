
<?php
require __DIR__ . '/db.php';

$sql = "
    SELECT
        m.market_id,
        m.name,
        m.description,
        m.resource_type,
        m.quantity,
        m.rental_duration,
        c.name AS category_name,
        p.provider_name,
        u.username AS seller_name
    FROM Market AS m
    JOIN Category AS c ON c.category_id = m.category_id
    JOIN Provider AS p ON p.provider_id = m.provider_id
    JOIN `User` AS u ON u.user_id = m.user_id
    ORDER BY m.market_id
";

$markets = $pdo->query($sql)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Markets - Compute Market</title>
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require __DIR__ . '/nav.php'; ?>
    </header>

    <main>
        <h2>Markets</h2>
        <?php if (empty($markets)): ?>
            <p>No markets found.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Market</th>
                        <th>Category</th>
                        <th>Resource type</th>
                        <th>Quantity</th>
                        <th>Duration (hours)</th>
                        <th>Provider</th>
                        <th>Seller</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($markets as $market): ?>
                        <tr>
                            <td>
                                <a href="market.php?id=<?= (int) $market['market_id'] ?>">
                                    <?= htmlspecialchars($market['name'], ENT_QUOTES, 'UTF-8') ?>
                                </a>
                            </td>
                            <td><?= htmlspecialchars($market['category_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($market['resource_type'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= (int) $market['quantity'] ?></td>
                            <td><?= (int) $market['rental_duration'] ?></td>
                            <td><?= htmlspecialchars($market['provider_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($market['seller_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($market['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>
