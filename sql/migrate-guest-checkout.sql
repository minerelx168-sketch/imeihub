-- Additive: no member, credit, top-up or service-usage tables are changed.
CREATE TABLE IF NOT EXISTS guest_orders (
 public_id CHAR(26) PRIMARY KEY,
 idempotency_key CHAR(64) NOT NULL UNIQUE,
 request_hash CHAR(64) NOT NULL,
 service_code VARCHAR(32) NOT NULL,
 service_name VARCHAR(128) NOT NULL,
 provider_service VARCHAR(64) NOT NULL,
 provider_type VARCHAR(8) NOT NULL,
 details_encrypted MEDIUMTEXT NOT NULL,
 price_cents INT UNSIGNED NOT NULL,
 charge_cents INT UNSIGNED NOT NULL,
 method VARCHAR(8) NOT NULL,
 payment_status VARCHAR(24) NOT NULL DEFAULT 'pending',
 fulfillment_status VARCHAR(24) NOT NULL DEFAULT 'pending',
 account_id VARCHAR(64), product_id VARCHAR(64), mode VARCHAR(16),
 variant_id VARCHAR(64) UNIQUE, checkout_id VARCHAR(64) UNIQUE, checkout_url TEXT,
 payment_id VARCHAR(80) UNIQUE,
 provider_order_id VARCHAR(128), result_encrypted MEDIUMTEXT,
 analytics_context TEXT,
 analytics_visitor CHAR(64),
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 paid_at TIMESTAMP NULL, delivered_at TIMESTAMP NULL,
 submission_started_at TIMESTAMP NULL,
 last_checked_at TIMESTAMP NULL, last_error VARCHAR(128),
 KEY guest_work (last_checked_at,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS guest_crypto_invoices (
 public_id CHAR(26) PRIMARY KEY,
 destination CHAR(42) NOT NULL,
 contract_address CHAR(42) NOT NULL,
 token VARCHAR(8) NOT NULL,
 amount_e4 BIGINT UNSIGNED NOT NULL,
 start_block BIGINT UNSIGNED NOT NULL,
 scan_block BIGINT UNSIGNED NOT NULL,
 created_epoch BIGINT UNSIGNED NOT NULL,
 expires_epoch BIGINT UNSIGNED NOT NULL,
 confirmations_required INT UNSIGNED NOT NULL,
 tx_hash CHAR(66) UNIQUE,
 CONSTRAINT guest_crypto_order FOREIGN KEY(public_id) REFERENCES guest_orders(public_id),
 UNIQUE KEY guest_crypto_amount (destination,contract_address,amount_e4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS imeihub_ga4_events (
 transaction_id VARCHAR(80) PRIMARY KEY,
 state VARCHAR(16) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS guest_notifications (
 public_id CHAR(26) NOT NULL,
 phase VARCHAR(16) NOT NULL,
 state VARCHAR(16) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(public_id,phase)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS imeihub_ga4_member_context (
 public_id CHAR(26) PRIMARY KEY,
 context_json TEXT NOT NULL,
 visitor_hash CHAR(64) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
