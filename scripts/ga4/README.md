# IMEIHub optional analytics — production overlay

The live signed consent endpoint and tag differ from this repository. Do not copy the repository layout or checkout over the VM. The installer targets only the two SHA-pinned public assets. It expands the existing consent closure, leaving the Ads loader, payment and backend purchase flows alone. The public article and brand fallback loads the same tag only if absent. No top-up, order, admin, login or signup page instrumentation. A navigation click is intent, not completion.

## Rollout

Keep these files together in a trusted directory outside the web root. Run python3 -I install.py plan; on mismatch stop and review. Then sudo python3 -I install.py install. Save the printed backup path. Roll back with sudo python3 -I install.py rollback --backup /var/backups/imeihub-ga4-REPLACE (same installer version). No restarts. Confirm the served asset hashes and cache versions, signed consent sync, and optional privacy notice in production. Test with a clean session before and after accepting, then withdraw on /privacy.php. Check the GA4 destination separately from Ads. In the stream review automatic form interaction, site search, history and click measurement to avoid duplicate or unsanitized automatic events. This patch controls explicit GA4 calls only.

Offline: python3 test_browser.py /path/to/original/assets (Playwright Python and Chromium on PATH). Uses mocked consent, network and gtag; never generates actual traffic.

## Event-scoped dimensions and exploration

- page_view: page_kind, one per consented document. Use built-in page path for individual guides.
- article_depth: depth_percent 25/50/75/90 once per threshold; viewport exposure, not reading time. disclosure_open measures opening details, not the question text.
- navigation_click: placement, destination, catalog_item and service_code when available. Filter destination=topup for wallet intent. detail_view: catalog_item for recognized brand/service pages.
- catalog_filter: filter_type. catalog_search: result_range after 600 ms idle, including clearing the filter; never search text.
- checker_focus: first focus. checker_select: picker changes. checker_submit: attempts. checker_invalid: immediate warning. lookup_start: progress UI observed. lookup_pending: processing UI, once per attempt. lookup_outcome: outcome (success, low_credit, error, warning) and wait_band. Checker events include check_tier and service_code. Events describe visible UI, not provider truth; redirect, abandonment or missing consent can leave an incomplete sequence.
- Existing service_select, begin_checkout and verified server purchase retain their own semantics. Never mark clicks or lookups as revenue. Review purchase deduplication in the backend before using ROAS.

Register the above parameters as event-scoped custom dimensions where needed. In Explore use indirect steps: article_depth → navigation_click → checker_submit → lookup_start → lookup_outcome. Compare free vs paid by check_tier, then separately explore begin_checkout → purchase. Use DebugView with a test browser and verify Realtime; never enter real customer data for QA.
