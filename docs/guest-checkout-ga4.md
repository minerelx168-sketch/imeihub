# IMEIHub guest checkout and separate GA4 — deployment draft

This extends draft PR #140. Nothing is deployed or enabled by committing these files.

## Reference and account separation

Ported the verified-payment, private-result, durable supplier claim and server purchase patterns from `minerelx168-sketch/unlockservice` at `8491e2e650ba721198d27fc23055793aa8d318d7`, especially `docs/guest-service-checkout.md`, `docs/closed-loop-attribution.md`, and the payment/guest implementations. Adapted to PHP and the existing IMEIHub provider map, not copied wholesale.

Confirmed in the owner's Analytics UI on 2026-12-03:

| Setting | IMEIHub |
|---|---|
| Property | `565923171` |
| Web stream | `16420105140` |
| Measurement ID | `G-FLX8X5L00G` |
| Stream URL | `https://imeihub.net` |

The UI reported no incoming data in the preceding 48 hours. This is an existing property; no new property or stream was created. iUnlockMobile property `378212303` was not modified. The implementation rejects a different Measurement ID and sends no events to iUnlockMobile. A configured tag is not evidence of real production collection; verify after deployment.

## Additive order path

- `service.php` adds an optional guest link while preserving its existing member form. `/guest-checkout.php?code=...` quotes the active database price and server-side provider mapping.
- Guest orders, payments, encrypted identifiers/results and notifications use new tables. Guest checkout does **not** create users, sessions, top-ups, service usages, ledger entries or spendable credits. It does not attach an order to a member by email.
- Card/Apple Pay/Google Pay/local methods use a one-time Whop checkout with service price + 5% fee; Whop determines actual eligibility and tax. Native crypto is excluded from Whop.
- **Below-$1 reports:** guest card is unavailable because of the source's verified Whop minimum. The customer can use member credit or guest crypto. Unlike the source's small-order remainder-credit flow, this draft does not change the existing IMEIHub wallet or force a larger guest charge.
- Guest native USDT/USDC uses a **dedicated BSC receiving address**, separate from IMEIHub member deposits, all legacy deposit addresses and iUnlockMobile. Existing member deposit configuration remains its own route. Do not reuse the guest address for another independent invoice system, even after disabling the feature.
- The guest crypto invoice is exact to four decimals, codes are never reused, valid for 24 hours, and scan cursors persist. Wrong amount/network/token/recipient, old transaction, failed receipt, non-finalized or insufficient confirmations do not settle. Short/rounded/late payments require support review; they do not create member credit. No private key is needed or stored.
- A browser return or pasted transaction hash is never proof of payment. The cron retrieves authoritative Whop payments or finalized chain evidence. Whop webhooks continue using the signed durable inbox and route guest metadata to separate settlement.
- Supplier submission is durably claimed before the external call. Concurrent/repeated workers cannot submit it twice. An interrupted submission becomes review after five minutes, never automatic re-submission. Async supplier references are polled without another purchase.
- Failed or uncertain supplier responses require support review and, where appropriate, a refund to the original payment method. **Automatic refunds and an administrative guest-order screen are not implemented.** Never mark a refund complete until the gateway confirms it; never return crypto to an exchange sender address automatically.
- The result link uses an order-specific HMAC in a URL fragment; API access sends the capability in a POST body. Private pages have no analytics, no-store/noindex/no-referrer. The result page renders provider output as text.
- Customers save their private link before payment. With Resend configured, the worker sends payment/result/review/refund notices. Notification claims remain `uncertain` after transport failure, so an operator must inspect provider delivery before retrying. No automatic account activation or history attachment is added.

## Deployment configuration

1. Back up the database, `.env`, and current deployed release. Apply the existing Whop/crypto draft instructions first.
2. Run the existing migration runner with its baseline safety rules, including `sql/migrate-guest-checkout.sql`. The migration is additive and repeatable. A new installation receives the same tables from `schema.sql`.
3. Set `APP_URL=https://imeihub.net`, the existing Whop credentials/business/product and real IMEI provider configuration. Keep `WHOP_MODE=live` only for production. Demo providers are rejected for new guest orders.
4. Set a strong random `GUEST_CHECKOUT_SECRET` of at least 32 characters. Back it up securely: it protects encrypted order data and private links. Do not rotate without a data/key migration.
5. For crypto set `GUEST_CRYPTO_ENABLED=true`, the exclusive `GUEST_CRYPTO_ADDRESS` and a BSC RPC with finalized blocks and `eth_getLogs` support (`CRYPTO_BNB_RPC_URL`). Guest crypto can operate independently of Whop, using the shared chain verifier but separate order accounting.
6. Configure `RESEND_API_KEY` and a verified `RESEND_FROM`. Without these, private links still work but emails are not sent.
7. Set `GA4_ENABLED=true`, `GA4_MEASUREMENT_ID=G-FLX8X5L00G`, and `GA4_MP_API_SECRET` generated **in this IMEIHub stream only**, then `GA4_SERVER_ENABLED=true`. Do not reuse iUnlockMobile's secret. The secret was not created or saved by this task; add it on the hosting environment. `GUEST_CHECKOUT_SECRET` also signs the analytics consent cookie.
8. Schedule `php scripts/guest-reconcile.php` once per minute alongside the existing Whop/native crypto workers. It also sends verified member purchases. Run with the same environment and PHP OpenSSL, PDO MySQL, cURL extensions. Capture exit status/errors. Worker scans 100 oldest checked orders per run; monitor backlog and scale scheduling for volume.
9. Enable `GUEST_CHECKOUT_ENABLED=true` only after staging validation. All flags default to false. Owner deploys; do not merge automatically.

## Analytics behavior

- An explicit analytics choice gates tag loading. Consent is signed server-side; checkout context contains only validated actual GA client/session IDs. Missing IDs, declined/expired consent and detected admin sessions are skipped.
- Public page URLs drop IMEI/email and unknown query parameters. Only sanitized `slug`/UTM source/medium/campaign remain; referrer is origin-only. Private order pages have no tag. Events never contain IMEI, email, wallet address or order capability.
- Browser funnel: `page_view`, `service_select`, `begin_checkout`. The original GA session carries article/source attribution; no fabricated IDs or keywords are invented.
- Only the server emits `purchase`: verified paid + delivered guest reports, or existing `SUCCESS` member usages with matching net ledger deduction. Member instrumentation is best effort and cannot block or alter the existing charge/provider path. Top-ups are not purchases.
- `purchase.value` is report price in USD, excluding card fee/tax. Transaction IDs are namespaced `imeihub-guest-...` / `imeihub-member-...`. Consent withdrawal clears pending browser-associated order contexts; already submitted events cannot be unsent.
- Each transaction is claimed once before sending. `submitted` means HTTP acceptance, not confirmed GA processing. A timeout/crash/non-2xx stays `uncertain`, with no blind replay. Context older than 48 hours is skipped, so very long supplier jobs need separate attribution review.
- No Google Ads linking, offline Ads import, account permissions or iUnlockMobile tracking settings are changed. Separate browser consent is intentionally conservative rather than copying regional defaults.

Official protocol references: https://developers.google.com/analytics/devguides/collection/protocol/ga4/sending-events and https://developers.google.com/analytics/devguides/collection/protocol/ga4/reference

## Verification

- PHP syntax and JS syntax checks.
- `php scripts/test-guest-checkout.php` for pure cases, and `--database` using **only** `DB_NAME=imei_guest_test` initialized from the schema (change its `USE imei_checker` to the test database when loading). Test transports are mocked; no payments, supplier orders, analytics events or emails are sent externally.
- Dedicated database suite: 52 checks covering tampering, isolated guest creation, binding/amount checks, duplicates/refunds/disputes, supplier crash and concurrent submission, crypto verification, member ledger gates, consent and analytics/notification claims.
- Existing Whop and native crypto suites, plus funding DOM regression.
- `NODE_PATH=... node scripts/test-guest-ui.cjs` (happy-dom): retry key, private receipt, safe result rendering, consent gating, measurement ID separation and absence of identifiers in tag payloads.
- Native Chromium visual/focus tests are blocked by the execution environment's Unix-socket restriction. DOM tests do not substitute for real mobile layout/accessibility testing.
- Before accepting live orders: test MySQL 8.4 (automated DB checks here use MariaDB 11.8), webhook delivery, real card success and refund, actual chain transfer, supplier response/timeout, notification delivery and GA DebugView/Realtime with consent. No real transaction was executed by this task.

## Operations and rollback

Inspect `guest_orders` with `payment_status='review'` or `fulfillment_status IN ('review','submitting')`, and `last_error`. Check `guest_notifications` / `imeihub_ga4_events` for `uncertain`. Do not blindly re-submit suppliers, re-send analytics or overwrite balances. Recover the supplier order/result or refund through the original provider after reconciliation.

Disable `GUEST_CHECKOUT_ENABLED` to stop new guest orders while keeping workers, secret and all data for existing customers. Disable `GA4_SERVER_ENABLED` independently if measurement needs repair. Do not restore an old database after collecting payments, delete invoice history, or reopen bare-TxID legacy claiming. Member wallet tables are not migrated by the guest feature.

## Customer cookies (2026-12-03 addition)

Cookie collection is prepared for owner deployment, not active on the live site through this draft. Enable `GA4_ENABLED=true` and configure `GUEST_CHECKOUT_SECRET` before accepting consent; server purchases also need the IMEIHub Measurement Protocol secret. Do not substitute the iUnlockMobile secret.

- Explicit Allow is required before the Google tag loads. Signed consent and first-party attribution expire in 30 days, with Secure, HttpOnly, SameSite=Lax, host-only cookies.
- Supported attribution: public landing path, referrer hostname, UTM source/medium/campaign/content/term and gclid/gbraid/wbraid. Unknown fields, private paths, email syntax and 15-digit identifiers are rejected. These fields stay in signed first-party cookies/order context; no Ads upload is introduced.
- Direct revisits and repeated campaign tags retain original attribution/expiry. A new campaign replaces it, bounded by consent expiry. Consent refresh on navigation requires an existing valid signed cookie; it cannot silently create new consent.
- GA cookies are configured with `cookie_expires=2592000`, `cookie_update=false`. Local consent expires after 30 days as well.
- Decline disables GA, removes `_ga`/`_ga_*`, expires consent/attribution cookies and clears associated unsent purchase contexts. Necessary guest/member cookies remain intact.
- `privacy.php` and the banner disclose these behaviors. No deployed privacy page was changed by this draft.
- Eight additional PHP cases cover tampering, retention, expiry, campaign replacement and data allowlisting; browser DOM checks include opt-out cookie removal.
