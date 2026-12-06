<?php
require dirname(__DIR__) . '/user/auth.php';
startUserSession();
require dirname(__DIR__) . '/db.php';
require dirname(__DIR__) . '/engine.php';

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

function parsePriceToCents(string $price): ?int
{
    $parts = explode('.', $price);
    if (count($parts) > 2) {
        return null;
    }

    $dollars = $parts[0];
    $centsPart = $parts[1] ?? '';

    // Allow ".50" as "0.50", while still rejecting "" and "."
    if ($dollars === '' && $centsPart !== '') {
        $dollars = '0';
    }

    if ($dollars === '' || strlen($dollars) > 6 || !ctype_digit($dollars)) {
        return null;
    }
    if (count($parts) === 2 && ($centsPart === '' || strlen($centsPart) > 2 || !ctype_digit($centsPart))) {
        return null;
    }

    $cents = ((int) $dollars) * 100 + (int) str_pad($centsPart, 2, '0');
    return $cents > 0 ? $cents : null;
}

$marketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($marketId === false || $marketId === null || $marketId < 1) {
    http_response_code(400);
    exit('Invalid market ID.');
}

$stmt = $pdo->prepare("
    SELECT
        m.name,
        m.resource_type,
        m.rental_duration,
        m.expiration_date,
        (m.expiration_date > NOW()) AS is_open,
        c.ticker AS category_ticker,
        p.provider_name
    FROM Market AS m
    JOIN Category AS c ON c.category_id = m.category_id
    JOIN Provider AS p ON p.provider_id = m.provider_id
    WHERE m.market_id = :market_id
");
$stmt->execute(['market_id' => $marketId]);
$market = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$market) {
    http_response_code(404);
    exit('Market not found.');
}
$marketIsOpen = (int) $market['is_open'] === 1;

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Place / Cancel (POST) 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int) requireLogin(); 
    $flash = ['type' => 'error', 'text' => 'That request could not be processed.'];

    $csrfToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!is_string($csrfToken) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $flash['text'] = 'Form expired or invalid. Please reload and try again.';
    } elseif ($action === 'place') {
        $side = $_POST['side'] ?? '';
        $priceInput = $_POST['price'] ?? '';
        $quantityInput = $_POST['quantity'] ?? '';
        $priceCents = is_string($priceInput) ? parsePriceToCents(trim($priceInput)) : null;
        $quantity = is_string($quantityInput)
            ? filter_var(
                trim($quantityInput),
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 10000]]
            )
            : false;

        if (!is_string($side) || !in_array($side, ['bid', 'ask'], true)) {
            $flash['text'] = 'Choose whether to buy or sell.';
        } elseif ($priceCents === null) {
            $flash['text'] = 'Enter a price such as 1.25 (at most 2 decimal places).';
        } elseif ($quantity === false) {
            $flash['text'] = 'Quantity must be a whole number from 1 to 10000.';
        } elseif (!$marketIsOpen) {
            $flash['text'] = 'This market has expired and no longer accepts orders.';
        } else {
            $result = engineCall('/orders', [
                'user_id'     => $userId,
                'market_id'   => $marketId,
                'side'        => $side,
                'price_cents' => $priceCents,
                'quantity'    => $quantity,
            ]);

            if ($result['ok']) {
                $d = $result['data'];
                $sideLabel = $side === 'bid' ? 'buy' : 'sell';
                $quantityLabel = $quantity . ($quantity === 1 ? ' unit' : ' units');
                $orderDescription = 'Your ' . $sideLabel . ' order #' . (int) $d['order_id']
                    . ' for ' . $quantityLabel . ' with a '
                    . formatMoney($priceCents / 100) . ' limit per unit';

                if ($d['status'] === 'filled') {
                    $text = $orderDescription . ' was filled completely.';
                } elseif ($d['status'] === 'partially_filled') {
                    $filledQuantity = (int) $d['filled_quantity'];
                    $remainingQuantity = (int) $d['remaining_quantity'];
                    $filledLabel = $filledQuantity . ($filledQuantity === 1 ? ' unit' : ' units');
                    $remainingLabel = $remainingQuantity . ($remainingQuantity === 1 ? ' unit' : ' units');
                    $text = $orderDescription . ' was partially filled: ' . $filledLabel
                        . ' filled, ' . $remainingLabel
                        . ($remainingQuantity === 1 ? ' remains' : ' remain') . ' on the book.';
                } elseif ($d['status'] === 'cancelled') {
                    $text = $orderDescription . ' was cancelled.';
                } else {
                    $text = $orderDescription . ' is now resting on the book.';
                }

                if (!empty($d['fills'])) {
                    $parts = [];
                    foreach ($d['fills'] as $fill) {
                        $parts[] = (int) $fill['quantity'] . ' @ ' . formatMoney($fill['price_cents'] / 100);
                    }
                    $text .= ' Matched: ' . implode(', ', $parts) . '.';
                }
                if (!empty($d['message'])) {
                    $text .= ' ' . $d['message'];
                }
                $flash = ['type' => 'success', 'text' => $text];
            } else {
                $flash['text'] = $result['error'];
            }
        }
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
    header('Location: trade.php?id=' . $marketId);
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Read Order Book & Recent Trades from MySQL 
$depthSql = "
    SELECT limit_price, SUM(remaining_quantity) AS total_quantity, COUNT(*) AS order_count
    FROM `Order`
    WHERE market_id = :market_id
      AND order_type = :side
      AND status IN ('open', 'partially_filled')
      AND remaining_quantity > 0
    GROUP BY limit_price
    ORDER BY limit_price %s
    LIMIT 15
";

$stmt = $pdo->prepare(sprintf($depthSql, 'DESC'));
$stmt->execute(['market_id' => $marketId, 'side' => 'bid']);
$bids = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare(sprintf($depthSql, 'ASC'));
$stmt->execute(['market_id' => $marketId, 'side' => 'ask']);
$asks = $stmt->fetchAll(PDO::FETCH_ASSOC);

$bestBid = $bids ? (float) $bids[0]['limit_price'] : null;
$bestAsk = $asks ? (float) $asks[0]['limit_price'] : null;

$stmt = $pdo->prepare("
    SELECT s.settlement_date, s.price, s.quantity
    FROM Settlement AS s
    JOIN `Order` AS o ON o.order_id = s.bid_order_id
    WHERE o.market_id = :market_id
    ORDER BY s.settlement_id DESC
    LIMIT 10
");
$stmt->execute(['market_id' => $marketId]);
$trades = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Signed-in User Account & Orders
$sessionUserId = $_SESSION['user_id'] ?? null;
$validatedUserId = filter_var(
    $sessionUserId,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$userId = $validatedUserId !== false ? (int) $validatedUserId : null;

$canBid = $userId !== null && userHasRole($pdo, ['buyer', 'both']);
$canAsk = $userId !== null && userHasRole($pdo, ['seller', 'both']);

$myOrders = [];
$balance = null;
$reserved = null;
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

    $stmt = $pdo->prepare("
        SELECT order_id, order_type, limit_price, quantity, remaining_quantity, status, order_datetime
        FROM `Order`
        WHERE user_id = :user_id AND market_id = :market_id
        AND status IN ('open', 'partially_filled')
        ORDER BY order_datetime DESC, order_id DESC
        LIMIT 25
    ");
    $stmt->execute(['user_id' => $userId, 'market_id' => $marketId]);
    $myOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trade <?= h($market['name']) ?> - Compute Market</title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require dirname(__DIR__) . '/nav.php'; ?>
    </header>

    <main>
        <section class="trade-market-header">
            <h2>Trade: <?= h($market['name']) ?> (<?= h($market['category_ticker']) ?>)</h2>
            <p>
                Provider: <?= h($market['provider_name']) ?> |
                <?= h($market['resource_type']) ?>, <?= (int) $market['rental_duration'] ?> hour rental |
                Expires: <?= h($market['expiration_date']) ?>
            </p>
            <p>
                <a class="button-link" href="trade.php?id=<?= (int) $marketId ?>">Refresh book</a>
                <a class="button-link" href="detail.php?id=<?= (int) $marketId ?>">Market details</a>
                <a class="button-link" href="index.php">Back to markets</a>
            </p>
        </section>

        <?php if ($flash): ?>
            <p class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <section class="trade-section trade-market-activity" aria-labelledby="market-activity-heading">
            <h3 id="market-activity-heading">Market activity</h3>
            <p>
                Best bid: <?= $bestBid !== null ? h(formatMoney($bestBid)) : '&mdash;' ?>
                | Best ask: <?= $bestAsk !== null ? h(formatMoney($bestAsk)) : '&mdash;' ?>
                <?php if ($bestBid !== null && $bestAsk !== null): ?>
                    | Spread: <?= h(formatMoney($bestAsk - $bestBid)) ?>
                <?php endif; ?>
            </p>

            <div class="trade-market-data">
                <section class="trade-order-book" aria-labelledby="order-book-heading">
                    <h4 id="order-book-heading">Order book</h4>

                    <h5>Asks</h5>
                    <?php if (!$asks): ?>
                        <p>No asks.</p>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table>
                                <thead>
                                    <tr><th>Price</th><th>Quantity</th><th>Orders</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($asks as $row): ?>
                                        <tr>
                                            <td><?= h(formatMoney($row['limit_price'])) ?></td>
                                            <td><?= (int) $row['total_quantity'] ?></td>
                                            <td><?= (int) $row['order_count'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <h5>Bids</h5>
                    <?php if (!$bids): ?>
                        <p>No bids.</p>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table>
                                <thead>
                                    <tr><th>Price</th><th>Quantity</th><th>Orders</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($bids as $row): ?>
                                        <tr>
                                            <td><?= h(formatMoney($row['limit_price'])) ?></td>
                                            <td><?= (int) $row['total_quantity'] ?></td>
                                            <td><?= (int) $row['order_count'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="trade-recent-trades" aria-labelledby="recent-trades-heading">
                    <h4 id="recent-trades-heading">Recent trades</h4>
                    <?php if (!$trades): ?>
                        <p>No trades yet.</p>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table>
                                <thead>
                                    <tr><th>Time</th><th>Price</th><th>Quantity</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($trades as $trade): ?>
                                        <tr>
                                            <td><?= h($trade['settlement_date']) ?></td>
                                            <td><?= h(formatMoney($trade['price'])) ?></td>
                                            <td><?= (int) $trade['quantity'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </section>

        <section class="trade-section trade-order-entry" aria-labelledby="place-order-heading">
            <h3 id="place-order-heading">Place an order</h3>
            <?php if (!$marketIsOpen): ?>
                <p>This market expired on <?= h($market['expiration_date']) ?> and no longer accepts new orders.</p>
            <?php elseif ($userId === null): ?>
                <p><a class="button-link" href="../user/login.php">Log in</a> to trade.</p>
            <?php elseif (!$canBid && !$canAsk): ?>
                <p>Your account role cannot place orders.</p>
            <?php else: ?>
                <div class="trade-entry-layout">
                    <div class="trade-order-guidance">
                        <p>
                            Balance: <?= h(formatMoney($balance)) ?>
                            | Reserved by open bids: <?= h(formatMoney($reserved)) ?>
                            | Available to bid: <?= h(formatMoney($balance - $reserved)) ?>
                        </p>
                        <p>
                            Prices are per unit. Orders match automatically: a bid at or above the lowest ask
                            (or an ask at or below the highest bid) trades immediately at the resting order's price,
                            and any remaining units rest on the book.
                        </p>
                    </div>
                    <form class="market-form" method="post" action="trade.php?id=<?= (int) $marketId ?>">
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="place">

                        <label for="side">Side:</label>
                        <select id="side" name="side" required>
                            <?php if ($canBid): ?><option value="bid">Bid (buy)</option><?php endif; ?>
                            <?php if ($canAsk): ?><option value="ask">Ask (sell)</option><?php endif; ?>
                        </select>

                        <label for="price">Limit price ($ per unit):</label>
                        <input type="number" id="price" name="price" step="0.01" min="0.01" max="100000" placeholder="1.25" required>

                        <label for="quantity">Quantity (units):</label>
                        <input type="number" id="quantity" name="quantity" min="1" max="10000" required>

                        <button type="submit">Place order</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($userId !== null): ?>
            <section class="trade-section trade-active-orders" aria-labelledby="active-orders-heading">
                <h3 id="active-orders-heading">Your active orders</h3>
                <?php if (!$myOrders): ?>
                    <p>You have no orders in this market.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Side</th>
                                    <th>Price</th>
                                    <th>Quantity</th>
                                    <th>Remaining</th>
                                    <th>Status</th>
                                    <th>Placed</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myOrders as $order): ?>
                                    <tr>
                                        <td>#<?= (int) $order['order_id'] ?></td>
                                        <td><?= $order['order_type'] === 'bid' ? 'Bid' : 'Ask' ?></td>
                                        <td><?= h(formatMoney($order['limit_price'])) ?></td>
                                        <td><?= (int) $order['quantity'] ?></td>
                                        <td><?= (int) $order['remaining_quantity'] ?></td>
                                        <td><?= h($order['status']) ?></td>
                                        <td><?= h($order['order_datetime']) ?></td>
                                        <td>
                                            <?php if (in_array($order['status'], ['open', 'partially_filled'], true)): ?>
                                                <form method="post" action="trade.php?id=<?= (int) $marketId ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action" value="cancel">
                                                    <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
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
            </section>
        <?php endif; ?>
    </main>
</body>
</html>