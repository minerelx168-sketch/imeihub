# IMEIHub lookup and discovery release

## What changes

The homepage links to carrier policy, Find My and blacklist checks. Brand pages and articles offer an inline free lookup. The article slug determines the related report, with the free check as the fallback. A successful check can suggest a complementary service. Selecting it opens a service page and requires an explicit action to run the report.

The new Carrier Lite landing page uses the existing APPLE_CARRIER_LITE code. Its price and active status come from service_prices online. No new provider, product, wallet or price migration is required.

A valid IMEI transfers only on a same-tab selection using sessionStorage. The next participating page consumes and removes the entry, checks the intended service and rejects values older than five minutes. Closing the tab clears the session. A blocked storage API leaves manual entry usable. Never put the number in analytics or tracking links.

## Release order

1. Run `python3 tests/verify-guides.py` from the repo root with PHP 8.3 CLI and Python 3.10+ in an isolated checkout without a live database. This renders the public templates and exercises the IndexNow gate offline.
2. The production branch and the live server differ. Preserve live Guest Checkout, consent, analytics, wallet, configuration and assets/js/main.js. Apply template changes against the current live versions in staging. Deploy the new helper, topic data, catalog and assets together before the templates, discovery files and sitemap. Use the same release for HTML and Markdown. Do not replace the whole server checkout.
3. Check the active Carrier Lite price against the dashboard, a disabled service, guest and member entry, paid confirmation and a failed lookup. Verify a successful free lookup on a phone, the chosen service, single-use prefill and no charge on navigation. Check the new landing page before merging article data. The existing production publisher handles new article records only.
4. After promotion run `python3 scripts/indexnow-guides.py` against the exact released checkout. Use `python3 scripts/indexnow-guides.py --submit` once as the final post-deploy step. It repeats verification and sends one batch only if all public pages, sitemap, assets and the verification file match. A 200 or 202 response does not establish crawling or indexing. Do not run this full batch on the recurring article schedule.
5. Roll back the frontend templates before removing helper files. Retain the Carrier Lite URL for published articles. Leave customer records and payment handlers untouched.

## Measurement

Compare equal seven-day windows by landing page and session source. Separate ChatGPT referrals, organic search and other visitors. The existing live consent-aware delegated listener can read data-service-code from links. Check service_select and begin_checkout in the consenting cohort and reconcile unique paid orders by transaction ID against the ledger. Exclude staff tests, duplicates and refunds. Report paid orders per landing session and net revenue per session separately. A free lookup, a click and a checkout return do not establish payment. The changes are hypotheses until measured on IMEIHub.
