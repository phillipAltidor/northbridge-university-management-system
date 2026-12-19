<?php
declare(strict_types=1);
require_once __DIR__.'/department-management.php';
require_once __DIR__.'/admin-users.php';
use Northbridge\Graduate\Identity;

/** One exact operator-reviewed owner creation. A form never supplies approval authority. */
final class ApprovedDepartmentCreation
{
    public const NAME='Accounting, Taxation & Business Law';
    public function __construct(private PDO $pdo,private int $actor) {}
    public static function isTarget(string $name):bool
    {
        return in_array(department_name_key($name),['accounting taxation and business law','accounting taxation business law','accounting tax and business law','atbl'],true);
    }
    public function packet(string $key,bool $forWrite=true):array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('The reviewed department approval requires operator confirmation.');
        $path=realpath(getenv('NORTHBRIDGE_DEPARTMENT_APPROVAL_FILE')?:__DIR__.'/../config/department-creation-approvals.json');
        $root=realpath(__DIR__.'/..');
        if(!$path||!is_readable($path))throw new DomainException('Department approval evidence is unavailable.');
        $registry=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if(($registry['version']??null)!==1||!is_array($registry['packets']??null)||!empty($registry['packets'])&&str_starts_with($path,$root.'/'))throw new DomainException('Reviewed approvals must remain in protected operator storage.');
        $entry=$registry['packets'][$key]??null;$p=$entry['payload']??null;$a=$entry['approval']??null;
        if(!is_array($p)||Identity::hash($p)!==$key||($p['kind']??null)!=='owner-department-create'||(!is_string($p['database']??null)||!preg_match('/^northbridge_ow_rebuild_2026_[0-9]+$/D',$p['database'])||$forWrite&&$p['database']!==$this->pdo->query('SELECT DATABASE()')->fetchColumn())||($p['departmentId']??null)!==11||($p['attributes']['dept_Name']??null)!==self::NAME||!is_array($p['guards']??null)||($p['academicActivation']??null)!==false||!is_array($a)||($a['status']??null)!=='approved'||($a['revoked']??null)!==false||trim($a['approvalId']??'')===''||trim($a['approvedBy']??'')===''||strtotime($a['approvedAt']??'invalid')===false||strtotime($a['approvedAt'])>time())throw new DomainException('The exact department approval is missing, revoked or outside this target.');
        $artifact=realpath($a['sourceArtifact']??'');
        if(!$artifact||str_starts_with($artifact,$root.'/')||!is_readable($artifact)||!preg_match('/^[a-f0-9]{64}$/D',$p['sourceSHA256']??'')||hash_file('sha256',$artifact)!==$p['sourceSHA256'])throw new DomainException('Owner source evidence changed or is unavailable.');
        $record=json_decode(file_get_contents(__DIR__.'/../database/graduate/department119-owner-approval.json'),true,512,JSON_THROW_ON_ERROR);
        if(($record['ownerRequestSHA256']??null)!==$p['sourceSHA256']||Identity::hash($record['values']??null)!==Identity::hash($p['attributes'])||($record['departmentId']??null)!==$p['departmentId']||($record['academicActivationAuthorized']??null)!==false)throw new DomainException('Department values differ from the recorded owner decision.');
        return $entry;
    }
    /** Facts are source pins, never grants of appointment or academic eligibility. */
    public function facts(array $values,int $id,bool $lock=false):array
    {
        if($lock&&!$this->pdo->inTransaction())throw new LogicException('Locked validation requires an active transaction.');
        $suffix=$lock?' FOR UPDATE':'';
        $q=$this->pdo->prepare('SELECT o.office_ID,o.No_Of_Desks,r.room_ID,r.room_Number,r.room_Type,r.Bldg_ID,b.Bldg_Name FROM Office o JOIN Room r ON r.room_ID=o.office_ID JOIN Building b USING(Bldg_ID) WHERE o.office_ID=?'.$suffix);$q->execute([$values['office_ID']]);$office=$q->fetch();
        if(!$office||$office['room_Type']!=='Office')throw new DomainException('The approved office requires review.');
        foreach(['SELECT faculty_ID FROM Faculty WHERE office_ID=?','SELECT dept_ID FROM Department WHERE office_ID=? AND dept_ID<>'.$id,'SELECT CRN FROM Course_Section WHERE room_ID=?','SELECT lecture_ID FROM Lecture WHERE lecture_ID=?','SELECT lab_ID FROM Lab WHERE lab_ID=?']as$sql){$q=$this->pdo->prepare($sql.$suffix);$q->execute([$values['office_ID']]);if($q->fetch())throw new DomainException('The approved department office is no longer available. No occupant may be relocated.');}
        $q=$this->pdo->prepare("SELECT f.*,u.first_Name,u.middle_Name,u.last_Name,u.user_Type,l.user_Type login_Role,l.lock_var FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID JOIN Login l ON l.user_ID=f.faculty_ID WHERE f.faculty_ID=?".$suffix);$q->execute([$values['chair_ID']]);$chair=$q->fetch();
        if(!$chair||$chair['user_Type']!=='Faculty'||$chair['login_Role']!=='Faculty'||$chair['faculty_Type']!=='Full-Time')throw new DomainException('The exact approved Faculty chair requires review.');
        $q=$this->pdo->prepare('SELECT faculty_ID FROM Full_Time_Faculty WHERE faculty_ID=?'.$suffix);$q->execute([$values['chair_ID']]);if(!$q->fetch())throw new DomainException('The approved employment subtype requires review.');$q=$this->pdo->prepare('SELECT faculty_ID FROM Part_Time_Faculty WHERE faculty_ID=?'.$suffix);$q->execute([$values['chair_ID']]);if($q->fetch())throw new DomainException('The approved employment subtype is contradictory.');
        $q=$this->pdo->prepare('SELECT * FROM Faculty_Department WHERE faculty_ID=? ORDER BY dept_ID'.$suffix);$q->execute([$values['chair_ID']]);$appointments=$q->fetchAll();
        $q=$this->pdo->prepare('SELECT * FROM Department WHERE dept_ID=2'.$suffix);$q->execute();$business=$q->fetch();
        if(!$business||$business['dept_Manager']!==$values['dept_Manager'])throw new DomainException('The recorded shared manager context changed.');
        $q=$this->pdo->prepare('SELECT user_ID FROM Login WHERE user_Email=?'.$suffix);$q->execute([$values['Email']]);if($q->fetch())throw new DomainException('The department email now belongs to a university account.');
        $q=$this->pdo->prepare('SELECT * FROM Department WHERE dept_ID<>? ORDER BY dept_ID'.$suffix);$q->execute([$id]);$departments=$q->fetchAll();
        foreach($departments as$d)if(self::isTarget($d['dept_Name']))throw new DomainException('An equivalent department already exists; do not create another.');
        return ['officeHash'=>Identity::hash($office),'chairHash'=>Identity::hash($chair),'appointmentHash'=>Identity::hash($appointments),'businessHash'=>Identity::hash($business),'departmentInventoryHash'=>Identity::hash($departments)];
    }
    public function create(array $input,?Closure $fault=null):int
    {
        $authority=new AdminUsers($this->pdo,$this->actor);$authority->authorize(true);
        $key=getenv('NORTHBRIDGE_DEPARTMENT_APPROVAL_KEY')?:'';$entry=$this->packet($key);$p=$entry['payload'];$values=department_values($input);
        if(Identity::hash($values)!==Identity::hash($p['attributes']))throw new DomainException('Submit exactly the owner-approved department values.');
        return department_save($this->pdo,$input,null,'',function()use($authority,$key,$entry,$p,$values,$fault){
            $authority->authorize(true);
            $q=$this->pdo->prepare('SELECT * FROM Department WHERE dept_ID=? FOR UPDATE');$q->execute([$p['departmentId']]);$after=$q->fetch();
            if(!$after||Identity::hash($after)!==Identity::hash(['dept_ID'=>$p['departmentId']]+$values)||(int)$this->pdo->query('SELECT MAX(dept_ID) FROM Department')->fetchColumn()!==$p['departmentId'])throw new DomainException('Approved department ID11 is no longer available. Nothing was committed.');
            $facts=$this->facts($values,$p['departmentId'],true);
            if(Identity::hash($facts)!==Identity::hash($p['guards']))throw new DomainException('Approved department or personnel facts changed. Reload the review packet.');
            if($fault)$fault('department-validated');
            $e=['authority'=>'Northbridge project owner','approvalId'=>$entry['approval']['approvalId'],'approvedBy'=>$entry['approval']['approvedBy'],'approvedAt'=>$entry['approval']['approvedAt'],'requestHash'=>$key,'sourceSHA256'=>$p['sourceSHA256'],'department'=>$after,'guards'=>$facts,'academicActivation'=>false];
            $this->pdo->prepare('INSERT INTO NB_DepartmentCreationReceipt(receipt_ID,dept_ID,actor_ID,request_Hash,source_SHA256,before_Hash,after_Hash,evidence_JSON) VALUES(?,?,?,?,?,?,?,?)')->execute([bin2hex(random_bytes(16)),$p['departmentId'],$this->actor,$key,$p['sourceSHA256'],Identity::hash($facts),Identity::hash($after),json_encode($e,JSON_THROW_ON_ERROR)]);
            if($fault)$fault('receipt-written');
            if(Identity::hash($this->packet($key))!==Identity::hash($entry))throw new DomainException('The approval changed before commit. Nothing was committed.');
            $authority->authorize(true);
        });
    }
    /** Historical verification may follow a preserved clone; new writes remain target-bound. */
    public function receipt(int $id):array
    {
        (new AdminUsers($this->pdo,$this->actor))->authorize();$q=$this->pdo->prepare('SELECT * FROM NB_DepartmentCreationReceipt WHERE dept_ID=?');$q->execute([$id]);$r=$q->fetch();if(!$r)throw new DomainException('Department creation evidence is missing.');$q=$this->pdo->prepare('SELECT * FROM Department WHERE dept_ID=?');$q->execute([$id]);$d=$q->fetch();$e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);$p=$this->packet($r['request_Hash'],false);if(!$d||Identity::hash($d)!==$r['after_Hash']||Identity::hash($e['department']??null)!==Identity::hash($d)||$r['source_SHA256']!==$p['payload']['sourceSHA256'])throw new DomainException('Department evidence needs review.');return ['receipt'=>$r,'department'=>$d,'originDatabase'=>$p['payload']['database']];
    }
}
