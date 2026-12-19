<?php
declare(strict_types=1);
namespace Northbridge\Account;
require_once __DIR__.'/../academic-timeline.php';

/** Shared Admin identity rules. Entry-point authorization is never supplied by request fields. */
final class AdminIdentity
{
    public static function profile(array $input): array
    {
        $limits=['first_name'=>50,'middle_name'=>50,'last_name'=>50,'gender'=>20,'dob'=>10,'street'=>100,'city'=>50,'state'=>50,'zip_code'=>10];
        if(array_diff(array_keys($input),[...array_keys($limits),'user_type','admin_level'])||($input['user_type']??null)!=='Admin')throw new \DomainException('Select an exact Admin identity profile.');
        $out=[];foreach($limits as$key=>$max){$v=$input[$key]??($key==='middle_name'?'':null);if(!is_string($v))throw new \DomainException('Enter a valid '.$key.'.');$v=trim($v);if(($v===''&&$key!=='middle_name')||mb_strlen($v)>$max||preg_match('/[\x00-\x1f\x7f]/u',$v))throw new \DomainException($key.' is required and must be at most '.$max.' characters.');$out[$key]=$v;}
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$out['dob']);if(!$date||$date->format('Y-m-d')!==$out['dob']||$out['dob']<'1000-01-01'||$out['dob']>\academic_today()->format('Y-m-d'))throw new \DomainException('Enter a valid date of birth.');
        if(!in_array($out['gender'],['Male','Female','Other'],true))throw new \DomainException('Choose a valid gender.');
        $level=$input['admin_level']??'Read-Only';if(!in_array($level,['Read-Only','Write'],true))throw new \DomainException('Choose an explicit Admin security level.');
        return $out+['user_type'=>'Admin','admin_level'=>$level];
    }
    /** Caller owns the transaction and its authorization; common allocator matches existing Create User. */
    public static function insert(\PDO $pdo,array $profile,string $passwordHash,?\Closure $fault=null,?string $expectedEmail=null):array
    {
        if(!$pdo->inTransaction())throw new \LogicException('An authorized owning transaction is required.');
        $p=self::profile($profile);if(password_get_info($passwordHash)['algo']===null)throw new \DomainException('A supported hashed credential is required.');
        $pdo->query('SELECT user_ID FROM User ORDER BY user_ID DESC LIMIT 1 FOR UPDATE')->fetchColumn();
        $q=$pdo->prepare("SELECT user_ID FROM User WHERE first_Name=? AND COALESCE(middle_Name,'')=? AND last_Name=? AND DOB=? FOR SHARE");$q->execute([$p['first_name'],$p['middle_name'],$p['last_name'],$p['dob']]);if($q->fetchColumn())throw new \DomainException('A matching name and date of birth already exists. Review the existing identity instead of creating a duplicate.');
        $id=(int)$pdo->query('SELECT COALESCE(MAX(user_ID),0)+1 FROM User')->fetchColumn();if($id>2147483647)throw new \DomainException('No user IDs are available.');
        $base=strtolower(preg_replace('/[^a-zA-Z0-9]/','',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$p['first_name'].$p['last_name'])?:''));$base=substr($base?:'user',0,52);$email=$base.'@northbridge.edu';$suffix=$id;$q=$pdo->prepare('SELECT 1 FROM Login WHERE user_Email=?');while(true){$q->execute([$email]);if(!$q->fetchColumn())break;$email=$base.$suffix++.'@northbridge.edu';}
        if($expectedEmail!==null&&!hash_equals($expectedEmail,$email))throw new \DomainException('The approved new account email changed.');
        $pdo->prepare('INSERT INTO User(user_ID,first_Name,middle_Name,last_Name,gender,DOB,street,city,state,zip_Code,user_Type) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$id,$p['first_name'],$p['middle_name']?:null,$p['last_name'],$p['gender'],$p['dob'],$p['street'],$p['city'],$p['state'],$p['zip_code'],'Admin']);if($fault)$fault('user');
        $pdo->prepare("INSERT INTO Login(user_ID,user_Email,user_Password,no_Of_Tries,lock_var,user_Type) VALUES(?,?,?,0,0,'Admin')")->execute([$id,$email,$passwordHash]);if($fault)$fault('login');
        $pdo->prepare('INSERT INTO Admin(admin_ID,security_Level) VALUES(?,?)')->execute([$id,$p['admin_level']]);if($fault)$fault('subtype');
        return ['user_id'=>$id,'email'=>$email,'role'=>'Admin'];
    }
}
