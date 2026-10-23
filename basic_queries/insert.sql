
-- Query 9: Register a new user

INSERT INTO `User` (username, email, password, join_date, role)
VALUES (
    'test_trader',
    'test_trader@example.com',
    '$2y$10$example_hash_for_testing_only',
    NOW(),
    'both'
);


-- Query 10: Place a buy order

INSERT INTO `Order` (
    user_id,
    market_id,
    order_type,
    limit_price,
    quantity,
    remaining_quantity,
    status,
    order_datetime
)
VALUES (
    16,
    1,
    'bid',
    6.50,
    10,
    10,
    'unfilled',
    NOW()
);


-- Query 11: Deposit funds into User 16's account

INSERT INTO LedgerEntry (
    user_id,
    amount,
    entry_datetime,
    entry_type
)
VALUES (
    16,
    500.00,
    NOW(),
    'deposit'
);


-- Query 12: Submit a provider review

INSERT INTO ProviderReview (
    user_id,
    provider_id,
    rating,
    comment,
    review_datetime
)
VALUES (
    16,
    1,
    5,
    'Reliable GPU performance and good availability.',
    NOW()
);


-- Query 13: Send a chat message

INSERT INTO ChatMessage (
    sender_id,
    recipient_id,
    message,
    message_datetime
)
VALUES (
    16,
    1,
    'Hi, is your GPU computing capacity still available?',
    NOW()
);
