<?php
function parseWalletAmount($value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $parts = explode('.', trim($value), 2);
    $whole = $parts[0];
    $fraction = $parts[1] ?? '00';
    if (!ctype_digit($whole) || strlen($whole) > 10
        || !ctype_digit($fraction) || strlen($fraction) > 2) {
        return null;
    }

    $whole = ltrim($whole, '0');
    $fraction = str_pad($fraction, 2, '0');
    return $whole === '' && $fraction === '00' ? null : ($whole ?: '0') . '.' . $fraction;
}

function walletBalances(PDO $pdo, int $userId, string $limitPrice = '0.00', int $quantity = 1): array
{
    $stmt = $pdo->prepare("
        SELECT total, reserved, total - reserved AS available,
               total - reserved >= CAST(:price AS DECIMAL(12,2)) * CAST(:quantity AS SIGNED)
                   AS affordable
        FROM (
            SELECT
                (SELECT COALESCE(SUM(amount), 0.00) FROM LedgerEntry
                 WHERE user_id = :ledger_user_id) AS total,
                (SELECT COALESCE(SUM(limit_price * remaining_quantity), 0.00)
                 FROM `Order` WHERE user_id = :order_user_id AND order_type = 'bid'
                   AND status IN ('open', 'partially_filled') AND remaining_quantity > 0) AS reserved
        ) AS balances
    ");
    $stmt->bindValue(':price', $limitPrice);
    $stmt->bindValue(':quantity', $quantity, PDO::PARAM_INT);
    $stmt->bindValue(':ledger_user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':order_user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function beginWalletTransaction(PDO $pdo): void
{
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $pdo->beginTransaction();
}

function lockWalletUsers(PDO $pdo, array $userIds): void
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Wallet locks require an open transaction.');
    }

    sort($userIds, SORT_NUMERIC);
    $stmt = $pdo->prepare('SELECT user_id FROM `User` WHERE user_id = :user_id FOR UPDATE');
    foreach (array_unique($userIds) as $userId) {
        $stmt->execute(['user_id' => $userId]);
        if ($stmt->fetchColumn() === false) {
            throw new RuntimeException('Wallet account not found.');
        }
        $stmt->closeCursor();
    }
}

function postWalletTransfer(PDO $pdo, int $userId, string $action, string $amount): bool
{
    $amount = parseWalletAmount($amount);
    if ($amount === null || !in_array($action, ['deposit', 'withdrawal'], true)) {
        throw new InvalidArgumentException('Invalid wallet transfer.');
    }

    beginWalletTransaction($pdo);
    try {
        lockWalletUsers($pdo, [$userId]);

        if ($action === 'withdrawal' && !walletBalances($pdo, $userId, $amount)['affordable']) {
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare("
            INSERT INTO LedgerEntry (user_id, amount, entry_datetime, entry_type)
            VALUES (:user_id, :amount, CURRENT_TIMESTAMP, :entry_type)
        ");
        $stmt->execute([
            'user_id' => $userId,
            'amount' => $action === 'withdrawal' ? '-' . $amount : $amount,
            'entry_type' => $action,
        ]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// Call after updating both locked orders and inserting their settlement in the same transaction.
function postWalletSettlement(PDO $pdo, int $settlementId): void
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Settlement posting requires an open transaction.');
    }

    $stmt = $pdo->prepare("
        SELECT b.user_id AS buyer_id, a.user_id AS seller_id, s.price * s.quantity AS amount
        FROM Settlement AS s
        JOIN `Order` AS b ON b.order_id = s.bid_order_id
        JOIN `Order` AS a ON a.order_id = s.ask_order_id
        WHERE s.settlement_id = :settlement_id
    ");
    $stmt->execute(['settlement_id' => $settlementId]);
    $fill = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fill || ($amount = parseWalletAmount($fill['amount'])) === null) {
        throw new DomainException('Invalid settlement amount.');
    }
    if (!walletBalances($pdo, (int) $fill['buyer_id'], $amount)['affordable']) {
        throw new DomainException('Insufficient cash to settle the fill.');
    }

    $stmt = $pdo->prepare("
        INSERT INTO LedgerEntry (user_id, amount, entry_datetime, entry_type, settlement_id)
        VALUES (:buyer_id, :debit, CURRENT_TIMESTAMP, 'purchase', :bid_settlement_id),
               (:seller_id, :credit, CURRENT_TIMESTAMP, 'sale', :ask_settlement_id)
    ");
    $stmt->execute([
        'buyer_id' => $fill['buyer_id'],
        'debit' => '-' . $amount,
        'bid_settlement_id' => $settlementId,
        'seller_id' => $fill['seller_id'],
        'credit' => $amount,
        'ask_settlement_id' => $settlementId,
    ]);
}
