<?php
declare(strict_types=1);
namespace Northbridge\Account;
require_once __DIR__.'/AdminIdentity.php';
require_once __DIR__.'/../password-reset.php';

/** Explicit local one-use authority. Never an HTTP/session authorizer or publication authority. */
final class OwnerBootstrap
{
    public const REAL='northbridge_ow_rebuild_2026_1372';
    public const TEST='northbridge_ow_rebuild_2026_1372_bootstrap_test';
    public const OLD_ENUM="enum('login-security-lock','login-security-clear','password-reset','legacy-credential-hash')";
    public const NEW_ENUM="enum('login-security-lock','login-security-clear','password-reset','legacy-credential-hash','owner-admin-bootstrap')";
    private const TABLES=['User','Login','Admin','NB_AccountSecurityEvent'];
    public static function hash(mixed $v):string{$sort=function(&$x)use(&$sort):void{if(!is_array($x))return;foreach($x as&$y)$sort($y);unset($y);if(!array_is_list($x))ksort($x);};$sort($v);return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));}
    public static function privateFile(string $path,string $root):string
    {
        $real=realpath($path);if($real)clearstatcache(true,$real);if(!$real||is_link($path)||!is_file($real)||str_starts_with($real,realpath($root).'/')||fileowner($real)!==posix_geteuid()||(fileperms($real)&0077)!==0||(fileperms(dirname($real))&0077)!==0)throw new \DomainException('A current-owner-only private file outside the webroot is required.');
        return $real;
    }
    public static function profileFile(string $path,string $root):array{return AdminIdentity::profile(json_decode(file_get_contents(self::privateFile($path,$root)),true,512,JSON_THROW_ON_ERROR));}
    public static function slot(string $database):string{return hash('sha256','northbridge:owner-admin-bootstrap:v1:'.$database);}
    public static function codeHash(string $root):string
    {
        $files=['includes/account/AdminIdentity.php','includes/account/OwnerBootstrap.php','includes/admin-users.php','includes/auth.php','includes/admin-permissions.php','includes/login-service.php','includes/password-reset.php','database/migrations/owner-admin-bootstrap1372.sql'];$out=[];foreach($files as$f)$out[$f]=hash_file('sha256',$root.'/'.$f);return self::hash($out);
    }
    public static function schemaHash(\PDO $pdo,bool $anticipated=false):string
    {
        $out=[];foreach(self::TABLES as$t){$sql=$pdo->query('SHOW CREATE TABLE `'.$t.'`')->fetch(\PDO::FETCH_NUM)[1];$sql=preg_replace('/ AUTO_INCREMENT=\d+/','',$sql);if($anticipated&&$t==='NB_AccountSecurityEvent')$sql=str_replace(self::OLD_ENUM,self::NEW_ENUM,$sql);$out[$t]=$sql;}return self::hash($out);
    }
    public static function stateHash(\PDO $pdo):string
    {
        $out=[];foreach(self::TABLES as$t){$keys=$pdo->query('SHOW KEYS FROM `'.$t.'` WHERE Key_name=\'PRIMARY\'')->fetchAll(\PDO::FETCH_ASSOC);usort($keys,static fn($a,$b)=>(int)$a['Seq_in_index']<=>(int)$b['Seq_in_index']);$pk=array_column($keys,'Column_name');$h=hash_init('sha256');$count=0;foreach($pdo->query('SELECT * FROM `'.$t.'` ORDER BY '.implode(',',array_map(static fn($k)=>'`'.$k.'`',$pk)))as$row){hash_update($h,json_encode($row,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)."\n");$count++;}$out[$t]=[$count,hash_final($h)];}return self::hash($out);
    }
    public static function plan(\PDO $pdo,array $profile,string $root,array $entrypointHashes,bool $synthetic=false):array
    {
        $p=AdminIdentity::profile($profile);$db=$pdo->query('SELECT DATABASE()')->fetchColumn();$q=$pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN(?,?,?,?)');$q->execute(self::TABLES);$engines=$q->fetchAll(\PDO::FETCH_COLUMN);if(count($engines)!==4||array_filter($engines,static fn($v)=>$v!=='InnoDB'))throw new \DomainException('Transactional identity and audit tables are required.');
        if($p['admin_level']!=='Write'||$db!==($synthetic?self::TEST:self::REAL))throw new \DomainException('Exact isolated Admin/Write target required.');
        if($synthetic){if($p['first_name']!=='Bootstrap'||!preg_match('/^Fixture[A-Za-z0-9]+$/D',$p['last_name']))throw new \DomainException('Only explicitly synthetic test identities are permitted.');}
        elseif($p['first_name']!=='Phillip'||$p['last_name']!=='Altidor')throw new \DomainException('Only the approved personal identity is in scope.');
        $base=strtolower(preg_replace('/[^a-zA-Z0-9]/','',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$p['first_name'].$p['last_name'])?:''));$email=substr($base?:'user',0,52).'@northbridge.edu';
        return ['version'=>1,'kind'=>'one-time-owner-admin-bootstrap','database'=>$db,'serverUuid'=>$pdo->query('SELECT @@server_uuid')->fetchColumn(),'profileHash'=>self::hash($p),'ownerName'=>$synthetic?'Isolated bootstrap fixture':'Phillip Altidor','role'=>'Admin','level'=>'Write','email'=>$email,'codeHash'=>self::codeHash($root),'entrypointHashes'=>$entrypointHashes,'schemaBefore'=>self::schemaHash($pdo),'schemaAfter'=>self::schemaHash($pdo,true),'stateHash'=>self::stateHash($pdo),'slot'=>self::slot($db),'synthetic'=>$synthetic,'publicationAllowed'=>false];
    }
    public static function authorize(\PDO $pdo,array $profile,array $plan,string $registryFile,string $root,array $entrypointHashes):array
    {
        if(PHP_SAPI!=='cli')throw new \DomainException('Local CLI authorization is required.');
        $db=$pdo->query('SELECT DATABASE()')->fetchColumn();if((int)$pdo->query('SELECT @@global.general_log')->fetchColumn()!==0||(int)$pdo->query('SELECT @@global.slow_query_log')->fetchColumn()!==0)throw new \DomainException('Private statement logging policy requires review.');$synthetic=($plan['synthetic']??null)===true;
        if($db!==($synthetic?self::TEST:self::REAL)||($plan['database']??null)!==$db||($plan['version']??null)!==1||($plan['kind']??null)!=='one-time-owner-admin-bootstrap'||($plan['publicationAllowed']??null)!==false||($plan['role']??null)!=='Admin'||($plan['level']??null)!=='Write')throw new \DomainException('Bootstrap is outside its exact isolated scope.');
        $p=AdminIdentity::profile($profile);$expected=self::plan($pdo,$p,$root,$entrypointHashes,$synthetic);
        foreach(['profileHash','ownerName','role','level','email','serverUuid','codeHash','entrypointHashes','slot']as$key)if(self::hash($plan[$key]??null)!==self::hash($expected[$key]))throw new \DomainException('The approved bootstrap binding changed.');
        // Never regenerate an approved plan or silently accept database drift.
        if(($plan['stateHash']??null)!==$expected['stateHash'])throw new \DomainException('The bootstrap prestate changed.');
        $schema=self::schemaHash($pdo);if(!in_array($schema,[$plan['schemaBefore']??null,$plan['schemaAfter']??null],true))throw new \DomainException('The approved schema changed.');
        $path=self::privateFile($registryFile,$root);$registry=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);$a=$registry['approvedRuns'][self::hash($plan)]??null;
        $start=is_array($a)?strtotime($a['approvedAt']??'invalid'):false;$end=is_array($a)?strtotime($a['expiresAt']??'invalid'):false;
        if(($registry['version']??null)!==1||!is_array($a)||($a['status']??null)!=='approved'||($a['revoked']??null)!==false||($a['database']??null)!==$db||($a['profileHash']??null)!==$plan['profileHash']||($a['osUid']??null)!==posix_geteuid()||($a['approvedBy']??null)!==$plan['ownerName']||trim($a['approvalId']??'')===''||($a['realAccountCreationApproved']??null)!==!$synthetic||($a['synthetic']??null)!==$synthetic||$start===false||$end===false||$start>time()||$end<=time()||$end<=$start||$end-$start>1800)throw new \DomainException('A genuine current owner execution approval is required.');
        $artifact=self::privateFile($a['sourceArtifact']??'',$root);if(hash_file('sha256',$artifact)!==($a['sourceSHA256']??null))throw new \DomainException('Owner execution evidence changed.');$e=json_decode(file_get_contents($artifact),true,512,JSON_THROW_ON_ERROR);
        if(($e['kind']??null)!=='explicit-owner-bootstrap-execution-approval'||($e['planHash']??null)!==self::hash($plan)||($e['approvedBy']??null)!==$a['approvedBy']||($e['approvalId']??null)!==$a['approvalId']||($e['accountCreationOnly']??null)!==true||($e['publicationAllowed']??null)!==false||($e['synthetic']??null)!==$synthetic)throw new \DomainException('Exact separate account-creation approval is required.');
        $q=$pdo->prepare('SELECT 1 FROM NB_AccountSecurityEvent WHERE request_Hash=?');$q->execute([$plan['slot']]);if($q->fetchColumn())throw new \DomainException('The one-time bootstrap has already been consumed.');
        $q=$pdo->prepare('SELECT 1 FROM User WHERE first_Name=? AND last_Name=?');$q->execute([$p['first_name'],$p['last_name']]);if($q->fetchColumn())throw new \DomainException('The personal account already exists; bootstrap cannot update it.');$q=$pdo->prepare('SELECT 1 FROM Login WHERE user_Email=?');$q->execute([$plan['email']]);if($q->fetchColumn())throw new \DomainException('The approved email is no longer available.');
        return $a;
    }
    public static function narrowPrivileges(\PDO $pdo,string $db):void
    {
        foreach($pdo->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(\PDO::FETCH_COLUMN)as$grant){
            if(str_contains($grant,'GRANT OPTION'))throw new \DomainException('Execution grant delegation is not permitted.');
            if(str_starts_with($grant,'GRANT USAGE ON *.*'))continue;
            if(preg_match('/^GRANT LOCK TABLES ON `'.preg_quote($db,'/').'`\.\* TO /D',$grant))continue;
            if(preg_match('/^GRANT SELECT, INSERT ON `'.preg_quote($db,'/').'`\.`(user|login|admin|nb_accountsecurityevent)` TO /iD',$grant))continue;
            throw new \DomainException('The execution connection is not narrowly scoped.');
        }
    }
    public static function apply(\PDO $pdo,array $profile,array $plan,string $registry,string $root,array $entrypointHashes,string $password,string $confirmation,?\Closure $fault=null):array
    {
        if($pdo->inTransaction())throw new \LogicException('An independent bootstrap transaction is required.');
        $a=self::authorize($pdo,$profile,$plan,$registry,$root,$entrypointHashes);
        if(!$plan['synthetic']){$tty=@fopen('/dev/tty','r');$present=$tty!==false&&posix_isatty($tty);if($tty)fclose($tty);if(!$present||$confirmation!=='CREATE 1372 OWNER ADMIN')throw new \DomainException('Owner presence and explicit local confirmation are required.');}
        if(\reset_password_error($password,$password)!=='')throw new \DomainException('The private password does not satisfy the existing policy.');
        self::narrowPrivileges($pdo,$plan['database']);if(self::schemaHash($pdo)!==$plan['schemaAfter'])throw new \DomainException('The approved audit migration is required.');
        $lock='nb-owner-bootstrap:'.substr(hash('sha256',$plan['database']),0,40);$q=$pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new \DomainException('Another bootstrap operation is active.');
        try{$pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$pdo->beginTransaction();$fresh=self::authorize($pdo,$profile,$plan,$registry,$root,$entrypointHashes);if(self::hash($fresh)!==self::hash($a))throw new \DomainException('Owner approval changed.');
            $hash=password_hash($password,PASSWORD_DEFAULT);$result=AdminIdentity::insert($pdo,$profile,$hash,$fault,$plan['email']);
            $details=['actorKind'=>'explicit-owner-bootstrap','actorName'=>$plan['ownerName'],'approvalId'=>$a['approvalId'],'planHash'=>self::hash($plan),'profileHash'=>$plan['profileHash'],'sourceSHA256'=>$a['sourceSHA256'],'publicationAllowed'=>false];
            $after=self::hash(['userId'=>$result['user_id'],'email'=>$result['email'],'role'=>'Admin','level'=>'Write','profileHash'=>$plan['profileHash']]);
            $pdo->prepare("INSERT INTO NB_AccountSecurityEvent(user_ID,event_Type,request_Hash,before_Hash,after_Hash,details_JSON,created_At) VALUES(?,'owner-admin-bootstrap',?,?,?,?,UTC_TIMESTAMP())")->execute([$result['user_id'],$plan['slot'],$plan['stateHash'],$after,json_encode($details,JSON_THROW_ON_ERROR)]);if($fault)$fault('audit');
            // Recheck approval/source/profile/code without treating our uncommitted inserts as drift.
            if($fault)$fault('before-commit');
            $current=json_decode(file_get_contents(self::privateFile($registry,$root)),true,512,JSON_THROW_ON_ERROR)['approvedRuns'][self::hash($plan)]??null;
            if(self::hash($current)!==self::hash($a)||($current['revoked']??true)||strtotime($current['expiresAt']??'invalid')<=time()||hash_file('sha256',self::privateFile($a['sourceArtifact'],$root))!==$a['sourceSHA256']||self::codeHash($root)!==$plan['codeHash'])throw new \DomainException('Bootstrap authority changed before commit.');
            foreach($entrypointHashes as$path=>$digest)if(hash_file('sha256',self::privateFile($path,$root))!==$digest)throw new \DomainException('The approved local entrypoint changed.');
            if(!$pdo->commit())throw new \RuntimeException('Bootstrap commit was not confirmed.');
            return $result+['receiptSlot'=>$plan['slot'],'committed'=>true,'authenticatedSessionCreated'=>false,'publicationAllowed'=>false];
        }catch(\Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}finally{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }
}
