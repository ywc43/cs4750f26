<?php
require __DIR__ . '/auth.php';
startUserSession();
$userId = requireLogin();
require dirname(__DIR__) . '/db.php';

$stmt = $pdo->prepare('SELECT username, email, password, join_date, role FROM `User` WHERE user_id = :user_id');
$stmt->execute(['user_id' => $userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    unset($_SESSION['user_id']);
    header('Location: login.php');
    exit;
}

if (!isset($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$values = ['username' => $user['username'], 'email' => $user['email'], 'role' => $user['role']];
$errors = [];
$success = isset($_GET['updated']) && $_GET['updated'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($values) as $field) {
        $value = $_POST[$field] ?? '';
        if (!is_string($value)) {
            $errors[] = 'Invalid form value.';
            $value = '';
        }
        $values[$field] = trim($value);
    }

    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    if (!is_string($currentPassword) || !is_string($newPassword) || !is_string($confirmPassword)) {
        $errors[] = 'Invalid form value.';
        $currentPassword = $newPassword = $confirmPassword = '';
    }

    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!is_string($csrfToken) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $errors[] = 'Form expired or invalid. Please try again.';
    }
    if (!$values['username'] || strlen($values['username']) > 50) {
        $errors[] = 'Enter a username no longer than 50 characters.';
    }
    if (!$values['email'] || strlen($values['email']) > 100 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address no longer than 100 characters.';
    }
    if (!in_array($values['role'], ['buyer', 'seller', 'both'], true)) {
        $errors[] = 'Select a valid role.';
    }
    if ($newPassword !== '' || $confirmPassword !== '') {
        if (!password_verify($currentPassword, $user['password'])) $errors[] = 'Current password is incorrect.';
        if (strlen($newPassword) < 8) $errors[] = 'New password must be at least 8 characters long.';
        if ($newPassword !== $confirmPassword) $errors[] = 'New passwords do not match.';
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'SELECT user_id FROM `User`
                 WHERE user_id <> :user_id AND (username = :username OR email = :email)'
            );
            $stmt->execute([
                'user_id' => $userId,
                'username' => $values['username'],
                'email' => $values['email'],
            ]);
            if ($stmt->fetch()) $errors[] = 'That username or email is already in use.';

            if (!$errors) {
                if ($newPassword !== '') {
                    $stmt = $pdo->prepare(
                        'UPDATE `User` SET username = :username, email = :email, role = :role, password = :password
                         WHERE user_id = :user_id'
                    );
                    $stmt->execute([
                        'username' => $values['username'],
                        'email' => $values['email'],
                        'role' => $values['role'],
                        'password' => password_hash($newPassword, PASSWORD_DEFAULT),
                        'user_id' => $userId,
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE `User` SET username = :username, email = :email, role = :role
                         WHERE user_id = :user_id'
                    );
                    $stmt->execute([
                        'username' => $values['username'],
                        'email' => $values['email'],
                        'role' => $values['role'],
                        'user_id' => $userId,
                    ]);
                }
                if ($newPassword !== '') session_regenerate_id(true);
                header('Location: profile.php?updated=1');
                exit;
            }
        } catch (PDOException $e) {
            if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
                $errors[] = 'That username or email is already in use.';
            } else {
                error_log($e->getMessage());
                $errors[] = 'Profile could not be updated. Please try again.';
            }
        }
    }
}

$stmt = $pdo->prepare('SELECT market_id, name, resource_type FROM Market WHERE user_id = :user_id ORDER BY creation_date DESC');
$stmt->execute(['user_id' => $userId]);
$markets = $stmt->fetchAll(PDO::FETCH_ASSOC);
$stmt = $pdo->prepare(
    'SELECT o.order_id, o.order_type, o.limit_price, o.quantity, o.remaining_quantity,
            o.status, o.order_datetime, m.market_id, m.name AS market_name
     FROM `Order` AS o JOIN Market AS m ON m.market_id = o.market_id
     WHERE o.user_id = :user_id ORDER BY o.order_datetime DESC'
);
$stmt->execute(['user_id' => $userId]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Compute Market</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require dirname(__DIR__) . '/nav.php'; ?>
    </header>
    <main>
        <h2>My Profile</h2>
        <?php if ($success): ?>
            <p class="alert alert-success">Profile updated.</p>
        <?php endif; ?>
        <?php if ($errors): ?>
            <ul class="alert alert-danger">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h3>Account Information</h3>
        <dl>
            <dt>Username</dt><dd><?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8') ?></dd>
            <dt>Email</dt><dd><?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?></dd>
            <dt>Joined</dt><dd><?= htmlspecialchars($user['join_date'], ENT_QUOTES, 'UTF-8') ?></dd>
            <dt>Role</dt><dd><?= htmlspecialchars(ucfirst($user['role']), ENT_QUOTES, 'UTF-8') ?></dd>
        </dl>

        <h3>Edit Profile</h3>
        <form class="register-form" method="post" action="profile.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="mb-3">
                <label class="form-label" for="username">Username</label>
                <input class="form-control" id="username" name="username" maxlength="50" required value="<?= htmlspecialchars($values['username'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" maxlength="100" required value="<?= htmlspecialchars($values['email'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="role">Role</label>
                <select class="form-select" id="role" name="role" required>
                    <?php foreach (['buyer' => 'Buyer', 'seller' => 'Seller', 'both' => 'Both'] as $role => $label): ?>
                        <option value="<?= $role ?>" <?= $values['role'] === $role ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Buyers buy resources, sellers create listings, and both can do either.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="current_password">Current password (only needed to change password)</label>
                <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password">
            </div>
            <div class="mb-3">
                <label class="form-label" for="new_password">New password (optional)</label>
                <input class="form-control" type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password">
            </div>
            <div class="mb-3">
                <label class="form-label" for="confirm_password">Confirm new password</label>
                <input class="form-control" type="password" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password">
            </div>
            <button class="btn btn-primary" type="submit">Save Profile</button>
        </form>

        <h3 class="mt-4">My Markets</h3>
        <?php if (!$markets): ?>
            <p>You have not created any listings.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($markets as $market): ?>
                    <li><a href="../markets/detail.php?id=<?= (int) $market['market_id'] ?>"><?= htmlspecialchars($market['name'], ENT_QUOTES, 'UTF-8') ?></a> (<?= htmlspecialchars($market['resource_type'], ENT_QUOTES, 'UTF-8') ?>)</li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h3 class="mt-4">My Orders</h3>
        <?php if (!$orders): ?>
            <p>You have not placed any orders.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Order</th><th>Type</th><th>Market</th><th>Price</th><th>Quantity</th><th>Remaining</th><th>Status</th><th>Placed</th></tr></thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td><?= (int) $order['order_id'] ?></td>
                            <td><?= htmlspecialchars($order['order_type'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><a href="../markets/detail.php?id=<?= (int) $order['market_id'] ?>"><?= htmlspecialchars($order['market_name'], ENT_QUOTES, 'UTF-8') ?></a></td>
                            <td><?= htmlspecialchars($order['limit_price'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= (int) $order['quantity'] ?></td>
                            <td><?= (int) $order['remaining_quantity'] ?></td>
                            <td><?= htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($order['order_datetime'], ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>
