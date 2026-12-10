-- Additive audit/checkout metadata. Existing ledger and service tables are unchanged.
CREATE TABLE IF NOT EXISTS topup_checkout_meta (
    order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    state VARCHAR(24) NOT NULL DEFAULT 'CREATING',
    reason VARCHAR(255) DEFAULT NULL,
    checkout_url TEXT DEFAULT NULL,
    provider_checkout_id VARCHAR(255) DEFAULT NULL,
    expected_charge DECIMAL(12,2) DEFAULT NULL,
    expires_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_checkout_order FOREIGN KEY (order_id) REFERENCES topup_orders(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
