-- Query 14: Update User 16's profile

UPDATE `User`
SET
    username = 'test_trader_updated',
    email = 'updated_trader@example.com'
WHERE user_id = 16;


-- Query 15: Update an order's limit price

UPDATE `Order`
SET limit_price = 6.75
WHERE order_id = 97
  AND user_id = 16
  AND status = 'unfilled';

-- Query 16: Update order after a partial fill

UPDATE `Order`
SET
    remaining_quantity = remaining_quantity - 4,
    status = 'partially filled'
WHERE order_id = 97
  AND status = 'unfilled'
  AND remaining_quantity >= 4;


-- Query 17: Update a market's description

UPDATE Market
SET description = 'High-performance NVIDIA H100 GPU computing resources available for rental.'
WHERE market_id = 1;
