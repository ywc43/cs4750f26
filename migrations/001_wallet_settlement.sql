ALTER TABLE LedgerEntry
    ADD COLUMN settlement_id INT NULL,
    ADD CONSTRAINT fk_ledger_settlement
        FOREIGN KEY (settlement_id) REFERENCES Settlement(settlement_id),
    ADD CONSTRAINT uq_ledger_settlement_type UNIQUE (settlement_id, entry_type);
