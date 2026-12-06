<?php
require __DIR__ . '/auth.php';
startUserSession();
$userId = requireLogin();
require dirname(__DIR__) . '/db.php';
require dirname(__DIR__) . '/wallet.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$notice = $_SESSION['wallet_notice'] ?? '';
unset($_SESSION['wallet_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!is_string($csrfToken) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        http_response_code(403);
        exit('Invalid form submission.');
    }

    $action = $_POST['action'] ?? '';
    $amount = parseWalletAmount($_POST['amount'] ?? null);

    if (!in_array($action, ['deposit', 'withdrawal'], true) || $amount === null) {
        $error = 'Enter an amount from $0.01 to $9,999,999,999.99 with at most two decimal places.';
    } else {
        try {
            if (postWalletTransfer($pdo, $userId, $action, $amount)) {
                $_SESSION['wallet_notice'] = $action === 'deposit'
                    ? 'Simulated deposit of ' . formatWalletCash($amount) . ' added to your wallet.'
                    : 'Simulated withdrawal of ' . formatWalletCash($amount) . ' from your wallet.';
                header('Location: wallet.php', true, 303);
                exit;
            }
            $error = 'You don\'t have enough available cash to withdraw ' . formatWalletCash($amount) . '.';
        } catch (RuntimeException $e) {
            error_log($e->getMessage());
            $error = 'The wallet could not be updated. Please try again.';
        }
    }
}

$balances = walletBalances($pdo, $userId);
$stmt = $pdo->prepare("
    SELECT amount, entry_type, entry_datetime
    FROM LedgerEntry
    WHERE user_id = :user_id
    ORDER BY entry_datetime DESC, ledger_entry_id DESC
");
$stmt->execute(['user_id' => $userId]);
$entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

$entryLabels = [
    'deposit' => 'Deposit',
    'withdrawal' => 'Withdrawal',
    'purchase' => 'Purchase',
    'sale' => 'Sale',
];

function formatWalletCash(string $amount, bool $signed = false): string
{
    $negative = $amount[0] === '-';
    $sign = $negative ? '-' : ($signed ? '+' : '');
    return $sign . '$' . ltrim($amount, '-');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wallet - Compute Market</title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require dirname(__DIR__) . '/nav.php'; ?>
    </header>

    <main>
        <h2>Wallet</h2>
        <dl>
            <dt>Total cash</dt>
            <dd><?= formatWalletCash($balances['total']) ?></dd>
            <dt>Reserved cash</dt>
            <dd><?= formatWalletCash($balances['reserved']) ?></dd>
            <dt>Available cash</dt>
            <dd><?= formatWalletCash($balances['available']) ?></dd>
        </dl>

        <?php if ($notice !== ''): ?>
            <p role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <p role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <form method="post" action="wallet.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <label for="amount">Amount ($)</label>
            <input id="amount" name="amount" type="text" inputmode="decimal" maxlength="13" required>
            <button type="submit" name="action" value="deposit">Simulate deposit</button>
            <button type="submit" name="action" value="withdrawal">Simulate withdrawal</button>
        </form>

        <h3>Transaction history</h3>
        <?php if (!$entries): ?>
            <p>No transactions yet.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Date</th><th>Type</th><th>Amount</th></tr></thead>
                <tbody>
                    <?php foreach ($entries as $entry): ?>
                        <tr>
                            <td><?= htmlspecialchars($entry['entry_datetime'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($entryLabels[$entry['entry_type']] ?? $entry['entry_type'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= formatWalletCash($entry['amount'], true) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>
