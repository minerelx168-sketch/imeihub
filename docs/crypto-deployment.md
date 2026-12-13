# Native crypto deposits — IMEIHub deployment draft

This extends the Whop draft with the native crypto flow from `unlockservice` main at `8491e2e650ba721198d27fc23055793aa8d318d7`. Whop continues to exclude crypto. Crypto is received and verified independently on BNB Smart Chain, then posted to the existing IMEIHub wallet ledger. No production configuration or wallet funds have been changed.

## Customer flow

1. Choose the Cryptocurrency card on the top-up page; its accessible popup opens. Enter $1–$3,000 plus USDT or USDC (Binance-Peg).
2. The server creates an owned invoice and snapshots the receiving address, token contract, chain, confirmation requirement and seven-day payment window.
3. The popup displays a locally generated receiving-address QR, copy controls and a four-decimal transfer amount, such as `25.0037`. Keep all four decimals. The QR encodes the address; the displayed token/network/amount must still be selected in the wallet.
4. “I have deposited my funds” checks status. A transaction ID is optional. The worker discovers transfers even after the browser closes; the page polls stored status.
5. Credit equals actual received tokens floored to cents: `24.7137` tokens credits `$24.71`, with no website fee or legacy Binance bonus. The fee helper explains the amount to withdraw when an exchange deducts its withdrawal fee.

New requests support USDT/USDC on **BNB Smart Chain only**, as in the source's compact deposit flow. They do not request TRON/ERC-20 payments. The balance, service purchasing logic, previously credited payments and historical ledger entries remain intact.

## Required deployment settings

```dotenv
CRYPTO_DEPOSITS_ENABLED=false
CRYPTO_DEPOSITS_ADDRESS=<IMEIHub-only BNB Smart Chain receiving address>
CRYPTO_BNB_RPC_URL=<HTTPS BSC RPC supporting eth_getLogs and finalized blocks>
CRYPTO_DEPOSITS_CONFIRMATIONS=15
```

Do not paste a private key or seed phrase: this integration only needs a public receiving address. **Use a receiving address dedicated to IMEIHub**, not the iUnlockMobile shared wallet. The two applications have separate invoice-code databases and cannot safely reserve codes across the same address/contract. Reusing a shared address would require a central invoice allocator, which is not part of this draft. This draft does not copy or change iUnlockMobile's receiving wallet.

The RPC URL may contain a provider credential; keep it server-side in `.env`/secrets. It must support chain ID 56, `eth_getTransactionReceipt`, `eth_getBlockByNumber` (including `finalized`) and complete `eth_getLogs` ranges. Public BNB dataseed endpoints disable `eth_getLogs`; therefore no default endpoint is silently selected. Invoice creation probes discovery before showing payment instructions.

1. Back up the database and deploy with new-request creation disabled.
2. Run the repository migration runner to apply `sql/migrate-crypto-deposits.sql`. Fresh `sql/schema.sql` also includes these tables. Existing balances are not rewritten.
3. Configure the dedicated address and RPC; do not expose secrets in Git.
4. Schedule the following every minute in the app environment; prevent overlapping jobs with the scheduler or `flock`:

   ```sh
   docker compose -f docker-compose.prod.yml exec -T app php scripts/crypto-reconcile.php
   ```

5. Run the tests and the staging acceptance below, then set `CRYPTO_DEPOSITS_ENABLED=true` and restart/recreate the app container. Whop can remain enabled independently: the payment chooser displays separate Whop and native Crypto options. Legacy Binance/direct-crypto choices are replaced for new requests.

## Verification and ownership

The PHP implementation ports the source's permanent sub-cent code reservations and matching rules. A receipt must carry an intact code, use the correct token/recipient/chain, be successful in its canonical block, be finalized with at least 15 confirmations, and have a block time strictly after invoice creation and within its seven-day transfer window. Receipt logs are read again from the RPC; discovery alone cannot grant credit.

A shared-wallet public TxID does not prove ownership. Code allocation is serialized and codes are never reused within overlapping amount bands, even after expiry. Shortfalls must preserve the code and stay within the smaller of $1 or 3% of the requested amount. Other plausible fee-paying invoices make the match ambiguous. Overpayments with the intact code are bounded by the source's $3 match band. Amounts with extra raw precision, rounded codes, ambiguous ownership, expired payments, or multiple incoming supported transfers in one transaction require review. They never automatically credit a guessed owner.

One transfer can fund one invoice, and one invoice can credit once. Transaction locks, unique TxIDs, SERIALIZABLE ledger writes and immutable ledger references protect concurrent/repeated settlement. Ledger credit and invoice completion commit together. Disabling new creation does not disable the worker for already-created requests.

The old `/api/topup/crypto-verify.php` can replay an already-credited historical payment for its owner. When the new feature is enabled, or once any new invoice exists, it rejects new bare-hash claims even if the feature is later disabled. Existing uncredited legacy TRON/BSC transfers need support reconciliation: do not tell customers to send again. These transfers are not deleted or silently credited. No automatic admin approval/refund command is included.

## Monitoring and review

```sql
SELECT public_id, user_id, token, requested_cents, amount_e4, status,
       scan_block, last_checked_epoch, last_error
FROM crypto_deposits
WHERE status <> 'credited'
ORDER BY last_checked_epoch;

SELECT tx_hash, reason, first_seen, last_seen
FROM crypto_review_transfers ORDER BY last_seen DESC;
```

Support should establish payer ownership independently before any manual ledger adjustment; a hash or nearby amount alone is insufficient. Keep the invoice reference and on-chain receipt as audit evidence. There is no automatic recovery for unsupported tokens/networks.

The worker reads at most 50 open invoices per invocation and five 200-block ranges per invoice. Cursor advancement occurs only after a whole finalized range is processed; provider failures, oversized/truncated responses or unsupported finality do not skip blocks. Monitor cursor lag and last-error fields and provision RPC/worker capacity accordingly. A request expires only after its full transfer window has been scanned, so a delayed worker can recover a timely transfer. No background process is started by merely deploying PHP files.

A user may create ten requests per day. There are 99 identifying codes in an overlapping amount band; exhaustion yields a review-only request without transfer instructions, as in the source's conservative fallback. Large-volume deployments should move to unique deposit addresses or a centralized allocator rather than reuse codes.

## Tests and acceptance

```sh
php scripts/test-crypto-deposits.php
# Use a disposable database named exactly imei_crypto_test, initialized from schema.sql:
DB_NAME=imei_crypto_test CRYPTO_DEPOSITS_ENABLED=true \
CRYPTO_DEPOSITS_ADDRESS=0x1111111111111111111111111111111111111111 \
php scripts/test-crypto-deposits.php --database
```

The database tests inject simulated RPC receipts; the address above is a fixture and must not be funded. Coverage includes net/floored credit, fee ambiguity, stolen/public hashes, wrong chain/token/recipient, removed/reorganized logs, failed receipts, finality, concurrent settlement, repeated settlement, permanent code reservation, and cursor recovery after a provider outage. Automatic discovery without a customer TxID is tested against the ledger.

Before production enablement, test the configured RPC and scheduled worker end to end, confirm the displayed QR decodes to the intended dedicated address, verify authenticated creation/status/check and cross-user access rejection in a browser, and check recovery after a worker restart. A real token transfer must be made separately by the owner; it has not been performed for this draft. The existing PHP application is MySQL-based; local database validation used MariaDB 11.8, so also run the tests on production's MySQL 8.4 staging database.

Rollback stops new requests with `CRYPTO_DEPOSITS_ENABLED=false`; keep the worker and RPC operational for outstanding requests. Do not delete either ledger rows or permanent code reservations. Do not re-enable the insecure bare-TxID claim path.

The vendor QR library is `qrcode-generator` 2.0.4 (MIT), bundled locally with its license; no receiving address is sent to a remote QR service. No Telegram/email alert integration or admin review UI is added by this draft; monitor the durable review queue and worker exit status.

References: source `docs/crypto-deposits.md`, `lib/payment-codes.ts`, `lib/payment-chain-provider.ts`, `lib/payment-verification.ts`; [BNB JSON-RPC endpoint limitations](https://docs.bnbchain.org/bnb-smart-chain/developers/json_rpc/json-rpc-endpoint/).

## Funding page UI checks

The funding page now displays separate Card, Apple Pay, Google Pay, Bank/local and Cryptocurrency cards when Whop and native crypto are enabled. Whop cards are presentation groups for the same checkout, not promises that each method is available for every customer. Selecting a group preserves the same idempotent quote for a given user/amount. Only configured provider methods are rendered; disabled providers are not shown as payable.

The crypto popup reuses the standalone deposit view, supports Escape/close and preserves its invoice on reopening. The server worker remains responsible for automatic discovery; opening or closing the popup never grants credit or starts a second deposit. The standalone `/topup/crypto.php?id=...` route is preserved. The funding page resumes an invoice with `?deposit=...`.

To run the mocked browser checks, install Playwright in the development environment and run `node scripts/test-funding-ui.cjs` with PHP available on PATH. Optional `PHP_BINARY` and `CHROMIUM_PATH` specify local runtimes. No real payment endpoint is called by these tests.

On environments without browser execution, `FUNDING_DOM_ONLY=1 node scripts/test-funding-ui.cjs` uses the development-only `happy-dom` dependency to verify interactions with mocked payments. This does not validate painted layout, native keyboard focus, or real wallet eligibility. The DOM mode, PHP lint and pure payment tests passed for the UI revision. The full Chromium run was blocked by the execution environment's Unix-socket policy; browser/mobile visual acceptance remains pending before deployment.
