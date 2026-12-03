<?php
declare(strict_types=1);
require __DIR__ . '/includes/layout.php';
layout_head('Privacy policy · imeihub', 'How imeihub handles IMEI lookups, caching and personal data.');
?>
    <section class="page-hero">
        <div class="container">
            <h1>Privacy policy</h1>
            <p class="lede">Last updated December 3, 2026</p>
        </div>
    </section>

    <section class="prose">
        <div class="container container--prose">
            <h2>What we collect</h2>
            <ul>
                <li>The IMEI you submit, and the result returned by our lookup provider.</li>
                <li>Your IP address &mdash; only to enforce rate limits.</li>
                <li>Your account details when you register, or your email and payment/order status when you buy a guest report. Guest IMEI, email and report data are encrypted in our order store.</li>
                <li>Standard webserver logs (request path, status code, user agent).</li>
            </ul>

            <h2>What we do not collect</h2>
            <ul>
                <li>Files, photos, messages or passwords from the device being checked.</li>
                <li>Location data, beyond what is implied by your IP address.</li>
                <li>IMEI numbers, email addresses or private report links in analytics cookies or analytics events.</li>
            </ul>

            <h2>Cookies and analytics choices</h2>
            <p>Essential first-party cookies keep you signed in and protect guest checkout retries. They do not change your member credit balance. Optional analytics cookies are used only after you choose Allow in the analytics banner. You can decline or withdraw using the Analytics privacy button.</p>
            <p>When enabled and allowed, IMEIHub uses its own Google Analytics 4 property, separate from iUnlockMobile, to measure pages, service selections, checkouts and verified completed purchases. Google receives a pseudonymous client/session identifier and service/order event data, not your IMEI, email or private report access token. Advertising personalization and Google Signals are disabled in this integration.</p>
            <p>The first-party <code>imeihub_analytics</code> and <code>imeihub_attribution</code> cookies last at most 30 days. Attribution records the public landing path, referring hostname, campaign tags and supported click identifiers. A direct revisit does not extend its original expiry; a new tagged campaign can replace it within the consent period. The browser also remembers your consent choice for 30 days. Google Analytics cookies (<code>_ga</code> and <code>_ga_*</code>) are configured with a 30-day lifetime without automatic extension.</p>
            <p>Withdrawing consent stops analytics, removes these analytics cookies and clears pending purchase attribution associated with this browser. It does not cancel your order, log you out or change your balance. Events already sent cannot be recalled automatically. IMEIHub does not share its consent or attribution cookies with iUnlockMobile.</p>

            <h2>Caching</h2>
            <p>
                IMEIs you look up are cached for up to 24 hours so that repeat
                queries are fast and cheap. After that window the cache entry
                is overwritten or evicted.
            </p>

            <h2>Third-party providers</h2>
            <p>
                IMEI lookups are processed by our configured device-report provider. Your submitted IMEI is forwarded when a live report is requested. We do not send your IP address or browser
                information to the partner.
            </p>

            <p>Whop processes supported card and local payments. Native crypto payments are verified from public blockchain transactions. If transactional email is configured, Resend receives the delivery email and private order link to send your order notice. Google Analytics receives only consented measurement data. Private report pages do not load analytics.</p>

            <h2>Contact</h2>
            <p>
                Privacy questions? Reach us via the <a href="/contact.php">contact
                form</a>.
            </p>
        </div>
    </section>
<?php layout_foot(); ?>

