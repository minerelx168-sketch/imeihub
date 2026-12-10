# Top-up policy and admin reports (draft from main)

Base: b1b79cbddac4e2ded0f3fa807181ca69a594dae9. This branch uses the existing main payment providers (Lemon Squeezy and native crypto/Binance), not the separate unmerged Whop draft. Do not deploy over a server with uncommitted Whop changes without reconciling those changes first.

## Behavior

- $100 per user per calendar day in Asia/Bangkok (configurable TOPUP_DAILY_TIMEZONE). Counts positive USD TOPUP ledger entries linked to non-crypto orders, using the credit timestamp. Pending/failed/expired orders, fees, bonuses and admin adjustments do not consume allowance. Historical successful credits still count after an order is later refunded; refunds do not reopen allowance.
- Crypto and Binance remain outside the pre-existing non-crypto allowance intent. Service deduction/refund functions, membership, and existing balances are unchanged.
- Multiple pending checkouts do not reserve allowance. Settlement rechecks the cap under the existing user row lock. Verified money received beyond the cap or after expiry stays PAID with an admin review reason, without credit. The owner must investigate/refund via the original provider; no automatic refund or next-day credit is attempted.
- New Lemon Squeezy checkouts use the API with expires_at (30 minutes from local order creation). Their provider URLs expire; static legacy buy links cannot be remotely revoked by this code. Old pending local rows expire but old shared provider buy links require provider/operator cleanup. Never advertise those old static links after deploying.
- Stripe checkout creation has a 30-minute timeout; Binance creation includes orderExpireTime. Native crypto is verified on-chain as before and has no generated checkout to expire. Direct PayPal is not enabled in main's payment-method configuration; no 30-minute provider cancellation guarantee is made for an operator switching to native PayPal later.
- Admin reports are read-only, paginated and require the existing admin gate. Failed attempts remain stored, and signed-webhook absence is shown as missing evidence rather than a fraud accusation. Direct crypto does not require a webhook.
- All service usage covers service_usages across all members/services including free and bot-created records. Anonymous cache hits are not a complete activity log and cannot be reconstructed without adding backend logging, which is outside this UI change.

## Deploy preparation

1. Back up and apply sql/migrate-topup-checkout-policy.sql to the existing DB before deploying code, using the normal migration runner. This adds only metadata, not ledger or service columns. Fresh installs include it in schema.sql.
2. Set LEMONSQUEEZY_STORE_ID and LEMONSQUEEZY_TOPUP_VARIANT_ID to numeric IDs for a dedicated **one-time USD** product. Keep the existing API key and webhook secret server-side. Static product UUID buy links cannot provide expiry, so missing API settings block new checkout creation rather than creating unexpiring links.
3. Configure cron every minute: `php /path/to/imeihub/scripts/expire-topups.php`. Provider expiry is enforced at the deadline; local rows are updated by cron and on customer top-up/status requests. Admin reports display expired state immediately without database mutation.
4. Bank/local is fail-closed by default. After confirming ACH is enabled for this merchant, set TOPUP_LOCAL_COUNTRIES=US. Countries other than the currently integrated US support (including TH) and unknown country are hidden and rejected by the creation endpoint. Configure local GeoIP GEOIP_COUNTRY_CODE, or exact trusted ingress peer IPs in TOPUP_TRUSTED_GEO_PROXIES with ingress overwriting CF-IPCountry. Do not pass client-supplied geo headers through trusted proxies.
5. Wallet/card/local category buttons open the same hosted checkout; provider eligibility decides the actual available methods (device, billing country, merchant configuration). PayPal remains inside the wallet group; Binance remains inside crypto. No new gateway/account is activated by this UI.
6. Test API-created checkout, signed paid event, expiry, and refund/review handling in provider sandbox before enabling real payments. No live credentials or transactions were used while preparing this draft.

## Provider references

- https://docs.lemonsqueezy.com/api/checkouts/create-checkout (expires_at, custom_price, enabled_variants)
- https://docs.lemonsqueezy.com/help/checkout/payment-methods (device and location eligibility)

## Existing limitations retained

Lemon Squeezy's pre-existing refund handler marks order state but does not reverse wallet credit; refunds require the existing admin reconciliation procedure. This change does not introduce automatic ledger reversal. Retained webhook logs are evidence, not a full payment-provider reconciliation. Admin report date ranges use DB session time; daily allowance uses the separately stated business timezone.

## Validation

PHP syntax checked across the repository. Isolated MariaDB tests: 39 policy assertions, 29 existing ledger/service regression assertions, and 20 HTTP assertions (88 total). Covers exact cap, Bangkok midnight, pending/failed exclusion, concurrent settlement, delayed/on-time versus late payments, replay, admin authorization, read-only report rendering, search injection handling, payment signature and amount/order binding, unknown-country bank rejection. No live provider checkout, actual money movement, or visual browser/device test was performed.

Run `scripts/test-topup-policy.php` and `scripts/test-topup-http.php` only against a disposable `imeihub_policy_test` database with schema.sql applied. The HTTP suite expects the local PHP server on 127.0.0.1:33309, APP_URL matching that URL, dummy LEMONSQUEEZY_WEBHOOK_SECRET, store ID 1, variant ID 2, and an empty API key. `scripts/run-tests.php` requires a database whose name ends in `_test`.
