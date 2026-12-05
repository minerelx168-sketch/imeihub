<?php
declare(strict_types=1);

/** Presentation groups share the same Whop checkout; eligibility is decided by Whop. */
function funding_cards(array $methods): array {
    $cards = [];
    foreach ($methods as $m) {
        if (!($m['enabled'] ?? true)) continue;
        if ($m['provider'] === 'whop') {
            foreach ([
                ['card', 'Credit or debit card', 'Visa, Mastercard & other supported cards', 'CARD'],
                ['apple', 'Apple Pay', 'Available on supported devices and browsers', 'Apple Pay'],
                ['google', 'Google Pay', 'Available for eligible wallets and countries', 'G Pay'],
                ['local', 'Bank & local payments', 'Available options depend on your country', 'BANK'],
            ] as [$id, $title, $description, $symbol]) {
                $cards[] = $m + ['choice'=>$id, 'title'=>$title, 'description'=>$description, 'symbol'=>$symbol];
            }
        } else {
            $crypto = $m['id'] === 'crypto';
            $cards[] = $m + ['choice'=>$m['id'], 'title'=>$crypto ? 'Cryptocurrency' : $m['label'],
                'description'=>$crypto ? 'USDT / USDC · BNB Smart Chain (BEP-20)' : 'Continue to secure checkout',
                'symbol'=>$crypto ? '₮' : strtoupper($m['id'])];
        }
    }
    return $cards;
}
