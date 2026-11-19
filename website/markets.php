
<?php
require __DIR__ . '/db.php';

$searchTerm = isset($_GET['q']) && is_string($_GET['q'])
    ? trim($_GET['q'])
    : '';

$sort = $_GET['sort'] ?? 'default';
$sortOptions = [
    'default' => 'm.market_id ASC',
    'name' => 'm.name ASC, m.market_id ASC',
    'quantity_asc' => 'm.quantity ASC, m.market_id ASC',
    'quantity_desc' => 'm.quantity DESC, m.market_id ASC',
    'duration_asc' => 'm.rental_duration ASC, m.market_id ASC',
    'newest' => 'm.creation_date DESC, m.market_id DESC',
];

if (!is_string($sort) || !isset($sortOptions[$sort])) {
    http_response_code(400);
    exit('Invalid sort option.');
}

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
";

$params = [];
if ($searchTerm !== '') {
    $sql .= "
        WHERE (m.name LIKE :name_search
            OR m.description LIKE :description_search
            OR m.resource_type LIKE :resource_search
            OR c.name LIKE :category_search
            OR p.provider_name LIKE :provider_search)
    ";

    $searchPattern = '%' . $searchTerm . '%';
    $params = [
        'name_search' => $searchPattern,
        'description_search' => $searchPattern,
        'resource_search' => $searchPattern,
        'category_search' => $searchPattern,
        'provider_search' => $searchPattern,
    ];
}

$sql .= ' ORDER BY ' . $sortOptions[$sort];
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$markets = $stmt->fetchAll();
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
        <form method="get" action="markets.php">
            <label for="q">Search markets:</label>
            <input
                type="search"
                id="q"
                name="q"
                value="<?= htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8') ?>"
            >
            <label for="sort">Sort by:</label>
            <select id="sort" name="sort">
                <option value="default" <?= $sort === 'default' ? 'selected' : '' ?>>Default order</option>
                <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Name</option>
                <option value="quantity_asc" <?= $sort === 'quantity_asc' ? 'selected' : '' ?>>Quantity: low to high</option>
                <option value="quantity_desc" <?= $sort === 'quantity_desc' ? 'selected' : '' ?>>Quantity: high to low</option>
                <option value="duration_asc" <?= $sort === 'duration_asc' ? 'selected' : '' ?>>Duration: shortest first</option>
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
            </select>
            <button type="submit">Apply</button>
            <a href="markets.php">Clear</a>
        </form>

        <?php if (empty($markets)): ?>
            <p><?= $searchTerm === '' ? 'No markets found.' : 'No markets match your search.' ?></p>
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
