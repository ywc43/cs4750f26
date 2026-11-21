<?php
function startUserSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function userHasRole(PDO $pdo, array $roles): bool
{
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) || $userId < 1) return false;

    $stmt = $pdo->prepare('SELECT role FROM `User` WHERE user_id = :user_id');
    $stmt->execute(['user_id' => $userId]);
    return in_array($stmt->fetchColumn(), $roles, true);
}

function requireLogin(): int
{
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) || $userId < 1) {
        $loginPage = strpos($_SERVER['SCRIPT_NAME'], '/user/') === false
            ? '../user/login.php'
            : 'login.php';
        header('Location: ' . $loginPage);
        exit;
    }

    return $userId;
}

function requireSeller(PDO $pdo): int
{
    $userId = requireLogin();
    if (!userHasRole($pdo, ['seller', 'both'])) {
        http_response_code(403);
        exit('Only seller and both-role accounts can create listings.');
    }

    return $userId;
}
