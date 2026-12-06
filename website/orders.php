<?php
require __DIR__ . '/user/auth.php';
startUserSession();
require __DIR__ . '/db.php';
require __DIR__ . '/engine.php';

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatMoney($value): string
{
    $num = (float) $value;
    if ($num < 0) {
        return '-$' . number_format(abs($num), 2);
    }
    return '$' . number_format($num, 2);
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$filter = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : 'all';
$allowedFilters = ['all', 'active', 'filled', 'cancelled'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

// ---------- Handle Order Cancellation (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int) requireLogin();
    $flash = ['type' => 'error', 'text' => 'That request could not be processed.'];

    $csrfToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';
    $returnFilter = isset($_POST['return_status']) && in_array($_POST['return_status'], $allowedFilters, true)
        ? $_POST['return_status']
        : 'all';

    if (!is_string($csrfToken) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $flash['text'] = 'Form expired or invalid. Please reload and try again.';
    } elseif ($action === 'cancel') {
        $orderId = filter_var(
            $_POST['order_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($orderId === false || $orderId === null) {
            $flash['text'] = 'Invalid order.';
        } else {
            $result = engineCall('/orders/cancel', [
                'user_id'  => $userId,
                'order_id' => $orderId,
            ]);
            $flash = $result['ok']
                ? ['type' => 'success', 'text' => 'Order #' . $orderId . ' cancelled.']
                : ['type' => 'error', 'text' => $result['error']];
        }
    }

    $_SESSION['flash'] = $flash;
    $redirect = $returnFilter === 'all' ? 'orders.php' : 'orders.php?status=' . urlencode($returnFilter);
    header('Location: ' . $redirect);
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ---------- Load Signed-In User's Orders & Trades ----------
$sessionUserId = $_SESSION['user_id'] ?? null;
$validatedUserId = filter_var(
    $sessionUserId,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$userId = $validatedUserId !== false ? (int) $validatedUserId : null;

$balance = null;
$reserved = null;
$orders = [];
$trades = [];

if ($userId !== null) {
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM LedgerEntry WHERE user_id = :user_id');
    $stmt->execute(['user_id' => $userId]);
    $balance = (float) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(remaining_quantity * limit_price), 0)
        FROM `Order`
        WHERE user_id = :user_id
          AND order_type = 'bid'
          AND status IN ('open', 'partially_filled')
    ");
    $stmt->execute(['user_id' => $userId]);
    $reserved = (float) $stmt->fetchColumn();

    $statusWhere = '';
    if ($filter === 'active') {
        $statusWhere = " AND o.status IN ('open', 'partially_filled')";
    } elseif ($filter === 'filled') {
        $statusWhere = " AND o.status = 'filled'";
    } elseif ($filter === 'cancelled') {
        $statusWhere = " AND o.status = 'cancelled'";
    }

    $stmt = $pdo->prepare("
        SELECT
            o.order_id,
            o.market_id,
            m.name AS market_name,
            o.order_type,
            o.limit_price,
            o.quantity,
            o.remaining_quantity,
            o.status,
            o.order_datetime
        FROM `Order` AS o
        JOIN Market AS m ON m.market_id = o.market_id
        WHERE o.user_id = :user_id {$statusWhere}
        ORDER BY o.order_datetime DESC, o.order_id DESC
        LIMIT 100
    ");
    $stmt->execute(['user_id' => $userId]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("
        SELECT
            s.settlement_id,
            s.settlement_date,
            s.price,
            s.quantity,
            m.market_id,
            m.name AS market_name,
            CASE WHEN bo.user_id = :uid1 THEN 'Buy' ELSE 'Sell' END AS trade_side
        FROM Settlement AS s
        JOIN `Order` AS bo ON bo.order_id = s.bid_order_id
        JOIN `Order` AS ao ON ao.order_id = s.ask_order_id
        JOIN Market AS m ON m.market_id = bo.market_id
        WHERE bo.user_id = :uid2 OR ao.user_id = :uid3
        ORDER BY s.settlement_date DESC, s.settlement_id DESC
        LIMIT 25
    ");
    $stmt->execute(['uid1' => $userId, 'uid2' => $userId, 'uid3' => $userId]);
    $trades = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders - Compute Market</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require __DIR__ . '/nav.php'; ?>
    </header>

    <main>
        <h2>My Orders</h2>

        <?php if ($flash): ?>
            <p class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <?php if ($userId === null): ?>
            <p><a class="button-link" href="user/login.php">Log in</a> to view and manage your orders.</p>
        <?php else: ?>
            <p>
                Balance: <?= h(formatMoney($balance)) ?>
                | Reserved by open bids: <?= h(formatMoney($reserved)) ?>
                | Available to bid: <?= h(formatMoney($balance - $reserved)) ?>
            </p>

            <p>
                Filter:
                <a class="button-link" href="orders.php">All</a>
                <a class="button-link" href="orders.php?status=active">Active</a>
                <a class="button-link" href="orders.php?status=filled">Filled</a>
                <a class="button-link" href="orders.php?status=cancelled">Cancelled</a>
            </p>

            <?php if (!$orders): ?>
                <p>No orders match this filter. <a href="markets/index.php">Browse markets</a> to start trading.</p>
            <?php else: ?>
                <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Market</th>
                            <th>Side</th>
                            <th>Limit Price</th>
                            <th>Quantity</th>
                            <th>Remaining</th>
                            <th>Status</th>
                            <th>Placed</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td>#<?= (int) $order['order_id'] ?></td>
                                <td>
                                    <a href="markets/trade.php?id=<?= (int) $order['market_id'] ?>">
                                        <?= h($order['market_name']) ?>
                                    </a>
                                </td>
                                <td><?= $order['order_type'] === 'bid' ? 'Bid' : 'Ask' ?></td>
                                <td><?= h(formatMoney($order['limit_price'])) ?></td>
                                <td><?= (int) $order['quantity'] ?></td>
                                <td><?= (int) $order['remaining_quantity'] ?></td>
                                <td><?= h($order['status']) ?></td>
                                <td><?= h($order['order_datetime']) ?></td>
                                <td>
                                    <?php if (in_array($order['status'], ['open', 'partially_filled'], true)): ?>
                                        <form method="post" action="orders.php">
                                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
                                            <input type="hidden" name="return_status" value="<?= h($filter) ?>">
                                            <button type="submit">Cancel</button>
                                        </form>
                                    <?php else: ?>
                                        &mdash;
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                                    </div>
            <?php endif; ?>

            <h3>Recent Settled Trades</h3>
            <?php if (!$trades): ?>
                <p>You have no settled trades yet.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Market</th>
                            <th>Side</th>
                            <th>Price</th>
                            <th>Quantity</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($trades as $trade): ?>
                            <tr>
                                <td><?= h($trade['settlement_date']) ?></td>
                                <td>
                                    <a href="markets/trade.php?id=<?= (int) $trade['market_id'] ?>">
                                        <?= h($trade['market_name']) ?>
                                    </a>
                                </td>
                                <td><?= h($trade['trade_side']) ?></td>
                                <td><?= h(formatMoney($trade['price'])) ?></td>
                                <td><?= (int) $trade['quantity'] ?></td>
                                <td><?= h(formatMoney((float) $trade['price'] * (int) $trade['quantity'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>