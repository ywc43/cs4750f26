
-- Query 1: Browse all markets with provider and category information

SELECT
    m.market_id,
    m.name,
    m.resource_type,
    m.quantity,
    m.rental_duration,
    p.provider_name,
    c.name AS category
FROM Market m
JOIN Provider p ON m.provider_id = p.provider_id
JOIN Category c ON m.category_id = c.category_id;


-- Query 2: Search markets by resource type or keyword

SELECT
    market_id,
    name,
    resource_type,
    quantity,
    rental_duration
FROM Market
WHERE name LIKE '%GPU%'
   OR resource_type LIKE '%GPU%';


-- Query 3: View the order book for Market 1

SELECT
    order_id,
    order_type,
    limit_price,
    quantity,
    remaining_quantity,
    status,
    order_datetime
FROM `Order`
WHERE market_id = 1
  AND status IN ('unfilled', 'partially filled')
ORDER BY
    order_type,
    CASE WHEN order_type = 'bid' THEN limit_price END DESC,
    CASE WHEN order_type = 'ask' THEN limit_price END ASC;


-- Query 4: View open orders for User 1

SELECT
    o.order_id,
    m.name AS market_name,
    o.order_type,
    o.limit_price,
    o.quantity,
    o.remaining_quantity,
    o.status,
    o.order_datetime
FROM `Order` o
JOIN Market m ON o.market_id = m.market_id
WHERE o.user_id = 1
  AND o.status IN ('unfilled', 'partially filled')
ORDER BY o.order_datetime DESC;


-- Query 5: View trade history for User 1

SELECT
    s.settlement_id,
    m.name AS market_name,
    CASE
        WHEN b.user_id = 1 THEN 'buyer'
        ELSE 'seller'
    END AS trade_role,
    s.price,
    s.quantity,
    s.price * s.quantity AS total_value,
    s.settlement_date
FROM Settlement s
JOIN `Order` b ON s.bid_order_id = b.order_id
JOIN `Order` a ON s.ask_order_id = a.order_id
JOIN Market m ON b.market_id = m.market_id
WHERE b.user_id = 1
   OR a.user_id = 1
ORDER BY s.settlement_date DESC;


-- Query 6: Calculate User 1's account balance

SELECT
    u.user_id,
    u.username,
    COALESCE((
        SELECT SUM(
            CASE
                WHEN l.entry_type = 'deposit' THEN l.amount
                WHEN l.entry_type = 'withdrawal' THEN -l.amount
                ELSE 0
            END
        )
        FROM LedgerEntry l
        WHERE l.user_id = u.user_id
    ), 0)
    +
    COALESCE((
        SELECT SUM(
            CASE
                WHEN a.user_id = u.user_id THEN s.price * s.quantity
                WHEN b.user_id = u.user_id THEN -s.price * s.quantity
                ELSE 0
            END
        )
        FROM Settlement s
        JOIN `Order` b ON s.bid_order_id = b.order_id
        JOIN `Order` a ON s.ask_order_id = a.order_id
        WHERE b.user_id = u.user_id
           OR a.user_id = u.user_id
    ), 0) AS account_balance
FROM `User` u
WHERE u.user_id = 1;


-- Query 7: View provider ratings and average rating

SELECT
    p.provider_id,
    p.provider_name,
    ROUND(AVG(r.rating), 2) AS average_rating,
    COUNT(r.provider_review_id) AS total_reviews
FROM Provider p
LEFT JOIN ProviderReview r
    ON p.provider_id = r.provider_id
GROUP BY p.provider_id, p.provider_name
ORDER BY average_rating DESC;


-- Query 8: View reviews for Market 1

SELECT
    r.market_review_id,
    u.username,
    r.rating,
    r.comment,
    r.review_datetime
FROM MarketReview r
JOIN `User` u ON r.user_id = u.user_id
WHERE r.market_id = 1
ORDER BY r.review_datetime DESC;

