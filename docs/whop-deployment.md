# IMEIHub Whop payment integration — deployment draft

Prepared 2 December 2026 (Asia/Bangkok). Do not enable checkout until the staging acceptance steps below are complete. This branch is not deployed and contains no live credentials.

## What changes

The PHP application keeps its existing wallet and paid IMEI lookup flow. Whop adds a hosted top-up checkout, not a new IMEI provider or a guest purchase flow. The architecture follows unlockservice's server-priced checkout, per-order hidden variant, authoritative payment verification and idempotent fulfillment, adapted to IMEIHub's PDO ledger.

With `WHOP_ENABLED=true`, `/topup.php` offers one Whop checkout covering the account's available cards, wallets and local payment methods. Both `crypto` and `crypto_subscription` are explicitly excluded at variant and checkout levels and rejected during settlement. No financing/local-method exclusions are copied from the old application. Whop still controls eligibility by account, country, amount and currency; this does not enable an unapproved PayPal account or guarantee every method for every buyer.

The requested wallet credit is $1–$500 USD, plus a 5% fee calculated in integer cents. Example: $10 credit costs $10.50 before any checkout tax/provider/FX fees. Tax never becomes wallet credit. Checkout shows final charges. Only a verified paid payment can credit the wallet; redirect/query-string success is never proof of payment.

New checkout UI switches away from the old providers only when the flag is enabled. Native crypto is now a separate optional integration: see [crypto-deployment.md](crypto-deployment.md). With CRYPTO_DEPOSITS_ENABLED=true, the chooser offers native BNB deposits alongside Whop. Whop still excludes both crypto types. Historical provider settlement remains available, but new bare-TxID crypto claims are blocked once the invoice flow is enabled or has history.

## Configuration

Set these values only in the server's protected `.env` or secret manager. Never commit the API key or webhook secret.

```dotenv
APP_URL=https://imeihub.net
WHOP_ENABLED=false
WHOP_MODE=live
WHOP_ACCOUNT_ID=biz_FKv268M0W1G8LW
WHOP_PRODUCT_ID=prod_l7JBBTJg06HZS
WHOP_API_KEY=<IMEIHub account API key>
WHOP_WEBHOOK_SECRET=<literal secret issued for this webhook endpoint>
```

The API key and webhook signing secret are different secrets. Use separate sandbox credentials/account/product IDs with `WHOP_MODE=sandbox` in staging. Never point staging at the production database.

HTTP API and webhook payloads must be pinned to **2026-11-13-1**. The integration uses `/api/v1/variants`, `variant_id`, and the Money object shape from the official Whop SDK 2.8.1. Do not substitute the older plan field names.

Required API permissions: read payments, create/read variants, create/read checkout configurations. Webhook creation/management permissions are needed only when creating the endpoint. The server requires PHP 8.4, cURL, PDO MySQL and ctype. The production Docker configuration already loads `.env`.

## Deploy

1. Back up the database. Deploy this draft with `WHOP_ENABLED=false`.
2. Apply `sql/migrate-whop.sql` to the application database using the existing migration runner. For example, inside the deployed application environment:

   ```sh
   bash scripts/migrate.sh
   ```

   On a fresh install, `sql/schema.sql` includes both new tables. The migration is repeatable. No existing ledger entries are changed.
3. Create a Whop webhook for the IMEIHub account:
   - URL: `https://imeihub.net/api/webhooks/whop.php`
   - Payload API version date: `2026-11-13-1`
   - Subscribe to available `payment.*`, `refund.*`, `dispute.*`, `dispute_alert.*`, and `resolution_center_case.*` lifecycle events.
   - Copy the endpoint's literal signing secret to `WHOP_WEBHOOK_SECRET`. Do not decode or strip its prefix.
4. Run reconciliation every minute, using the production application's PHP/container environment. Avoid overlapping scheduled jobs with `flock` or the scheduler's concurrency setting:

   ```sh
   docker compose -f docker-compose.prod.yml exec -T app php scripts/whop-reconcile.php
   ```

   Keep this scheduled even when new checkout creation is disabled. It retries queued webhooks and checks existing orders for delayed payments/refunds/disputes. It scans 100 oldest-checked orders per invocation; at larger volumes increase scheduling capacity and monitor the oldest `last_checked_at`.
5. Complete staging acceptance below. Set `WHOP_ENABLED=true` and restart/recreate the app container so its environment reloads. Confirm `/topup.php` shows Whop and a newly generated checkout excludes both crypto types.

## Acceptance and recovery

Run:

```sh
php scripts/test-whop.php
# Dedicated disposable database ending in _whop_test, initialized from schema.sql:
DB_NAME=imei_whop_test WHOP_ENABLED=true WHOP_API_KEY=test WHOP_WEBHOOK_SECRET=ws_test APP_URL=https://imeihub.net php scripts/test-whop.php --database
```

The database test injects provider responses and never charges a card. Run normal project tests separately in a complete application checkout.

Before production enablement, exercise sandbox checkout and a signed webhook delivery through the actual public endpoint, including delayed local payment, duplicate deliveries, retry after checkout timeout, wrong account/amount, partial/full refund, and dispute loss/win. Verify tax-inclusive and tax-exclusive payments and adaptive FX for the account's enabled methods. These real payment/FX flows have not been exercised by this draft.

Reconciliation uses fresh provider state, unique order/payment IDs, named locks and SERIALIZABLE ledger transactions. Refunds proportionally reverse wallet credit (not the fee); disputes hold credit until a confirmed win. A refund after spending can produce a negative balance so refunded money cannot fund new reports. All adjustments are append-only. Existing paid service results are not deleted or rerun.

Operational checks:

```sql
SELECT event_id, payment_id, attempts, last_error
FROM whop_events WHERE processed_at IS NULL;
SELECT public_id, payment_id, last_error, last_checked_at
FROM whop_orders WHERE last_error IS NOT NULL;
```

A second successful payment for one order is blocked from crediting twice and requires manual review/refund in Whop. Unexpected currency, amount, promotion, account, product or checkout binding remains uncredited and requires review. Failed/abandoned attempts remain pending locally to permit later authoritative success; do not infer a charge from that status. Unknown provider states do not create credit.

Rollback: set `WHOP_ENABLED=false` to stop offering new Whop top-ups. Keep the webhook, credentials, database tables and reconciliation running for already-created payments. Do not delete ledger entries or restore an old database over later payments.

## Validation recorded for this draft

- Supplied IMEIHub key authenticated `GET /payments?first=1` successfully.
- Existing product/account verified through the API.
- Created checkout configuration `ch_YQ3ZoO76EPkUfH1` against the existing hidden **stock-zero** placeholder `plan_Dff41lFZ819Ms`; effective configuration includes platform defaults and excludes both crypto types. This was not a payment and cannot sell the stock-zero placeholder.
- PHP lint and focused unit/database tests were run locally. The database tests use MariaDB 11.8; production's MySQL 8.4 should also run them before enablement.
- No production database migration, webhook registration, secret installation, merge or deployment was performed.

References: [Whop API documentation](https://docs.whop.com/api-reference), [official Whop TypeScript SDK](https://www.npmjs.com/package/@whop/sdk).
