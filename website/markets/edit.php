<?php
require dirname(__DIR__) . '/user/auth.php';
startUserSession();
require dirname(__DIR__) . '/db.php';
$userId = requireLogin();

$marketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($marketId === false || $marketId === null || $marketId < 1) {
    http_response_code(400);
    exit('Invalid market ID.');
}

$stmt = $pdo->prepare("
    SELECT
        name,
        description,
        resource_type,
        quantity,
        rental_duration,
        expiration_date,
        category_id,
        provider_id
    FROM Market
    WHERE market_id = :market_id AND user_id = :user_id
");
$stmt->execute([
    'market_id' => $marketId,
    'user_id' => $userId,
]);
$market = $stmt->fetch();

if (!$market) {
    http_response_code(404);
    exit('Market not found or not editable by you.');
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$categories = $pdo->query(
    'SELECT category_id, name FROM Category ORDER BY name'
)->fetchAll();
$providers = $pdo->query(
    'SELECT provider_id, provider_name FROM Provider ORDER BY provider_name'
)->fetchAll();
$tags = $pdo->query(
    'SELECT tag_id, tag_name FROM Tag ORDER BY tag_name'
)->fetchAll();
$tagStmt = $pdo->prepare(
    'SELECT tag_id FROM MarketTag WHERE market_id = :market_id'
);
$tagStmt->execute(['market_id' => $marketId]);
$selectedTagIds = array_map('intval', $tagStmt->fetchAll(PDO::FETCH_COLUMN));
$resourceTypes = [
    'gpu' => 'GPU',
    'cpu' => 'CPU',
    'storage' => 'Storage',
    'memory' => 'Memory',
    'network' => 'Network',
    'accelerator' => 'Accelerator',
];

$values = [
    'name' => $market['name'],
    'description' => $market['description'] ?? '',
    'resource_type' => $market['resource_type'],
    'quantity' => (string) $market['quantity'],
    'rental_duration' => (string) $market['rental_duration'],
    'expiration_date' => (new DateTime($market['expiration_date']))->format('Y-m-d\TH:i'),
    'category_id' => (string) $market['category_id'],
    'provider_id' => (string) $market['provider_id'],
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $field => $default) {
        $postedValue = $_POST[$field] ?? '';
        if (!is_string($postedValue)) {
            $errors[] = 'Invalid form value.';
            continue;
        }
        $values[$field] = trim($postedValue);
    }

    $selectedTagIds = [];
    $submittedTagIds = $_POST['tag_ids'] ?? [];
    if (!is_array($submittedTagIds)) {
        $errors[] = 'Select valid tags.';
    } else {
        $tagIds = array_map('intval', array_column($tags, 'tag_id'));
        $invalidTag = false;
        foreach ($submittedTagIds as $submittedTagId) {
            $tagId = is_string($submittedTagId)
                ? filter_var($submittedTagId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if ($tagId === false || !in_array($tagId, $tagIds, true)) {
                $invalidTag = true;
                continue;
            }
            if (!in_array($tagId, $selectedTagIds, true)) {
                $selectedTagIds[] = $tagId;
            }
        }
        if ($invalidTag) {
            $errors[] = 'Select valid tags.';
        }
    }

    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!is_string($csrfToken) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $errors[] = 'Form expired or invalid. Please reload and try again.';
    }

    if ($values['name'] === '' || strlen($values['name']) > 100) {
        $errors[] = 'Enter a market name no longer than 100 characters.';
    }
    if (strlen($values['description']) > 65535) {
        $errors[] = 'Description is too long.';
    }
    if (!array_key_exists($values['resource_type'], $resourceTypes)) {
        $errors[] = 'Select a valid resource type.';
    }

    $quantity = filter_var(
        $values['quantity'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($quantity === false) {
        $errors[] = 'Quantity must be a positive whole number.';
    }

    $rentalDuration = filter_var(
        $values['rental_duration'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($rentalDuration === false) {
        $errors[] = 'Rental duration must be a positive whole number of hours.';
    }

    $categoryId = filter_var(
        $values['category_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $categoryIds = array_map('intval', array_column($categories, 'category_id'));
    if ($categoryId === false || !in_array($categoryId, $categoryIds, true)) {
        $errors[] = 'Select a valid category.';
    }

    $providerId = filter_var(
        $values['provider_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $providerIds = array_map('intval', array_column($providers, 'provider_id'));
    if ($providerId === false || !in_array($providerId, $providerIds, true)) {
        $errors[] = 'Select a valid provider.';
    }

    $expirationDate = DateTime::createFromFormat('!Y-m-d\TH:i', $values['expiration_date']);
    $dateErrors = DateTime::getLastErrors();
    if (
        !$expirationDate
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $expirationDate <= new DateTime()
    ) {
        $errors[] = 'Expiration must be a valid future date and time.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                UPDATE Market
                SET
                    name = :name,
                    description = :description,
                    resource_type = :resource_type,
                    quantity = :quantity,
                    rental_duration = :rental_duration,
                    expiration_date = :expiration_date,
                    category_id = :category_id,
                    provider_id = :provider_id
                WHERE market_id = :market_id AND user_id = :user_id
            ");
            $stmt->execute([
                'name' => $values['name'],
                'description' => $values['description'] === '' ? null : $values['description'],
                'resource_type' => $values['resource_type'],
                'quantity' => $quantity,
                'rental_duration' => $rentalDuration,
                'expiration_date' => $expirationDate->format('Y-m-d H:i:s'),
                'category_id' => $categoryId,
                'provider_id' => $providerId,
                'market_id' => $marketId,
                'user_id' => $userId,
            ]);

            $deleteTagsStmt = $pdo->prepare(
                'DELETE FROM MarketTag WHERE market_id = :market_id'
            );
            $deleteTagsStmt->execute(['market_id' => $marketId]);

            $tagStmt = $pdo->prepare(
                'INSERT INTO MarketTag (market_id, tag_id) VALUES (:market_id, :tag_id)'
            );
            foreach ($selectedTagIds as $tagId) {
                $tagStmt->execute(['market_id' => $marketId, 'tag_id' => $tagId]);
            }
            $pdo->commit();

            header('Location: detail.php?id=' . $marketId);
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $errors[] = 'Unable to save listing. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Market - Compute Market</title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require dirname(__DIR__) . '/nav.php'; ?>
    </header>

    <main>
        <h2>Edit Market Listing</h2>
        <?php if ($errors): ?>
            <ul class="alert alert-danger" role="alert">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form class="market-form" method="post" action="edit.php?id=<?= (int) $marketId ?>">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <label for="name">Market name:</label>
            <input type="text" id="name" name="name" maxlength="100" required
                value="<?= htmlspecialchars($values['name'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="description">Description:</label>
            <textarea id="description" name="description"><?= htmlspecialchars($values['description'], ENT_QUOTES, 'UTF-8') ?></textarea>

            <label for="resource_type">Resource type:</label>
            <select id="resource_type" name="resource_type" required>
                <option value="">Select a resource type</option>
                <?php foreach ($resourceTypes as $type => $label): ?>
                    <option value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
                        <?= $values['resource_type'] === $type ? 'selected' : '' ?>>
                        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="quantity">Quantity:</label>
            <input type="number" id="quantity" name="quantity" min="1" required
                value="<?= htmlspecialchars($values['quantity'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="rental_duration">Rental duration (hours):</label>
            <input type="number" id="rental_duration" name="rental_duration" min="1" required
                value="<?= htmlspecialchars($values['rental_duration'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="expiration_date">Expiration date and time:</label>
            <input type="datetime-local" id="expiration_date" name="expiration_date" required
                value="<?= htmlspecialchars($values['expiration_date'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="category_id">Category:</label>
            <select id="category_id" name="category_id" required>
                <option value="">Select a category</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['category_id'] ?>"
                        <?= $values['category_id'] === (string) $category['category_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="provider_id">Provider:</label>
            <select id="provider_id" name="provider_id" required>
                <option value="">Select a provider</option>
                <?php foreach ($providers as $provider): ?>
                    <option value="<?= (int) $provider['provider_id'] ?>"
                        <?= $values['provider_id'] === (string) $provider['provider_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($provider['provider_name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <fieldset class="tag-options">
                <legend>Tags (optional)</legend>
                <div>
                    <?php foreach ($tags as $tag): ?>
                        <label>
                            <input type="checkbox" name="tag_ids[]"
                                value="<?= (int) $tag['tag_id'] ?>"
                                <?= in_array((int) $tag['tag_id'], $selectedTagIds, true) ? 'checked' : '' ?>>
                            <?= htmlspecialchars($tag['tag_name'], ENT_QUOTES, 'UTF-8') ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <button type="submit">Save changes</button>
        </form>
        <p><a class="button-link" href="detail.php?id=<?= (int) $marketId ?>">Cancel</a></p>
    </main>
</body>
</html>
