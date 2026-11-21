<?php
require __DIR__ . '/auth.php';
startUserSession();

if (isset($_SESSION['user_id'])) {
    header('Location: ../markets/index.php');
    exit;
}

require dirname(__DIR__) . '/db.php';
$email = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedEmail = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    if (is_string($postedEmail) && is_string($password)) {
        $email = trim($postedEmail);
        if ($email !== '' && $password !== '') {
            try {
                $stmt = $pdo->prepare('SELECT user_id, password FROM `User` WHERE email = :email');
                $stmt->execute(['email' => $email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user && password_verify($password, $user['password'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $user['user_id'];
                    header('Location: ../markets/index.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $error = 'Login could not be completed. Please try again.';
            }
        }
    }

    if ($error === '') $error = 'Invalid email or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Compute Market</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require dirname(__DIR__) . '/nav.php'; ?>
    </header>
    <main>
        <h2>Login</h2>
        <?php if ($error !== ''): ?>
            <p class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <form class="register-form" method="post" action="login.php">
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" autocomplete="email" required value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary" type="submit">Login</button>
        </form>
    </main>
</body>
</html>
