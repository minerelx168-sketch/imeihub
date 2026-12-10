<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

const TOPUP_DAILY_CENTS = 10000;
const TOPUP_CHECKOUT_SECONDS = 1800;

function topup_is_limited(string $provider): bool
{
    return !str_starts_with($provider, 'crypto') && $provider !== 'binancepay';
}

function topup_cents(string $amount): int
{
    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $amount)) {
        throw new InvalidArgumentException('Invalid USD amount.');
    }
    [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
    return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
}

/** Calendar day in the configured business timezone; timestamps compared as epochs. */
function topup_day_bounds(?int $now = null): array
{
    $cfg = require __DIR__ . '/config.php';
    $zone = new DateTimeZone($cfg['topup']['timezone']);
    $start = (new DateTimeImmutable('@' . ($now ?? time())))->setTimezone($zone)->setTime(0, 0);
    return [$start->getTimestamp(), $start->modify('+1 day')->getTimestamp()];
}

/** Only actual TOPUP ledger credits count. Pending orders, fees, bonuses and adjustments do not. */
function topup_used_cents(PDO $pdo, int $userId, ?int $now = null): int
{
    [$start, $end] = topup_day_bounds($now);
    $s = $pdo->prepare('SELECT COALESCE(SUM(ct.amount),0) FROM credit_transactions ct
        JOIN topup_orders o ON ((ct.reference_type = "TopUpOrder" AND ct.reference_id = o.public_id)
          OR (ct.reference_type = "WhopOrder" AND SUBSTRING_INDEX(ct.reference_id, ":", 1) = o.public_id))
        WHERE ct.user_id = ? AND ct.type = "TOPUP" AND ct.amount > 0 AND o.currency = "USD"
          AND o.provider NOT LIKE "crypto%" AND o.provider <> "binancepay"
          AND ct.created_at >= FROM_UNIXTIME(?) AND ct.created_at < FROM_UNIXTIME(?)');
    $s->execute([$userId, $start, $end]);
    return topup_cents((string) $s->fetchColumn());
}

/** Never infer country from user-controlled query/body or an untrusted forwarding header. */
function topup_country(array $server, array $cfg): string
{
    $country = (string) ($server['GEOIP_COUNTRY_CODE'] ?? ''); // local GeoIP server variable
    $peers = array_filter(array_map('trim', explode(',', $cfg['topup']['trusted_geo_proxies'])));
    if ($country === '' && in_array($server['REMOTE_ADDR'] ?? '', $peers, true)) {
        $country = (string) ($server['HTTP_CF_IPCOUNTRY'] ?? '');
    }
    return preg_match('/^[A-Z]{2}$/D', $country) && !in_array($country, ['XX', 'T1'], true) ? $country : '';
}

function topup_local_available(array $server, array $cfg): bool
{
    $country = topup_country($server, $cfg);
    $enabled = array_filter(array_map('trim', explode(',', $cfg['topup']['local_countries'])));
    // Merchant-confirmed Whop local methods only. Unknown and Thai IPs stay hidden.
    return $country !== '' && $country !== 'TH' && in_array($country, $enabled, true);
}

/** Keep history; never delete an abandoned attempt or touch the ledger. */
function topup_expire(PDO $pdo, ?int $userId = null): int
{
    $sql = 'UPDATE topup_orders SET status = "EXPIRED"
        WHERE status = "PENDING" AND provider NOT LIKE "crypto%"
          AND created_at <= DATE_SUB(NOW(), INTERVAL 30 MINUTE)';
    $args = [];
    if ($userId !== null) { $sql .= ' AND user_id = ?'; $args[] = $userId; }
    $s = $pdo->prepare($sql); $s->execute($args);
    return $s->rowCount();
}

function topup_review(PDO $pdo, int $orderId, string $reason): void
{
    $pdo->prepare('INSERT INTO topup_checkout_meta (order_id, state, reason) VALUES (?, "REVIEW", ?)
        ON DUPLICATE KEY UPDATE state = "REVIEW", reason = VALUES(reason)')
        ->execute([$orderId, substr($reason, 0, 255)]);
}
