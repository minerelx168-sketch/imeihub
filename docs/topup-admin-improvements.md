# Whop checkout policy and admin reports (draft from main)

New non-crypto checkouts use **Whop only**. Card, Apple Pay / Google Pay and eligible Bank / Local all use the Whop gateway. The retired Lemon Squeezy creation path and its new Store/Variant settings have been removed from this draft. Unchanged legacy webhook/return files are retained solely for historical orders; no new payment method points to them. Native crypto/Binance keep their existing backend.

The Whop integration is ported from the existing IMEIHub payment draft (#140), with successful-credit allowance, expiry, failure audit, and admin reporting added here. This PR is based on main b1b79cb. Do not overwrite a server's uncommitted Whop/guest changes: reconcile that deployment first. The separate guest/GA4 work in #140 is not merged wholesale by this payment correction.

## Daily allowance

- $100 per member per calendar day, Asia/Bangkok by default (`TOPUP_DAILY_TIMEZONE`). Count positive successful TOPUP principal in both the existing TopUpOrder ledger format and the WhopOrder format. Pending/failed/expired attempts, fees, bonuses and admin adjustments do not consume allowance. Native crypto/Binance remain outside the non-crypto cap.
- Recheck under the user-row lock immediately before first Whop credit. Concurrent payments above the cap stay PAID with a review reason and no extra credit. The owner must refund/reconcile them through Whop; there is no automatic next-day credit.
- Refunds do not reopen daily allowance. Whop authoritative refund/dispute updates use append-only adjustment entries, including negative balances if refunded funds were already spent. Replays are idempotent; dispute restoration is not a new top-up. Service debit/refund functions and membership logic are unchanged.

## 30-minute expiry

- Local checkout deadline is creation + 30 minutes. Expired attempts remain in history, cannot be resumed, and do not reserve allowance.
- Whop API version `2026-11-13-1` / SDK `@whop/sdk@2.8.1` does **not** expose `expires_at` on CreateCheckoutConfigurationsRequest. Do not invent that parameter or promise a provider-native timer.
- Run `php scripts/expire-topups.php --watch` continuously under the process supervisor. The worker checks every second, sets the dedicated variant stock to zero (unlimited_stock=false), and DELETEs its checkout configuration. The SDK documents that deletion invalidates its checkout URL. It never cancels a payment or membership.
- Remote invalidation completes when Whop confirms those calls, not at a mathematically exact deadline. Worker downtime, API errors and backlog can delay remote closure. Failed closures remain visible in Admin and retry; local admission/credit checks still enforce the deadline. A one-shot command is available for scheduled/manual sweeps.
- Use authoritative `paid_at`: payments collected before the deadline may settle after a delayed webhook. Payments collected late or without a valid timestamp are held for review/refund, never silently discarded.
- Previously created Whop orders are eligible for closure when their IDs are present in `whop_orders`. Unknown IDs or an unmatched production schema need an explicit backfill/review; this draft cannot revoke unidentified links.

## Deployment preparation

1. Apply additive migrations before code: `migrate-topup-checkout-policy.sql`, `migrate-whop.sql`, and `migrate-z-whop-checkout-closure.sql`. Use the existing migration runner; fresh schema.sql includes all three. Back up first. No changes to existing ledger/service columns.
2. Set `WHOP_ENABLED=true`, `WHOP_MODE=live` (or sandbox with matching credentials), `WHOP_ACCOUNT_ID`, `WHOP_PRODUCT_ID`, `WHOP_API_KEY`, `WHOP_WEBHOOK_SECRET`, and HTTPS `APP_URL`. The IMEIHub account/product defaults come from the earlier draft. Keys and webhook secret stay in server environment, never source/frontend.
3. Configure Whop webhook URL `https://imeihub.net/api/webhooks/whop.php` for payment/refund/dispute events, with access to retrieve authoritative payments. The dedicated inbox stores signed events before processing. Enable variant create/update and checkout configuration create/delete permissions for expiry.
4. Run the continuous expiry worker and run `php scripts/whop-reconcile.php` periodically to retry events and reconcile missing notifications/refunds. Keep these workers running even if new checkout creation is disabled. Verify behavior in the Whop sandbox before production.
5. Bank/Local stays hidden by default. Put only merchant-confirmed Whop supported country codes in `TOPUP_LOCAL_COUNTRIES`. Thailand and unknown country are always hidden/rejected. Configure local server GeoIP (`GEOIP_COUNTRY_CODE`), or exact trusted ingress peer IPs in `TOPUP_TRUSTED_GEO_PROXIES` where ingress overwrites CF-IPCountry. No query/body/untrusted country header is accepted. Whop determines actual method availability by device, billing and account eligibility at checkout.
6. The legacy shared Lemon Squeezy static buy links are no longer emitted by the site. Disable any externally published old links at that provider if they remain accessible. No Lemon Squeezy API setup is required for new checkout.

## Admin

Read-only all-status top-up totals, filters and pagination; failed attempts/review reasons; Whop signed-event/API evidence; pending Whop verification inbox; wallet-to-ledger comparison. All-service report covers stored service_usages across all members, including free/bot-created records. Anonymous cache hits are not a complete activity log and cannot be reconstructed without adding backend logging. Date filters use the DB session timezone, while daily allowance uses the stated business timezone.

## Validation

Tests use isolated MariaDB databases, mocked authoritative Whop API responses, signed webhook verification fixtures, and local HTTP requests. No real provider checkout/payment/refund or customer service request is submitted. Validation passed: 154 assertions (39 general policy, 29 existing ledger/service, 26 Whop policy/expiry/concurrency, 45 Whop signature/binding/refund, 15 HTTP checks), plus PHP syntax checks on 135 files. There has been no visual browser/device test.

- `scripts/test-topup-policy.php`: dedicated `imeihub_policy_test` DB.
- `scripts/test-whop-policy.php`: same disposable DB, WHOP_ENABLED=true, dummy API/signing keys, HTTPS APP_URL. Tests Whop daily counts, races, expiry calls/retries, late payments and failures.
- `scripts/test-whop.php --database`: separate `_whop_test` DB, same dummy environment; signature/binding/refund/dispute tests.
- `scripts/run-tests.php`: disposable `_test` DB; existing ledger and service regression tests.
- `scripts/test-topup-http.php`: local PHP server at 127.0.0.1:33309 using `imeihub_policy_test`, WHOP_ENABLED=false, empty API key. Verifies report authorization, retired-method rejection and no live provider calls.

Source contract checked against the official `@whop/sdk@2.8.1` npm package: variants PATCH, checkoutConfigurations DELETE, Payment.paid_at, and signed webhook behavior. See https://www.npmjs.com/package/@whop/sdk and https://docs.whop.com/api-reference.
