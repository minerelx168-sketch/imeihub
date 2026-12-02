CREATE TABLE IF NOT EXISTS crypto_deposits (
 public_id CHAR(26) NOT NULL PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 idempotency_key CHAR(64) NOT NULL UNIQUE,
 chain_id INT NOT NULL DEFAULT 56,
 token VARCHAR(8) NOT NULL,
 contract_address CHAR(42) NOT NULL,
 destination CHAR(42) NOT NULL,
 requested_cents INT UNSIGNED NOT NULL,
 amount_e4 BIGINT UNSIGNED DEFAULT NULL,
 confirmations_required INT UNSIGNED NOT NULL,
 start_block BIGINT UNSIGNED NOT NULL,
 scan_block BIGINT UNSIGNED NOT NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'pending',
 tx_hash CHAR(66) DEFAULT NULL UNIQUE,
 credited_cents INT UNSIGNED DEFAULT NULL,
 confirmations INT UNSIGNED NOT NULL DEFAULT 0,
 created_epoch BIGINT UNSIGNED NOT NULL,
 expires_epoch BIGINT UNSIGNED NOT NULL,
 last_checked_epoch BIGINT UNSIGNED NOT NULL DEFAULT 0,
 last_error VARCHAR(128) DEFAULT NULL,
 KEY crypto_route (destination,contract_address,amount_e4),
 KEY crypto_worker (status,last_checked_epoch),
 CONSTRAINT crypto_deposit_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT,
 CONSTRAINT crypto_deposit_order FOREIGN KEY(public_id) REFERENCES topup_orders(public_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS crypto_review_transfers (
 tx_hash CHAR(66) NOT NULL PRIMARY KEY,
 reason VARCHAR(128) NOT NULL,
 first_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
