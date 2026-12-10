<?php
declare(strict_types=1);
require __DIR__ . '/../includes/credits_write.php';
require __DIR__ . '/../includes/admin_reports.php';
if (db()->query('SELECT DATABASE()')->fetchColumn() !== 'imeihub_policy_test') throw new RuntimeException('Dedicated imeihub_policy_test DB required.');
$n = 0;
function check(bool $ok, string $label): void { global $n; ++$n; if (!$ok) throw new RuntimeException('FAIL: '.$label); echo "PASS $label\n"; }
function user(): int { $s=db()->prepare('INSERT INTO users(email) VALUES (?)'); $s->execute([bin2hex(random_bytes(8)).'@example.test']); return (int)db()->lastInsertId(); }
function order(int $u, string $amount, string $provider = 'lemonsqueezy'): array { return credits_create_topup_order($u,$amount,'USD',bin2hex(random_bytes(32)),$provider); }
function scalar(string $sql, array $args): mixed { $s=db()->prepare($sql);$s->execute($args);return $s->fetchColumn(); }
function balance(int $u): string { return (string)scalar('SELECT cached_balance FROM users WHERE id=?',[$u]); }
function invariant(int $u): void { check(balance($u)===(string)scalar('SELECT COALESCE(SUM(amount),0) FROM credit_transactions WHERE user_id=?',[$u]),'ledger matches cache'); }
check(topup_cents('12.23')===1223,'exact cents');
[$a,$b]=topup_day_bounds(strtotime('2026-12-10T17:01:00Z'));
check(gmdate('c',$a)==='2026-12-10T17:00:00+00:00' && $b-$a===86400,'Bangkok midnight boundary');
$cfg=require __DIR__.'/../includes/config.php'; $cfg['topup']['local_countries']='US,TH'; $cfg['topup']['trusted_geo_proxies']='10.0.0.10';
check(!topup_local_available(['GEOIP_COUNTRY_CODE'=>'TH'],$cfg),'Thailand hidden even if misconfigured');
check(topup_local_available(['GEOIP_COUNTRY_CODE'=>'US'],$cfg),'eligible US server GeoIP');
check(!topup_local_available(['HTTP_CF_IPCOUNTRY'=>'US','REMOTE_ADDR'=>'203.0.113.1'],$cfg),'spoofed geo header rejected');
check(topup_local_available(['HTTP_CF_IPCOUNTRY'=>'US','REMOTE_ADDR'=>'10.0.0.10'],$cfg),'trusted ingress country accepted');
check(!topup_local_available([],$cfg),'unknown country hidden');
$cfg['topup']['local_countries']='';check(!topup_local_available(['GEOIP_COUNTRY_CODE'=>'US'],$cfg),'unconfigured bank channel hidden');
$u=user(); $p=order($u,'100.00'); $f=order($u,'50.00'); credits_mark_order_failed($f['public_id'],'Test failed attempt');
check(topup_used_cents(db(),$u)===0,'pending and failed do not reserve daily allowance');
check(scalar('SELECT reason FROM topup_checkout_meta WHERE order_id=?',[$f['id']])==='Test failed attempt','failure audit retained');
$ok=order($u,'60.00');check(credits_issue_topup($ok['public_id'])['credited_now'],'successful topup');
check(topup_used_cents(db(),$u)===6000,'successful principal counts');
check(!credits_issue_topup($ok['public_id'])['credited_now'],'replayed payment does not credit twice');
$r=credits_issue_topup($p['public_id']);check(($r['review_required']??false)&&balance($u)==='60.00','paid over-cap attempt retained for review without extra credit');
$r=credits_issue_topup($p['public_id']);check(($r['review_required']??false)&&balance($u)==='60.00','review remains stable on webhook replay');
$exact=order($u,'40.00');check(credits_issue_topup($exact['public_id'])['credited_now']&&topup_used_cents(db(),$u)===10000,'exact 100 allowed');
$extra=order($u,'0.01');check(credits_issue_topup($extra['public_id'])['review_required']??false,'one cent above cap reviewed');
$crypto=order($u,'200.00','crypto-bep20');check(credits_issue_topup($crypto['public_id'])['credited_now']&&topup_used_cents(db(),$u)===10000,'native crypto excluded from non-crypto cap');
invariant($u);
$u2=user();$old=order($u2,'25.00');db()->prepare('UPDATE topup_orders SET created_at=DATE_SUB(NOW(),INTERVAL 31 MINUTE) WHERE id=?')->execute([$old['id']]);
check(topup_expire(db(),$u2)===1,'expires after 30 minutes');check(topup_expire(db(),$u2)===0,'expiry idempotent');
check(scalar('SELECT status FROM topup_orders WHERE id=?',[$old['id']])==='EXPIRED','expired record not deleted');
check(credits_issue_topup($old['public_id'],time())['review_required']??false,'late paid checkout goes to review');
check(balance($u2)==='0.00','late payment does not mutate wallet');
$ontime=order($u2,'25.00');db()->prepare('UPDATE topup_orders SET created_at=DATE_SUB(NOW(),INTERVAL 35 MINUTE) WHERE id=?')->execute([$ontime['id']]);topup_expire(db(),$u2);
check(credits_issue_topup($ontime['public_id'],time()-600)['credited_now'],'delayed webhook for on-time payment can credit');invariant($u2);
$recent=order($u2,'10.00');db()->prepare('UPDATE topup_orders SET created_at=DATE_SUB(NOW(),INTERVAL 29 MINUTE) WHERE id=?')->execute([$recent['id']]);topup_expire(db(),$u2);
check(scalar('SELECT status FROM topup_orders WHERE id=?',[$recent['id']])==='PENDING','29 minute checkout remains pending');
$yesterday=user();$yo=order($yesterday,'100.00');credits_issue_topup($yo['public_id']);db()->prepare('UPDATE credit_transactions SET created_at=DATE_SUB(created_at, INTERVAL 1 DAY) WHERE user_id=?')->execute([$yesterday]);
check(topup_used_cents(db(),$yesterday)===0,'previous-day successful credits do not consume today');
$u3=user();$pending=[];for($i=0;$i<5;$i++)$pending[]=order($u3,'50.00')['public_id'];db_disconnect();$children=[];
foreach($pending as $id){$pid=pcntl_fork();if($pid===0){try{credits_issue_topup($id);exit(0);}catch(Throwable $e){fwrite(STDERR,$e->getMessage());exit(1);}}$children[]=$pid;}
foreach($children as $pid){pcntl_waitpid($pid,$status);check(pcntl_wexitstatus($status)===0,'concurrent settlement completed');}
check(balance($u3)==='100.00','concurrent payments never exceed daily credit cap');
check((int)scalar('SELECT COUNT(*) FROM topup_orders WHERE user_id=? AND status="PAID"',[$u3])===3,'three excess paid attempts retained');invariant($u3);
$idem=order($u2,'1.00');$thrown=false;try{credits_create_topup_order($u3,'1.00','USD',$idem['idempotency_key'],'lemonsqueezy');}catch(RuntimeException $e){$thrown=true;}check($thrown,'cross-user idempotency blocked');
$f=report_filters(['from'=>'2026-02-31','to'=>'2026-12-10','page'=>-5,'q'=>"' OR 1=1 --"]);check($f['from']!=='2026-02-31'&&$f['page']===1,'report validates dates and page');
[$where,$args]=report_where($f,'o','o.status',['CREDITED'],'o.public_id');check(!str_contains($where,$f['q'])&&count($args)===3,'report search uses bound parameters');
echo "$n assertions passed.\n";
