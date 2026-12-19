<?php
declare(strict_types=1);
require_once __DIR__.'/section-management.php';require_once __DIR__.'/academic/course-versions.php';

/** Full-semester Spring snapshot; never creates sections or repairs academic evidence. */
final class MasterScheduleManagement
{
    public function __construct(private PDO $pdo,private int $adminID){}
    private function authorize(bool $write=false):void
    {
        $q=$this->pdo->prepare('SELECT user_Password,lock_var FROM Login WHERE user_ID=?'.($write?' FOR SHARE':''));$q->execute([$this->adminID]);$a=$q->fetch();$level=admin_security_level($this->pdo,$this->adminID,$write);
        if((int)($_SESSION['user_id']??0)!==$this->adminID||($_SESSION['user_type']??null)!=='Admin'||!$a||(int)$a['lock_var']!==0||!is_string($_SESSION['auth_version']??null)||!hash_equals($_SESSION['auth_version'],hash('sha256',$a['user_Password']))||$level===null||($write&&$level!=='Write'))throw new DomainException('Current Write Admin authorization is required to save the master schedule.');
    }
    public function preview(int $semester,bool $lock=false):array
    {
        $this->authorize($lock);if($semester<1||$semester>2147483647)throw new DomainException('Select an exact existing semester identifier.');
        $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$semester]);$term=$q->fetchColumn();if($term!=='Spring 2027')throw new DomainException('This workflow creates the Spring 2027 master schedule only.');
        $policy=require __DIR__.'/../config/registration-windows.php';if(($policy['approved']??false)!==true||!isset($policy['terms'][$term]['parts']['full']))throw new DomainException('The semester calendar requires review.');$calendar=$policy['terms'][$term]['parts']['full'];
        $q=$this->pdo->prepare('SELECT * FROM Course_Section WHERE semester_ID=? ORDER BY CRN'.($lock?' FOR UPDATE':''));$q->execute([$semester]);$raw=$q->fetchAll();if(!$raw)throw new DomainException('There are no Spring 2027 course sections to save.');
        $q=$this->pdo->prepare('SELECT * FROM Master_Schedule WHERE semester_ID=?'.($lock?' FOR UPDATE':''));$q->execute([$semester]);$saved=$q->fetch()?:null;
        $service=new SectionManagement($this->pdo,$this->adminID);$evidence=[];$issues=[];$sectionKeys=[];$faculty=[];$scheduledFaculty=[];try{$sections=schedule_sections($this->pdo,$semester);}catch(RuntimeException|JsonException$e){$sections=[];$issues[]=['CRN'=>null,'reason'=>'Reviewed section display evidence requires review.'];}
        foreach($raw as$row){$scheduledFaculty[(int)$row['faculty_ID']]=true;$crn=(int)$row['CRN'];$context=null;$resource=[];try{
            // Exact reviewed tables only; do not substitute undated legacy Cartesian meetings.
            if($lock){foreach(['NB_AcademicSection','NB_AcademicMeeting']as$t){$q=$this->pdo->prepare("SELECT * FROM `$t` WHERE CRN=? FOR SHARE");$q->execute([$crn]);$q->fetchAll();}}
            $context=$service->context($crn);if(section_cancelled($this->pdo,$crn)){$evidence[]=['physical'=>$row,'cancelled'=>true,'reviewed'=>$context];continue;}SectionManagement::validateMeetings($context['meetings']);if(!$context['source'])throw new DomainException('Reviewed section provenance is missing.');
            $ruleSql=Northbridge\Academic\CourseVersions::prerequisiteRuleSql();
            $q=$this->pdo->prepare("SELECT c.*,n.definition_JSON,$ruleSql AS rule_JSON FROM Course c LEFT JOIN NB_AcademicCourse n USING(course_ID) WHERE c.course_ID=?".($lock?' FOR SHARE':''));$q->execute([$row['course_ID']]);$resource['course']=$q->fetch();$definition=json_decode($resource['course']['definition_JSON']??'null',true,512,JSON_THROW_ON_ERROR);$source=json_decode($context['source']['source_JSON'],true,512,JSON_THROW_ON_ERROR);
            if(($resource['course']['course_Type']??null)==='Graduate'){
                require_once __DIR__.'/graduate/OfferingAuthorization.php';
                $resource['graduateOffering']=\Northbridge\Graduate\OfferingAuthorization::publishedSection($this->pdo,$context,$lock);
                $expected=$resource['graduateOffering']['packet']['meetings'];
            }else{
            if(!is_array($definition)||($resource['course']['course_Type']??null)!=='Undergraduate')throw new DomainException('The physical course catalog evidence requires review.');
            if(!is_array($source))throw new DomainException('Reviewed section provenance requires review.');
            $versions=new Northbridge\Academic\CourseVersions($this->pdo);if(!$versions->byID($row['course_ID'])||!$versions->effective($row['course_ID'],$semester))throw new DomainException('The physical course version is not reviewed and effective for this semester.');
            if(($source['courseKey']??null)!==($definition['key']??null)||(int)($source['termId']??0)!==$semester||($source['term']??null)!=='202702'||$context['source']['source_Term']!=='202702')throw new DomainException('The course or semester provenance contradicts the physical section.');
            $expected=SectionManagement::sourceMeetings($source);
            }
            if(!is_array($source)||($source['termId']??null)!==$semester||($source['term']??null)!=='202702'||$context['source']['source_Term']!=='202702')throw new DomainException('The reviewed physical semester provenance disagrees.');
            $normal=static function(array$rows):array{$out=[];foreach($rows as$m)$out[]=implode('|',array_map(static fn($k)=>$m[$k],['day_Of_Week','start_Time','end_Time','start_Date','end_Date']));sort($out,SORT_STRING);return$out;};if(!$expected||$normal($expected)!==$normal($context['meetings']))throw new DomainException('Reviewed meetings disagree with the preserved section source evidence.');
            $blocked=require __DIR__.'/../config/section-creation.php';if(isset($blocked['blockedCourses'][$term][$definition['courseCode']??'']))throw new DomainException($blocked['blockedCourses'][$term][$definition['courseCode']]);
            foreach($context['meetings']as$m)if($m['start_Date']<$calendar['start']||$m['end_Date']>$calendar['end'])throw new DomainException('Reviewed meeting dates do not fit the approved semester calendar.');
            $key=$row['course_ID'].'|'.$row['section_No'];if(isset($sectionKeys[$key]))throw new DomainException('Duplicate physical course and section numbers require review.');$sectionKeys[$key]=true;
            $q=$this->pdo->prepare('SELECT f.*,u.first_Name,u.middle_Name,u.last_Name,u.user_Type,l.user_Type login_Role FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID JOIN Login l ON l.user_ID=f.faculty_ID WHERE f.faculty_ID=?'.($lock?' FOR SHARE':''));$q->execute([$row['faculty_ID']]);$resource['faculty']=$q->fetch();
            $q=$this->pdo->prepare('SELECT * FROM Faculty_Department WHERE faculty_ID=? ORDER BY dept_ID'.($lock?' FOR SHARE':''));$q->execute([$row['faculty_ID']]);$resource['appointments']=$q->fetchAll();
            $q=$this->pdo->prepare('SELECT r.*,b.Bldg_Name FROM Room r JOIN Building b USING(Bldg_ID) WHERE r.room_ID=?'.($lock?' FOR SHARE':''));$q->execute([$row['room_ID']]);$resource['room']=$q->fetch();
            foreach(['Full_Time_Faculty','Part_Time_Faculty']as$t){$q=$this->pdo->prepare("SELECT * FROM `$t` WHERE faculty_ID=?".($lock?' FOR SHARE':''));$q->execute([$row['faculty_ID']]);$resource[$t]=$q->fetch()?:null;}
            if(in_array($resource['room']['room_Type']??null,['Lecture','Lab'],true)){$type=$resource['room']['room_Type'];$key=$type==='Lab'?'lab_ID':'lecture_ID';$q=$this->pdo->prepare("SELECT * FROM `$type` WHERE `$key`=?".($lock?' FOR SHARE':''));$q->execute([$row['room_ID']]);$resource['physicalCapacity']=$q->fetch()?:null;}
            $service->validateResources($row,$row,$context,$lock);
            $enrolled=schedule_enrolled_count($this->pdo,$semester,$crn);if((int)$row['available_Seats']!==$context['capacity']-$enrolled)throw new DomainException('Stored available seats disagree with actual enrollment and reviewed capacity.');
        }catch(DomainException|RuntimeException|JsonException$e){$issues[]=['CRN'=>$crn,'reason'=>$e->getMessage()];}
        $evidence[]=['physical'=>$row,'reviewed'=>$context,'resources'=>$resource];$faculty[(int)$row['faculty_ID']]=true;
        }
        // The manual requires exactly one section per scheduled part-time Faculty.
        // Include cancelled sections in the roster so cancellation cannot silently
        // remove a required assignment from whole-semester validation.
        foreach(array_keys($scheduledFaculty)as$id){
            $q=$this->pdo->prepare('SELECT faculty_Type FROM Faculty WHERE faculty_ID=?'.($lock?' FOR SHARE':''));$q->execute([$id]);
            if($q->fetchColumn()!=='Part-Time')continue;
            $q=$this->pdo->prepare('SELECT COUNT(*) FROM Course_Section s WHERE s.semester_ID=? AND s.faculty_ID=? AND NOT EXISTS(SELECT 1 FROM NB_SectionCancellation c WHERE c.CRN=s.CRN)');$q->execute([$semester,$id]);
            if((int)$q->fetchColumn()!==1)$issues[]=['CRN'=>null,'facultyId'=>$id,'reason'=>'Part-time Faculty must have exactly one active section in this semester.'];
        }
        // Joined schedule display must not silently omit an invalid identity.
        if(count($sections)!==count($raw))$issues[]=['CRN'=>null,'reason'=>'The schedule display omits incomplete section identities. Registrar review is required.'];
        $snapshot=['semester_Name'=>$term,'sections'=>$sections,'validation'=>['format'=>'reviewed-spring-master-v1','semester_ID'=>$semester,'scope'=>'all-existing-sections','evidence'=>$evidence]];
        $version=Northbridge\Academic\CourseVersions::hash(['snapshot'=>$snapshot,'issues'=>$issues,'saved'=>$saved,'calendar'=>$policy]);$policyHash=Northbridge\Academic\CourseVersions::hash($policy);$scheduleGuardHash=hash_file('sha256',__DIR__.'/../config/section-creation.php');return compact('semester','term','snapshot','version','issues','saved','policyHash','scheduleGuardHash');
    }
    public function validatedSnapshot(int $semester):array
    {
        if(!$this->pdo->inTransaction())throw new LogicException('Snapshot refresh requires the existing section transaction.');$p=$this->preview($semester,true);if($p['issues'])throw new DomainException('The Spring master schedule requires review: '.$p['issues'][0]['reason']);return$p['snapshot'];
    }
    /** Extend an already reviewed Spring schedule inside the validated section creation transaction. */
    public function withCreatedUndergraduate(array $saved, array $section, array $creation, array $meetings): array
    {
        if (!$this->pdo->inTransaction()) throw new LogicException('Schedule additions require the section creation transaction.');
        $this->authorize(true);
        $semester = (int)$section['semester_ID'];
        $crn = (int)$section['CRN'];
        $query = $this->pdo->prepare('SELECT * FROM Master_Schedule WHERE semester_ID=? FOR UPDATE');
        $query->execute([$semester]);
        if ($query->fetch() !== $saved) {
            throw new DomainException('The saved Master Schedule changed. Reload before creating the section.');
        }

        $snapshot = json_decode($saved['schedule_Data'], true);
        $validation = $snapshot['validation'] ?? [];
        $rows = $snapshot['sections'] ?? null;
        if (($snapshot['semester_Name'] ?? null) !== 'Spring 2027'
            || ($validation['format'] ?? null) !== 'reviewed-spring-master-v1'
            || ($validation['scope'] ?? null) !== 'all-existing-sections'
            || ($validation['semester_ID'] ?? null) !== $semester
            || !is_array($rows) || !array_is_list($rows) || !$rows
            || empty($validation['evidence'])
            || !is_array($snapshot['sectionAdditions'] ?? [])) {
            throw new DomainException('The saved Spring Master Schedule needs review before adding a section.');
        }
        $previous = array_column($rows, null, 'CRN');
        $current = schedule_sections($this->pdo, $semester);
        if (count($previous) !== count($rows) || isset($previous[$crn]) || count($current) !== count($rows) + 1) {
            throw new DomainException('The saved Spring Master Schedule needs review before adding a section.');
        }

        $updated = [];
        $added = false;
        $identity = array_flip(['CRN','course_ID','course_Type','section_No','faculty_ID','time_Slot_ID','room_ID','semester_ID','section_cancelled']);
        foreach ($current as $row) {
            $id = (int)$row['CRN'];
            if ($id === $crn && $row['course_Type'] === 'Undergraduate' && empty($row['section_cancelled'])) {
                $updated[] = $row;
                $added = true;
                continue;
            }
            $old = $previous[$id] ?? [];
            if (array_intersect_key($old, $identity) != array_intersect_key($row, $identity)) {
                throw new DomainException('The saved Spring Master Schedule needs review before adding a section.');
            }
            $updated[] = $old;
        }
        if (!$added) throw new DomainException('The new undergraduate section could not be added to the saved Master Schedule.');

        $snapshot['sections'] = $updated;
        $snapshot['sectionAdditions'][] = [
            'section'=>$section,
            'creation'=>$creation,
            'meetingsSHA256'=>SectionManagement::version($meetings),
        ];
        return $snapshot;
    }

    public function save(int $semester,string $version,?Closure $fault=null,bool $joinScheduleTransaction=false):void
    {
        $ownsTransaction=!$this->pdo->inTransaction();if(!$ownsTransaction&&!$joinScheduleTransaction)throw new LogicException('Independent master-schedule transaction required.');if($ownsTransaction&&$joinScheduleTransaction)throw new LogicException('Coordinated scheduling requires an existing transaction.');try{if($ownsTransaction)$this->pdo->beginTransaction();$p=$this->preview($semester,true);if($p['saved'])throw new DomainException('This exact Spring semester already has a saved master schedule.');if($p['issues'])throw new DomainException('The Spring master schedule cannot be saved: '.$p['issues'][0]['reason']);if(!preg_match('/^[a-f0-9]{64}$/D',$version)||!hash_equals($p['version'],$version))throw new DomainException('The sections, resources or reviewed meetings changed. Review a fresh master schedule.');if($fault)$fault('validated');$q=$this->pdo->prepare('INSERT INTO Master_Schedule(semester_ID,admin_ID,schedule_Data) VALUES(?,?,?)');$q->execute([$semester,$this->adminID,json_encode($p['snapshot'],JSON_THROW_ON_ERROR)]);if($fault)$fault('inserted');$this->authorize(true);$finalPolicy=require __DIR__.'/../config/registration-windows.php';if(Northbridge\Academic\CourseVersions::hash($finalPolicy)!==$p['policyHash']||hash_file('sha256',__DIR__.'/../config/section-creation.php')!==$p['scheduleGuardHash'])throw new DomainException('The reviewed calendar or offering safeguards changed before commit.');if($ownsTransaction)$this->pdo->commit();}catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }
}
