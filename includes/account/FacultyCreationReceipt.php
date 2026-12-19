<?php
declare(strict_types=1);
namespace Northbridge\Account;
require_once __DIR__.'/../graduate/Identity.php';
use Northbridge\Graduate\Identity;
/** Evidence only: the existing AdminUsers transaction remains the sole creator. */
final class FacultyCreationReceipt
{
    private static ?\WeakMap $pending = null;
    public static function begin(\PDO $pdo,int $id,int $actor,array $profile):string
    {
        if(!$pdo->inTransaction())throw new \LogicException('The existing creation transaction must own the receipt.');
        require_once __DIR__.'/../admin-users.php';(new \AdminUsers($pdo,$actor))->authorize(true);
        foreach(['User'=>'user_ID','Login'=>'user_ID','Faculty'=>'faculty_ID','Faculty_Department'=>'faculty_ID']as$table=>$column){$q=$pdo->prepare("SELECT 1 FROM `$table` WHERE `$column`=? FOR SHARE");$q->execute([$id]);if($q->fetchColumn())throw new \DomainException('Creation evidence cannot be attached to an existing identity or appointment.');}
        self::$pending??=new \WeakMap();$token=bin2hex(random_bytes(24));self::$pending[$pdo]=['token'=>$token,'id'=>$id,'actor'=>$actor,'profileHash'=>Identity::hash($profile)];return$token;
    }
    public static function facts(\PDO $pdo,int $id):array
    {
        $q=$pdo->prepare('SELECT * FROM User WHERE user_ID=?');$q->execute([$id]);$user=$q->fetch(\PDO::FETCH_ASSOC);
        $q=$pdo->prepare('SELECT user_ID,user_Email,user_Type FROM Login WHERE user_ID=?');$q->execute([$id]);$login=$q->fetch(\PDO::FETCH_ASSOC);
        $q=$pdo->prepare('SELECT * FROM Faculty WHERE faculty_ID=?');$q->execute([$id]);$faculty=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$user||!$login||!$faculty||$user['user_Type']!=='Faculty'||$login['user_Type']!=='Faculty')throw new \DomainException('Complete Faculty identity and login records are required for creation evidence.');
        $type=$faculty['faculty_Type'];if(!in_array($type,['Full-Time','Part-Time'],true))throw new \DomainException('Faculty employment subtype requires review.');
        $table=$type==='Full-Time'?'Full_Time_Faculty':'Part_Time_Faculty';$other=$type==='Full-Time'?'Part_Time_Faculty':'Full_Time_Faculty';$q=$pdo->prepare("SELECT * FROM `$table` WHERE faculty_ID=?");$q->execute([$id]);$subtype=$q->fetch(\PDO::FETCH_ASSOC);$q=$pdo->prepare("SELECT COUNT(*) FROM `$other` WHERE faculty_ID=?");$q->execute([$id]);if(!$subtype||(int)$q->fetchColumn()!==0)throw new \DomainException('Exactly one complete Faculty employment subtype is required.');
        $q=$pdo->prepare('SELECT * FROM Faculty_Department WHERE faculty_ID=? ORDER BY dept_ID');$q->execute([$id]);$appointments=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(count($appointments)!==1||(float)$appointments[0]['percent_Time']!==100.0)throw new \DomainException('A new Faculty profile requires its exact initial 100 percent department appointment.');
        $q=$pdo->prepare('SELECT o.office_ID,r.Bldg_ID,r.room_Number,r.room_Type FROM Office o JOIN Room r ON r.room_ID=o.office_ID WHERE o.office_ID=?');$q->execute([$faculty['office_ID']]);$office=$q->fetch(\PDO::FETCH_ASSOC);if(!$office||$office['room_Type']!=='Office')throw new \DomainException('An exact existing Faculty office is required.');
        $q=$pdo->prepare('SELECT CRN,course_ID,semester_ID,faculty_ID FROM Course_Section WHERE faculty_ID=? ORDER BY semester_ID,CRN');$q->execute([$id]);return ['user'=>$user,'loginIdentity'=>$login,'faculty'=>$faculty,'subtype'=>$subtype,'appointments'=>$appointments,'office'=>$office,'initialSections'=>$q->fetchAll(\PDO::FETCH_ASSOC)];
    }
    public static function append(\PDO $pdo,int $id,int $actor,array $profile,string $permit):array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Faculty creation evidence requires the owning AdminUsers transaction.');
        require_once __DIR__.'/../admin-users.php';(new \AdminUsers($pdo,$actor))->authorize(true);
        $pending=self::$pending[$pdo]??null;unset(self::$pending[$pdo]);if(!$pending||!hash_equals($pending['token'],$permit)||$pending['id']!==$id||$pending['actor']!==$actor||$pending['profileHash']!==Identity::hash($profile))throw new \DomainException('An exact one-use creation-transaction receipt permit is required.');
        $f=self::facts($pdo,$id);$a=$f['appointments'][0];$u=$f['user'];
        foreach(['first_name'=>'first_Name','middle_name'=>'middle_Name','last_name'=>'last_Name','gender'=>'gender','dob'=>'DOB','street'=>'street','city'=>'city','state'=>'state','zip_code'=>'zip_Code']as$p=>$column)if(($profile[$p]??null)!==($u[$column]??''))throw new \DomainException('The approved Faculty profile differs from the committed identity facts.');
        if(($profile['user_type']??null)!=='Faculty'||($profile['employment']??null)!==$f['faculty']['faculty_Type']||($profile['faculty_office']??null)!==$f['faculty']['office_ID']||(int)($profile['faculty_department']??0)!==(int)$a['dept_ID']||($profile['specialty']??null)!==$f['faculty']['Specialty']||($profile['faculty_rank']??null)!==$f['faculty']['faculty_Rank']||($profile['appointment_date']??null)!==$a['date_Of_Appointment'])throw new \DomainException('The approved Faculty appointment, office or employment facts changed.');
        $target=$pdo->query('SELECT DATABASE()')->fetchColumn();$ph=Identity::hash($profile);$factsHash=Identity::hash($f);$request=Identity::hash(['version'=>1,'target'=>$target,'approvedProfileHash'=>$ph]);$time=(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $e=['version'=>1,'kind'=>'faculty-and-initial-appointment-creation','targetDatabase'=>$target,'facultyId'=>$id,'actorId'=>$actor,'profile'=>$profile,'approvedProfileHash'=>$ph,'before'=>['User'=>false,'Login'=>false,'Faculty'=>false,'Faculty_Department'=>false],'facts'=>$f,'factsHash'=>$factsHash,'requestHash'=>$request,'recordedAtUtc'=>$time,'authorization'=>['mechanism'=>'existing authenticated Write Admin creation request','ownerSignatureCreated'=>false,'academicTeachingAuthority'=>false]];
        $receipt=['receipt_ID'=>bin2hex(random_bytes(16)),'faculty_ID'=>$id,'actor_ID'=>$actor,'target_Database'=>$target,'office_ID'=>$f['faculty']['office_ID'],'dept_ID'=>(int)$a['dept_ID'],'percent_Time'=>$a['percent_Time'],'appointment_Date'=>$a['date_Of_Appointment'],'employment_Type'=>$f['faculty']['faculty_Type'],'request_Hash'=>$request,'profile_Hash'=>$ph,'facts_Hash'=>$factsHash,'receipt_Hash'=>Identity::hash($e),'recorded_At_UTC'=>$time,'evidence_JSON'=>json_encode($e,JSON_THROW_ON_ERROR)];
        $pdo->prepare('INSERT INTO NB_FacultyCreationReceipt (`'.implode('`,`',array_keys($receipt)).'`) VALUES('.implode(',',array_fill(0,count($receipt),'?')).')')->execute(array_values($receipt));return$receipt;
    }
    /** Validate the immutable historical snapshot, without mistaking later legitimate edits for corruption. */
    public static function read(\PDO $pdo,int $id):?array
    {
        $q=$pdo->prepare('SELECT * FROM NB_FacultyCreationReceipt WHERE faculty_ID=?');$q->execute([$id]);$r=$q->fetch(\PDO::FETCH_ASSOC);if(!$r)return null;return self::verify($r);
    }
    public static function verify(array $r):array
    {
        $e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
        if(Identity::hash($e)!==$r['receipt_Hash']||Identity::hash($e['profile']??null)!==$r['profile_Hash']||Identity::hash($e['facts']??null)!==$r['facts_Hash']||($e['approvedProfileHash']??null)!==$r['profile_Hash']||($e['factsHash']??null)!==$r['facts_Hash']||($e['targetDatabase']??null)!==$r['target_Database']||($e['facultyId']??null)!==(int)$r['faculty_ID']||($e['actorId']??null)!==(int)$r['actor_ID']||($e['recordedAtUtc']??null)!==$r['recorded_At_UTC']||($e['requestHash']??null)!==$r['request_Hash']||$r['request_Hash']!==Identity::hash(['version'=>1,'target'=>$r['target_Database'],'approvedProfileHash'=>$r['profile_Hash']]))throw new \DomainException('Immutable Faculty creation evidence requires review.');
        $a=$e['facts']['appointments'][0]??[];if(($e['facts']['faculty']['office_ID']??null)!==$r['office_ID']||(int)($a['dept_ID']??0)!==(int)$r['dept_ID']||(float)($a['percent_Time']??0)!==(float)$r['percent_Time']||($a['date_Of_Appointment']??null)!==$r['appointment_Date']||($e['facts']['faculty']['faculty_Type']??null)!==$r['employment_Type'])throw new \DomainException('Faculty creation receipt columns differ from their immutable snapshot.');return$r+['evidence'=>$e];
    }
}
