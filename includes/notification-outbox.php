<?php
declare(strict_types=1);
require_once __DIR__.'/academic/course-versions.php';
require_once __DIR__.'/mail.php';
/** Durable at-least-once SMTP delivery. Stable Message-ID assists deduplication after a worker crash. */
final class NotificationOutbox
{
    public function __construct(private PDO $pdo,private ?Closure $sender=null){}
    public function runOne():?array
    {
        if($this->pdo->inTransaction())throw new LogicException('The delivery worker owns its transactions.');
        $token=bin2hex(random_bytes(16));$this->pdo->beginTransaction();
        try{
            $q=$this->pdo->query("SELECT * FROM NB_NotificationOutbox WHERE (delivery_State='pending' AND next_Attempt<=UTC_TIMESTAMP(6)) OR (delivery_State='sending' AND lease_Until<UTC_TIMESTAMP(6)) ORDER BY next_Attempt,notification_ID LIMIT 1 FOR UPDATE SKIP LOCKED");$row=$q->fetch();
            if(!$row){$this->pdo->commit();return null;}
            $n=(int)$row['attempt_Count']+1;
            $this->pdo->prepare("UPDATE NB_NotificationOutbox SET delivery_State='sending',attempt_Count=?,lease_Token=?,lease_Until=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 120 SECOND) WHERE notification_ID=?")->execute([$n,$token,$row['notification_ID']]);$this->pdo->commit();
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
        $success=false;$code=null;
        try{
            $message=['recipient'=>$row['recipient'],'subject'=>$row['subject'],'body'=>$row['body_Text'],'importance'=>'high'];
            if(!hash_equals($row['message_Hash'],Northbridge\Academic\CourseVersions::hash($message)))throw new RuntimeException('Queued message integrity failed.');
            if($this->sender){$success=($this->sender)($message,$row['notification_ID'])===true;}
            else{$success=notification_email($row)->send();}
            if(!$success)$code='delivery-not-confirmed';
        }catch(Throwable){$code='delivery-unavailable';}
        $outcome=$success?'sent':($n>=8?'failed':'retry');$state=$success?'sent':($n>=8?'failed':'pending');$delay=min(86400,60*(2**min($n,10)));
        $this->pdo->beginTransaction();
        try{
            $q=$this->pdo->prepare('SELECT lease_Token FROM NB_NotificationOutbox WHERE notification_ID=? FOR UPDATE');$q->execute([$row['notification_ID']]);
            if($q->fetchColumn()!==$token)throw new RuntimeException('Delivery lease changed. Preserve the queue for recovery.');
            $this->pdo->prepare('INSERT INTO NB_NotificationDelivery VALUES(?,?,?,?,?,?)')->execute([bin2hex(random_bytes(16)),$row['notification_ID'],$n,$outcome,(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),$code]);
            $this->pdo->prepare("UPDATE NB_NotificationOutbox SET delivery_State=?,lease_Token=NULL,lease_Until=NULL,next_Attempt=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL $delay SECOND),sent_At=".($success?'UTC_TIMESTAMP(6)':'NULL')." WHERE notification_ID=?")->execute([$state,$row['notification_ID']]);$this->pdo->commit();return['id'=>$row['notification_ID'],'outcome'=>$outcome,'attempt'=>$n];
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }
}
