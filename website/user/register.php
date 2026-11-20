<?php
require __DIR__ . '/auth.php';
startUserSession();
require dirname(__DIR__) . '/db.php';

$values = ['username' => '', 'email' => '', 'role' => ''];
$roles = ['buyer' => 'Buyer', 'seller' => 'Seller', 'both' => 'Both'];
$errors = [];
$password = $confirmPassword = '';
$success = isset($_GET['registered']) && $_GET['registered'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($values) as $field) {
        $value = $_POST[$field] ?? '';
        if (!is_string($value)) {
            $errors[] = 'Invalid form value.';
            $value = '';
        }
        $values[$field] = trim($value);
    }

    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    if (!is_string($password) || !is_string($confirmPassword)) {
        $errors[] = 'Invalid form value.';
        $password = $confirmPassword = '';
    }

    if ($values['username'] === '' || strlen($values['username']) > 50) {
        $errors[] = 'Enter a username no longer than 50 characters.';
    }
    if (!$values['email'] || strlen($values['email']) > 100 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address no longer than 100 characters.';
    }
    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters long.';
    if ($password !== $confirmPassword) $errors[] = 'Password and confirmation do not match.';
    if (!isset($roles[$values['role']])) $errors[] = 'Select a valid role.';

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'SELECT username, email FROM `User`
                 WHERE username = :username OR email = :email'
            );
            $stmt->execute(['username' => $values['username'], 'email' => $values['email']]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $user) {
                if ($user['username'] === $values['username']) $errors[] = 'That username is already registered.';
                if ($user['email'] === $values['email']) $errors[] = 'That email address is already registered.';
            }

            if (!$errors) {
                $stmt = $pdo->prepare(
                    'INSERT INTO `User` (username, email, password, join_date, role)
                     VALUES (:username, :email, :password, CURRENT_TIMESTAMP, :role)'
                );
                $stmt->execute([
                    'username' => $values['username'],
                    'email' => $values['email'],
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => $values['role'],
                ]);
                header('Location: register.php?registered=1');
                exit;
            }
        } catch (PDOException $e) {
            if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
                $errors[] = 'That username or email address is already registered.';
            } else {
                error_log($e->getMessage());
                $errors[] = 'Registration could not be completed. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Compute Market</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require dirname(__DIR__) . '/nav.php'; ?>
    </header>
    <main>
        <h2>Create an Account</h2>
        <?php if ($success): ?>
            <p class="alert alert-success">Registration successful. Your account has been created.</p>
        <?php endif; ?>
        <?php if ($errors): ?>
            <ul class="alert alert-danger">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form class="register-form" method="post" action="register.php">
            <div class="mb-3">
                <label class="form-label" for="username">Username</label>
                <input class="form-control" id="username" name="username" maxlength="50" autocomplete="username" required value="<?= htmlspecialchars($values['username'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" maxlength="100" autocomplete="email" required value="<?= htmlspecialchars($values['email'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input class="form-control" type="password" id="password" name="password" minlength="8" autocomplete="new-password" required>
                <div class="form-text">Use at least 8 characters.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="confirm_password">Confirm password</label>
                <input class="form-control" type="password" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="role">Role</label>
                <select class="form-select" id="role" name="role" required>
                    <option value="">Select a role</option>
                    <?php foreach ($roles as $role => $label): ?>
                        <option value="<?= $role ?>" <?= $values['role'] === $role ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-primary" type="submit">Register</button>
        </form>
    </main>
</body>
</html>
