
-- Query 18: Delete a chat message

DELETE FROM ChatMessage
WHERE chat_message_id = 31
  AND sender_id = 16;


-- Query 19: Find a market-tag relationship to remove

SELECT
    mt.market_id,
    m.name AS market_name,
    mt.tag_id,
    t.tag_name
FROM MarketTag mt
JOIN Market m ON mt.market_id = m.market_id
JOIN Tag t ON mt.tag_id = t.tag_id
ORDER BY mt.market_id, mt.tag_id
LIMIT 5;

-- Query 19: Remove a tag from Market 1

DELETE FROM MarketTag
WHERE market_id = 1
  AND tag_id = 2;


-- Query 20: Delete a user's provider review

DELETE FROM ProviderReview
WHERE provider_review_id = 31
  AND user_id = 16;

