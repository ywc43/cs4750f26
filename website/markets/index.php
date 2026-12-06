<?php
require dirname(__DIR__) . '/user/auth.php';
startUserSession();
require dirname(__DIR__) . '/db.php';

$searchTerm = isset($_GET['q']) && is_string($_GET['q'])
    ? trim($_GET['q'])
    : '';

$categoryValue = $_GET['category'] ?? '';
$providerValue = $_GET['provider'] ?? '';
$resourceType = $_GET['resource_type'] ?? '';
if (!is_string($categoryValue) || !is_string($providerValue)
    || !is_string($resourceType)) {
    http_response_code(400);
    exit('Invalid market filter.');
}

$categoryId = null;
if ($categoryValue !== '') {
    $categoryId = filter_var(
        $categoryValue,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($categoryId === false) {
        http_response_code(400);
        exit('Invalid category filter.');
    }
}

$providerId = null;
if ($providerValue !== '') {
    $providerId = filter_var(
        $providerValue,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($providerId === false) {
        http_response_code(400);
        exit('Invalid provider filter.');
    }
}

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

$categories = $pdo->query(
    'SELECT category_id, name FROM Category ORDER BY name'
)->fetchAll();
$providers = $pdo->query(
    'SELECT provider_id, provider_name FROM Provider ORDER BY provider_name'
)->fetchAll();
$resourceTypes = $pdo->query(
    'SELECT DISTINCT resource_type FROM Market ORDER BY resource_type'
)->fetchAll(PDO::FETCH_COLUMN);
$canCreateMarket = userHasRole($pdo, ['seller', 'both']);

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
        u.username AS seller_name,
        u.user_id AS seller_id
    FROM Market AS m
    JOIN Category AS c ON c.category_id = m.category_id
    JOIN Provider AS p ON p.provider_id = m.provider_id
    JOIN `User` AS u ON u.user_id = m.user_id
";

$conditions = [];
$params = [];
if ($searchTerm !== '') {
    $conditions[] = "
        (m.name LIKE :name_search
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

if ($categoryId !== null) {
    $conditions[] = 'm.category_id = :category_id';
    $params['category_id'] = $categoryId;
}
if ($providerId !== null) {
    $conditions[] = 'm.provider_id = :provider_id';
    $params['provider_id'] = $providerId;
}
if ($resourceType !== '') {
    $conditions[] = 'm.resource_type = :resource_type';
    $params['resource_type'] = $resourceType;
}

if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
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
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require dirname(__DIR__) . '/nav.php'; ?>
    </header>

    <main>
        <h2>Markets</h2>
        <?php if (isset($_GET['deleted']) && $_GET['deleted'] === '1'): ?>
            <p>Listing deleted.</p>
        <?php endif; ?>
        <?php if ($canCreateMarket): ?>
            <p><a class="button-link" href="create.php">Create a market listing</a></p>
        <?php endif; ?>
        <form class="market-filters" method="get" action="index.php">
            <label for="q">Search markets:</label>
            <input
                type="search"
                id="q"
                name="q"
                value="<?= htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8') ?>"
            >
            <button type="submit">Search</button>
            <label for="category">Category:</label>
            <select id="category" name="category" onchange="this.form.submit()">
                <option value="">All categories</option>
                <?php foreach ($categories as $category): ?>
                    <option
                        value="<?= (int) $category['category_id'] ?>"
                        <?= (string) $categoryId === (string) $category['category_id'] ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="provider">Provider:</label>
            <select id="provider" name="provider" onchange="this.form.submit()">
                <option value="">All providers</option>
                <?php foreach ($providers as $provider): ?>
                    <option
                        value="<?= (int) $provider['provider_id'] ?>"
                        <?= (string) $providerId === (string) $provider['provider_id'] ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($provider['provider_name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="resource_type">Resource type:</label>
            <select id="resource_type" name="resource_type" onchange="this.form.submit()">
                <option value="">All resource types</option>
                <?php foreach ($resourceTypes as $type): ?>
                    <option
                        value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
                        <?= $resourceType === $type ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="sort">Sort by:</label>
            <select id="sort" name="sort" onchange="this.form.submit()">
                <option value="default" <?= $sort === 'default' ? 'selected' : '' ?>>Default order</option>
                <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Name</option>
                <option value="quantity_asc" <?= $sort === 'quantity_asc' ? 'selected' : '' ?>>Quantity: low to high</option>
                <option value="quantity_desc" <?= $sort === 'quantity_desc' ? 'selected' : '' ?>>Quantity: high to low</option>
                <option value="duration_asc" <?= $sort === 'duration_asc' ? 'selected' : '' ?>>Duration: shortest first</option>
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
            </select>
            <a class="button-link" href="index.php">Clear</a>
        </form>

        <?php if (empty($markets)): ?>
            <p>No markets match your search and filters.</p>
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
                        <th>Trade</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($markets as $market): ?>
                        <tr>
                            <td>
                                <a href="detail.php?id=<?= (int) $market['market_id'] ?>">
                                    <?= htmlspecialchars($market['name'], ENT_QUOTES, 'UTF-8') ?>
                                </a>
                            </td>
                            <td><?= htmlspecialchars($market['category_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($market['resource_type'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= (int) $market['quantity'] ?></td>
                            <td><?= (int) $market['rental_duration'] ?></td>
                            <td><?= htmlspecialchars($market['provider_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><a href="../user/public_profile.php?id=<?= (int) $market['seller_id'] ?>"><?= htmlspecialchars($market['seller_name'], ENT_QUOTES, 'UTF-8') ?></a></td>
                            <td><?= htmlspecialchars($market['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                              <td><a class="button-link" href="trade.php?id=<?= (int) $market['market_id'] ?>">Trade</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>
