<?php
declare(strict_types=1);
require_once __DIR__.'/guest_checkout.php';
function guest_notify(array $o,?callable $send=null): void {
    $cfg=require __DIR__.'/config.php';
    if(!$cfg['resend']['api_key']||!$o['paid_at'])return;
    $phase=$o['payment_status']==='refunded'?'refunded':($o['payment_status']==='review'?'review':($o['fulfillment_status']==='delivered'?'delivered':(in_array($o['fulfillment_status'],['review','submitting'],true)?'review':'paid')));
    $q=db()->prepare("INSERT IGNORE INTO guest_notifications(public_id,phase,state) VALUES(?,?,'uncertain')");$q->execute([$o['public_id'],$phase]);if($q->rowCount()!==1)return;
    $d=guest_decrypt($o['details_encrypted']);$link=$cfg['app']['url'].'/guest-order.php#'.$o['public_id'].'.'.guest_token($o['public_id']);
    $subject=$phase==='refunded'?'IMEIHub refund confirmed':($phase==='delivered'?'Your IMEIHub report is ready':($phase==='review'?'Your IMEIHub order needs review':'IMEIHub payment received'));
    $message=$subject."\nReference: ".$o['public_id']."\nPrivate order link (keep it safe): ".$link."\nSupport: support@imeihub.net";
    $body=['from'=>$cfg['resend']['from'],'to'=>[$d['email']],'subject'=>$subject,'text'=>$message];
    if($send)$ok=$send($body);else{
        $ch=curl_init('https://api.resend.com/emails');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$cfg['resend']['api_key'],'Content-Type: application/json','Idempotency-Key: guest-'.$o['public_id'].'-'.$phase]]);
        $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);$ok=$raw!==false&&$status>=200&&$status<300;
    }
    if($ok)db()->prepare("UPDATE guest_notifications SET state='submitted' WHERE public_id=? AND phase=?")->execute([$o['public_id'],$phase]);
}
