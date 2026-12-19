<?php
declare(strict_types=1);
require_once __DIR__.'/environment.php';

/** Encrypted durable account notifications. A queue item never grants account access. */
final class AccountNotifications
{
    public static function validateConfiguration(): void { self::keys(); }
    private static function keys(): array
    {
        runtime_assert_safe_environment();
        $path=realpath(runtime_value('MAIL_QUEUE_KEYS_FILE',''));
        $root=realpath(dirname(__DIR__));
        if(!$path||!is_file($path)||!is_readable($path)||str_starts_with($path,$root.'/')||(fileperms($path)&0077))throw new RuntimeException('Private account-mail encryption configuration is required.');
        $keys=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if(($keys['version']??null)!==1||!is_string($keys['active']??null)||!preg_match('/^[A-Za-z0-9_-]{1,40}$/D',$keys['active'])||!is_array($keys['keys']??null))throw new RuntimeException('Account-mail encryption configuration is invalid.');
        foreach($keys['keys'] as$id=>$value){
            if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,40}$/D',$id)||!is_string($value)||strlen((string)base64_decode($value,true))!==32)throw new RuntimeException('Account-mail encryption key is invalid.');
        }
        if(!isset($keys['keys'][$keys['active']]))throw new RuntimeException('Active account-mail key is unavailable.');
        return $keys;
    }
    private static function aad(array $row): string
    {
        return json_encode([$row['notification_ID'],$row['request_ID'],(int)$row['user_ID'],$row['kind'],$row['key_ID']],JSON_THROW_ON_ERROR);
    }
    /** Called only inside the existing account transaction; failures roll back its identity/reset changes. */
    public static function enqueue(PDO $pdo,array $account,string $request,string $kind,?string $code=null,bool $registeredRecipientOnly=false): string
    {
        if(!$pdo->inTransaction()||!in_array($kind,['reset-code','password-changed'],true)||!preg_match('/^[a-f0-9]{64}$/D',$request)||!filter_var($account['user_Email']??'',FILTER_VALIDATE_EMAIL)||$kind==='reset-code'&&(!is_string($code)||!preg_match('/^[0-9]{6}$/D',$code)))throw new LogicException('An exact account notification transaction is required.');
        $keys=self::keys();$id=bin2hex(random_bytes(16));$keyId=$keys['active'];
        $row=['notification_ID'=>$id,'request_ID'=>$request,'user_ID'=>(int)$account['user_ID'],'kind'=>$kind,'key_ID'=>$keyId];
        $plain=json_encode(['recipient'=>$account['user_Email'],'code'=>$kind==='reset-code'?$code:null,'registeredRecipientOnly'=>$registeredRecipientOnly],JSON_THROW_ON_ERROR);
        $nonce=random_bytes(12);$tag='';$cipher=openssl_encrypt($plain,'aes-256-gcm',base64_decode($keys['keys'][$keyId],true),OPENSSL_RAW_DATA,$nonce,$tag,self::aad($row));
        if($cipher===false||strlen($tag)!==16)throw new RuntimeException('Account notification could not be secured.');
        $sealed=base64_encode($nonce.$tag.$cipher);$at=gmdate('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO NB_AccountNotification(notification_ID,request_ID,user_ID,kind,key_ID,sealed_Payload,payload_Hash,created_At,next_Attempt) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$id,$request,$row['user_ID'],$kind,$keyId,$sealed,hash('sha256',$sealed),$at,$at]);
        return $id;
    }
    private static function unseal(array $row): array
    {
        if(!hash_equals($row['payload_Hash'],hash('sha256',$row['sealed_Payload'])))throw new RuntimeException('Account-mail integrity requires review.');
        $keys=self::keys();$key=$keys['keys'][$row['key_ID']]??null;$bytes=base64_decode($row['sealed_Payload'],true);
        if(!is_string($key)||!is_string($bytes)||strlen($bytes)<29)throw new RuntimeException('Account-mail key or content is unavailable.');
        $plain=openssl_decrypt(substr($bytes,28),'aes-256-gcm',base64_decode($key,true),OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16),self::aad($row));
        if($plain===false)throw new RuntimeException('Account-mail integrity requires review.');
        $message=json_decode($plain,true,512,JSON_THROW_ON_ERROR);
        if(!filter_var($message['recipient']??'',FILTER_VALIDATE_EMAIL)||$row['kind']==='reset-code'&&!preg_match('/^[0-9]{6}$/D',$message['code']??''))throw new RuntimeException('Account-mail content requires review.');
        return $message;
    }
    private static function requestValid(PDO $pdo,array $row,array $message): bool
    {
        $q=$pdo->prepare('SELECT user_ID,email_Hash,expires_At,verified_At,consumed_At FROM Password_Reset WHERE request_ID=?');$q->execute([$row['request_ID']]);$request=$q->fetch(PDO::FETCH_ASSOC);
        return $request&&(int)$request['user_ID']===(int)$row['user_ID']&&hash_equals($request['email_Hash'],hash('sha256',strtolower(trim($message['recipient']))))&&$request['verified_At']===null&&$request['consumed_At']===null&&$request['expires_At']>gmdate('Y-m-d H:i:s',time()+30);
    }
    public function __construct(private PDO $pdo,private ?Closure $sender=null) {}
    /** Bounded leased at-least-once transport. Never logs codes, recipients, ciphertext or provider exceptions. */
    public function runOne(): ?array
    {
        if($this->pdo->inTransaction())throw new LogicException('The account-mail worker owns its transactions.');
        $token=bin2hex(random_bytes(16));$this->pdo->beginTransaction();
        try{
            $row=$this->pdo->query("SELECT * FROM NB_AccountNotification WHERE (delivery_State='pending' AND next_Attempt<=UTC_TIMESTAMP(6)) OR (delivery_State='sending' AND lease_Until<UTC_TIMESTAMP(6)) ORDER BY next_Attempt,notification_ID LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch(PDO::FETCH_ASSOC);
            if(!$row){$this->pdo->commit();return null;}
            $attempt=(int)$row['attempt_Count']+1;
            $this->pdo->prepare("UPDATE NB_AccountNotification SET delivery_State='sending',attempt_Count=?,lease_Token=?,lease_Until=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 120 SECOND) WHERE notification_ID=?")->execute([$attempt,$token,$row['notification_ID']]);$this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
        $success=false;$expired=false;$failure=null;
        try{
            $message=self::unseal($row);
            if($row['kind']==='reset-code'&&!self::requestValid($this->pdo,$row,$message)){$expired=true;$failure='request-no-longer-valid';}
            elseif($this->sender){$success=($this->sender)($row['kind'],$message,$row['notification_ID'])===true;}
            else{
                require_once __DIR__.'/mail.php';if(($message['registeredRecipientOnly']??false)&&reset_demo_recipient()!=='')throw new RuntimeException('Direct recipient transport is required.');$mail=reset_email($message['recipient'],$row['kind']==='reset-code'?$message['code']:null);
                $domain=substr(strrchr($mail->From,'@'),1);$mail->MessageID='<nb-account-'.$row['notification_ID'].'@'.$domain.'>';$success=$mail->send();
            }
            if(!$success&&!$expired)$failure='delivery-not-confirmed';
        }catch(Throwable){$failure='delivery-unavailable';}
        $outcome=$expired?'expired':($success?'sent':($attempt>=8?'failed':'retry'));$state=$outcome==='retry'?'pending':$outcome;$delay=min(3600,30*(2**min($attempt,7)));
        $this->pdo->beginTransaction();
        try{
            $q=$this->pdo->prepare('SELECT lease_Token FROM NB_AccountNotification WHERE notification_ID=? FOR UPDATE');$q->execute([$row['notification_ID']]);
            if($q->fetchColumn()!==$token)throw new RuntimeException('Account-mail lease changed; preserve current evidence.');
            $this->pdo->prepare('INSERT INTO NB_AccountNotificationDelivery VALUES(?,?,?,?,?,?)')->execute([bin2hex(random_bytes(16)),$row['notification_ID'],$attempt,$outcome,gmdate('Y-m-d H:i:s'),$failure]);
            $this->pdo->prepare("UPDATE NB_AccountNotification SET delivery_State=?,lease_Token=NULL,lease_Until=NULL,next_Attempt=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL $delay SECOND),sent_At=".($success?'UTC_TIMESTAMP(6)':'NULL')." WHERE notification_ID=?")->execute([$state,$row['notification_ID']]);$this->pdo->commit();
            return ['id'=>$row['notification_ID'],'outcome'=>$outcome,'attempt'=>$attempt];
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
