<?php

const ENGINE_MAX_PRICE_CENTS = 10000000; // $100,000.00
const ENGINE_MAX_QUANTITY    = 10000;

function engineFormatCents(int $cents): string
{
    $sign = $cents < 0 ? '-' : '';
    $abs = abs($cents);
    return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
}

function engineCall(string $path, array $payload): array
{
    global $pdo;
    if (!($pdo instanceof PDO)) {
        error_log('engineCall: $pdo is not initialized');
        return ['ok' => false, 'error' => 'Trading is temporarily unavailable.'];
    }

    if ($path === '/orders') {
        return enginePlaceOrder($pdo, $payload);
    }
    if ($path === '/orders/cancel') {
        return engineCancelOrder($pdo, $payload);
    }
    return ['ok' => false, 'error' => 'Unknown trading action.'];
}

function enginePlaceOrder(PDO $pdo, array $req): array
{
    $userId     = (int) ($req['user_id'] ?? 0);
    $marketId   = (int) ($req['market_id'] ?? 0);
    $side       = (string) ($req['side'] ?? '');
    $priceCents = (int) ($req['price_cents'] ?? 0);
    $quantity   = (int) ($req['quantity'] ?? 0);

    if (!in_array($side, ['bid', 'ask'], true)) {
        return ['ok' => false, 'error' => "side must be 'bid' or 'ask'"];
    }
    if ($userId < 1 || $marketId < 1) {
        return ['ok' => false, 'error' => 'Invalid user or market.'];
    }
    if ($priceCents < 1 || $priceCents > ENGINE_MAX_PRICE_CENTS) {
        return ['ok' => false, 'error' => 'Price must be between $0.01 and $' . engineFormatCents(ENGINE_MAX_PRICE_CENTS) . '.'];
    }
    if ($quantity < 1 || $quantity > ENGINE_MAX_QUANTITY) {
        return ['ok' => false, 'error' => 'Quantity must be between 1 and ' . ENGINE_MAX_QUANTITY . '.'];
    }

    try {
        $pdo->beginTransaction();

        //Lock the market row to serialize all matching on this market.
        $stmt = $pdo->prepare(
            'SELECT (expiration_date > NOW()) AS is_open
             FROM Market
             WHERE market_id = ?
             FOR UPDATE'
        );
        $stmt->execute([$marketId]);
        $isOpen = $stmt->fetchColumn();
        if ($isOpen === false || (int) $isOpen !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Market not found or already expired.'];
        }

        //Lock the user row to serialize role and available-funds checks.
        $stmt = $pdo->prepare('SELECT role FROM `User` WHERE user_id = ? FOR UPDATE');
        $stmt->execute([$userId]);
        $role = $stmt->fetchColumn();
        $allowed = ($role === 'both')
            || ($role === 'buyer' && $side === 'bid')
            || ($role === 'seller' && $side === 'ask');
        if (!$allowed) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Your account role does not allow this type of order (buyers place bids, sellers place asks).'];
        }

        // Check available funds for bids (ledger sum minus open bid reservations).
        if ($side === 'bid') {
            $needed = $priceCents * $quantity;
            $stmt = $pdo->prepare(
                "SELECT CAST((
                    COALESCE((SELECT SUM(amount) FROM LedgerEntry WHERE user_id = ?), 0) -
                    COALESCE((SELECT SUM(remaining_quantity * limit_price)
                              FROM `Order`
                              WHERE user_id = ? AND order_type = 'bid'
                                AND status IN ('open', 'partially_filled')), 0)
                 ) * 100 AS SIGNED)"
            );
            $stmt->execute([$userId, $userId]);
            $available = (int) $stmt->fetchColumn();

            if ($needed > $available) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => sprintf(
                    'Insufficient funds: this order needs $%s but only $%s is available.',
                    engineFormatCents($needed),
                    engineFormatCents(max(0, $available))
                )];
            }
        }
        //Insert the incoming order to get its order_id.

        $stmt = $pdo->prepare(
            "INSERT INTO `Order`
                (user_id, market_id, order_type, limit_price, quantity, remaining_quantity, status, order_datetime)
             VALUES (?, ?, ?, CAST(? AS DECIMAL(12,2)), ?, ?, 'open', NOW())"
        );
        $stmt->execute([$userId, $marketId, $side, engineFormatCents($priceCents), $quantity, $quantity]);
        $orderId = (int) $pdo->lastInsertId();

        //Fetch opposing crossing orders in price-time priority.
        if ($side === 'bid') {
            $matchSql = "SELECT order_id, user_id, remaining_quantity,
                                CAST(ROUND(limit_price * 100) AS SIGNED) AS price_cents
                         FROM `Order`
                         WHERE market_id = ? AND order_type = 'ask'
                           AND status IN ('open', 'partially_filled') AND remaining_quantity > 0
                           AND limit_price <= CAST(? AS DECIMAL(12,2))
                         ORDER BY limit_price ASC, order_datetime ASC, order_id ASC
                         FOR UPDATE";
        } else {
            $matchSql = "SELECT order_id, user_id, remaining_quantity,
                                CAST(ROUND(limit_price * 100) AS SIGNED) AS price_cents
                         FROM `Order`
                         WHERE market_id = ? AND order_type = 'bid'
                           AND status IN ('open', 'partially_filled') AND remaining_quantity > 0
                           AND limit_price >= CAST(? AS DECIMAL(12,2))
                         ORDER BY limit_price DESC, order_datetime ASC, order_id ASC
                         FOR UPDATE";
        }
        $stmt = $pdo->prepare($matchSql);
        $stmt->execute([$marketId, engineFormatCents($priceCents)]);
        $makers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $updateOrder  = $pdo->prepare('UPDATE `Order` SET remaining_quantity = ?, status = ? WHERE order_id = ?');
        $insertSettle = $pdo->prepare(
            'INSERT INTO Settlement (settlement_date, bid_order_id, ask_order_id, price, quantity)
             VALUES (NOW(), ?, ?, CAST(? AS DECIMAL(12,2)), ?)'
        );
        $insertLedger = $pdo->prepare(
            'INSERT INTO LedgerEntry (user_id, amount, entry_datetime, entry_type)
             VALUES (?, CAST(? AS DECIMAL(12,2)), NOW(), ?)'
        );

        $remaining = $quantity;
        $fills = [];
        $selfTradeStop = false;

        foreach ($makers as $maker) {
            if ($remaining <= 0) {
                break;
            }
            $makerUserId = (int) $maker['user_id'];
            if ($makerUserId === $userId) {
                $selfTradeStop = true;
                break;
            }

            $makerOrderId = (int) $maker['order_id'];
            $makerRem     = (int) $maker['remaining_quantity'];
            $fillPrice    = (int) $maker['price_cents'];
            $qty          = min($remaining, $makerRem);

            $remaining -= $qty;
            $makerRem  -= $qty;

            $makerStatus = $makerRem === 0 ? 'filled' : 'partially_filled';
            $updateOrder->execute([$makerRem, $makerStatus, $makerOrderId]);

            if ($side === 'bid') {
                $bidOrderId = $orderId;      $askOrderId = $makerOrderId;
                $bidUserId  = $userId;       $askUserId  = $makerUserId;
            } else {
                $bidOrderId = $makerOrderId; $askOrderId = $orderId;
                $bidUserId  = $makerUserId;  $askUserId  = $userId;
            }

            $insertSettle->execute([$bidOrderId, $askOrderId, engineFormatCents($fillPrice), $qty]);

            $value = $fillPrice * $qty;
            $insertLedger->execute([$bidUserId, engineFormatCents(-$value), 'trade_buy']);
            $insertLedger->execute([$askUserId, engineFormatCents($value), 'trade_sell']);

            $fills[] = ['price_cents' => $fillPrice, 'quantity' => $qty];
        }

        $filled = $quantity - $remaining;
        if ($remaining === 0) {
            $status = 'filled';
        } elseif ($selfTradeStop) {
            $status = 'cancelled';
        } elseif ($filled > 0) {
            $status = 'partially_filled';
        } else {
            $status = 'open';
        }

        $updateOrder->execute([$remaining, $status, $orderId]);
        $pdo->commit();

        return [
            'ok' => true,
            'data' => [
                'order_id'           => $orderId,
                'status'             => $status,
                'filled_quantity'    => $filled,
                'remaining_quantity' => $remaining,
                'fills'              => $fills,
                'message'            => $selfTradeStop
                    ? 'Stopped before trading with your own resting order; the unfilled remainder was cancelled.'
                    : null,
            ],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('enginePlaceOrder failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not process that order. Please try again.'];
    }
}

function engineCancelOrder(PDO $pdo, array $req): array
{
    $userId  = (int) ($req['user_id'] ?? 0);
    $orderId = (int) ($req['order_id'] ?? 0);

    if ($userId < 1 || $orderId < 1) {
        return ['ok' => false, 'error' => 'Invalid user or order.'];
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT market_id FROM `Order`
             WHERE order_id = ? AND user_id = ? AND status IN ('open', 'partially_filled')"
        );
        $stmt->execute([$orderId, $userId]);
        $marketId = $stmt->fetchColumn();
        if ($marketId === false) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Order not found, not yours, or no longer open.'];
        }

        $lock = $pdo->prepare('SELECT market_id FROM Market WHERE market_id = ? FOR UPDATE');
        $lock->execute([(int) $marketId]);

        $upd = $pdo->prepare(
            "UPDATE `Order` SET status = 'cancelled'
             WHERE order_id = ? AND user_id = ? AND status IN ('open', 'partially_filled')"
        );
        $upd->execute([$orderId, $userId]);

        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Order not found, not yours, or no longer open.'];
        }

        $pdo->commit();
        return ['ok' => true, 'data' => ['order_id' => $orderId, 'status' => 'cancelled']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('engineCancelOrder failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not cancel that order. Please try again.'];
    }
}
