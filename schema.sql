/* old schema
CREATE TABLE "User"(user_id INTEGER PRIMARY KEY, username TEXT NOT NULL UNIQUE, email TEXT NOT NULL UNIQUE, password TEXT NOT NULL, join_date DATE NOT NULL, role TEXT NOT NULL);
CREATE TABLE Provider(provider_id INTEGER PRIMARY KEY, provider_name TEXT NOT NULL UNIQUE);
CREATE TABLE Category(category_id INTEGER PRIMARY KEY, ticker TEXT NOT NULL UNIQUE, name TEXT NOT NULL);
CREATE TABLE Market(market_id INTEGER PRIMARY KEY, name TEXT NOT NULL, description TEXT, resource_type TEXT NOT NULL, quantity INTEGER NOT NULL, rental_duration INTEGER NOT NULL, creation_date DATE NOT NULL, expiration_date DATE NOT NULL, category_id INTEGER NOT NULL REFERENCES Category, user_id INTEGER NOT NULL REFERENCES "User", provider_id INTEGER NOT NULL REFERENCES Provider);
CREATE TABLE "Order"(order_id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES "User", market_id INTEGER NOT NULL REFERENCES Market, order_type TEXT NOT NULL, limit_price NUMERIC NOT NULL, quantity INTEGER NOT NULL, remaining_quantity INTEGER NOT NULL, status TEXT NOT NULL, order_datetime DATETIME NOT NULL);
CREATE TABLE Settlement(settlement_id INTEGER PRIMARY KEY, settlement_date DATE NOT NULL, bid_order_id INTEGER NOT NULL REFERENCES "Order", ask_order_id INTEGER NOT NULL REFERENCES "Order", price NUMERIC NOT NULL, quantity INTEGER NOT NULL);
CREATE TABLE LedgerEntry(ledger_entry_id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES "User", amount NUMERIC NOT NULL, entry_datetime DATETIME NOT NULL, entry_type TEXT NOT NULL);
CREATE TABLE ProviderReview(provider_review_id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES "User", provider_id INTEGER NOT NULL REFERENCES Provider, rating INTEGER NOT NULL, comment TEXT, review_datetime DATETIME NOT NULL);
CREATE TABLE MarketReview(market_review_id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES "User", market_id INTEGER NOT NULL REFERENCES Market, rating INTEGER NOT NULL, comment TEXT, review_datetime DATETIME NOT NULL);
CREATE TABLE ChatMessage(chat_message_id INTEGER PRIMARY KEY, sender_id INTEGER NOT NULL REFERENCES "User", recipient_id INTEGER NOT NULL REFERENCES "User", message TEXT NOT NULL, message_datetime DATETIME NOT NULL);
CREATE TABLE Tag(tag_id INTEGER PRIMARY KEY, tag_name TEXT NOT NULL UNIQUE);
CREATE TABLE MarketTag(tag_id INTEGER NOT NULL REFERENCES Tag, market_id INTEGER NOT NULL REFERENCES Market, PRIMARY KEY(tag_id,market_id));
*/

-- CS 4750: Compute Market
-- Milestone 2 - Database Setup


-- 1. CREATE DATABASE

CREATE DATABASE IF NOT EXISTS compute_market;

USE compute_market;


-- 2. CREATE TABLES

-- Table 1: User
CREATE TABLE `User` (
    user_id INT AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    join_date DATETIME NOT NULL,
    role VARCHAR(20) NOT NULL,

    CONSTRAINT chk_user_role
        CHECK (role IN ('buyer', 'seller', 'both')),
    PRIMARY KEY (user_id)
);


-- Table 2: Category
CREATE TABLE Category (
    category_id INT AUTO_INCREMENT,
    ticker VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    PRIMARY KEY (category_id)

);


-- Table 3: Provider
CREATE TABLE Provider (
    provider_id INT AUTO_INCREMENT,
    provider_name VARCHAR(100) NOT NULL UNIQUE,

    PRIMARY KEY (provider_id)
);

-- Table 4: Market
CREATE TABLE Market (
    market_id INT AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    resource_type VARCHAR(100) NOT NULL,
    quantity INT NOT NULL,
    rental_duration INT NOT NULL,
    creation_date DATETIME NOT NULL,
    expiration_date DATETIME NOT NULL,
    category_id INT NOT NULL,
    user_id INT NOT NULL,
    provider_id INT NOT NULL,

    CONSTRAINT chk_market_valid_listing
        CHECK (
            quantity > 0
            AND rental_duration > 0
            AND expiration_date > creation_date
        ),
    PRIMARY KEY (market_id),

    FOREIGN KEY (category_id)
        REFERENCES Category(category_id),

    FOREIGN KEY (user_id)
        REFERENCES `User`(user_id),

    FOREIGN KEY (provider_id)
        REFERENCES Provider(provider_id)

);


DELIMITER //
CREATE TRIGGER trg_market_seller_before_insert
BEFORE INSERT ON Market
FOR EACH ROW
BEGIN
    DECLARE owner_role VARCHAR(20);

    SELECT role
    INTO owner_role
    FROM `User`
    WHERE user_id = NEW.user_id;

    IF owner_role IS NULL OR owner_role NOT IN ('seller', 'both') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Market owner must have a seller role';
    END IF;
END//
DELIMITER ;


-- Table 5: Order
CREATE TABLE `Order` (
    order_id INT AUTO_INCREMENT,
    user_id INT NOT NULL,
    market_id INT NOT NULL,
    order_type VARCHAR(10) NOT NULL,
    limit_price DECIMAL(12,2) NOT NULL,
    quantity INT NOT NULL,
    remaining_quantity INT NOT NULL,
    status VARCHAR(30) NOT NULL,
    order_datetime DATETIME NOT NULL,

    PRIMARY KEY (order_id),

    FOREIGN KEY (user_id)
        REFERENCES `User`(user_id),

    FOREIGN KEY (market_id)
        REFERENCES Market(market_id)

);

-- Table 6: Settlement
CREATE TABLE Settlement (
    settlement_id INT AUTO_INCREMENT,
    settlement_date DATETIME NOT NULL,
    bid_order_id INT NOT NULL,
    ask_order_id INT NOT NULL,
    price DECIMAL(12,2) NOT NULL,
    quantity INT NOT NULL,

    PRIMARY KEY (settlement_id),

    FOREIGN KEY (bid_order_id)
        REFERENCES `Order`(order_id),

    FOREIGN KEY (ask_order_id)
        REFERENCES `Order`(order_id)

);

-- Table 7: LedgerEntry
CREATE TABLE LedgerEntry (
    ledger_entry_id INT AUTO_INCREMENT,
    user_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    entry_datetime DATETIME NOT NULL,
    entry_type VARCHAR(30) NOT NULL,
    settlement_id INT NULL,

    PRIMARY KEY (ledger_entry_id),

    FOREIGN KEY (user_id)
        REFERENCES `User`(user_id),

    CONSTRAINT fk_ledger_settlement
        FOREIGN KEY (settlement_id) REFERENCES Settlement(settlement_id),
    CONSTRAINT uq_ledger_settlement_type UNIQUE (settlement_id, entry_type)
);

-- Table 8: ProviderReview
CREATE TABLE ProviderReview (
    provider_review_id INT AUTO_INCREMENT,
    user_id INT NOT NULL,
    provider_id INT NOT NULL,
    rating INT NOT NULL,
    comment TEXT,
    review_datetime DATETIME NOT NULL,

    PRIMARY KEY (provider_review_id),

    FOREIGN KEY (user_id)
        REFERENCES `User`(user_id),

    FOREIGN KEY (provider_id)
        REFERENCES Provider(provider_id)

);

-- Table 9: MarketReview
CREATE TABLE MarketReview (
    market_review_id INT AUTO_INCREMENT,
    user_id INT NOT NULL,
    market_id INT NOT NULL,
    rating INT NOT NULL,
    comment TEXT,
    review_datetime DATETIME NOT NULL,

    PRIMARY KEY (market_review_id),

    FOREIGN KEY (user_id)
        REFERENCES `User`(user_id),

    FOREIGN KEY (market_id)
        REFERENCES Market(market_id)



);

-- Table 10: ChatMessage
CREATE TABLE ChatMessage (
    chat_message_id INT AUTO_INCREMENT,
    sender_id INT NOT NULL,
    recipient_id INT NOT NULL,
    message TEXT NOT NULL,
    message_datetime DATETIME NOT NULL,

    PRIMARY KEY (chat_message_id),

    FOREIGN KEY (sender_id)
        REFERENCES `User`(user_id),

    FOREIGN KEY (recipient_id)
        REFERENCES `User`(user_id)



);

-- Table 11: Tag
CREATE TABLE Tag (
    tag_id INT AUTO_INCREMENT,
    tag_name VARCHAR(100) NOT NULL UNIQUE,

    PRIMARY KEY (tag_id)



);

-- Table 12: MarketTag
CREATE TABLE MarketTag (
    tag_id INT NOT NULL,
    market_id INT NOT NULL,

    PRIMARY KEY (tag_id, market_id),

    FOREIGN KEY (tag_id)
        REFERENCES Tag(tag_id),

    FOREIGN KEY (market_id)
        REFERENCES Market(market_id)



);