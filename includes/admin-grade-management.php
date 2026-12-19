<?php
declare(strict_types=1);
require_once __DIR__.'/admin-permissions.php';
require_once __DIR__.'/student-records.php';
require_once __DIR__.'/academic/rebuild-registrar.php';
require_once __DIR__.'/academic/degree-audit.php';
require_once __DIR__.'/academic/grade-corrections.php';

final class AdminGradeDenied extends DomainException {}
final class AdminGradeManagement
{
    public function __construct(private PDO $pdo,private int $adminID){}
    private function authorize(bool $write=false):void
    {
        $q=$this->pdo->prepare('SELECT user_Password,lock_var FROM Login WHERE user_ID=?'.($write?' FOR SHARE':''));$q->execute([$this->adminID]);$a=$q->fetch();$level=admin_security_level($this->pdo,$this->adminID,$write);
        if((int)($_SESSION['user_id']??0)!==$this->adminID||($_SESSION['user_type']??null)!=='Admin'||!is_string($_SESSION['auth_version']??null)||!$a||(int)$a['lock_var']!==0||!hash_equals($_SESSION['auth_version'],hash('sha256',$a['user_Password']))||$level===null||($write&&$level!=='Write'))throw new AdminGradeDenied('Current Write Admin authorization is required to change a grade.');
    }
    public function enabled(int $sid,int $crn=0):bool
    {
        require_once __DIR__.'/graduate/FixtureScope.php';
        if(\Northbridge\Graduate\FixtureScope::undergraduateCorrection147($this->pdo,$sid,$crn))return true;
        if(AdminCorrectionPolicy::enabled())return true;
        // Historical fixture authorization stays independently readable.
        $db=$this->pdo->query('SELECT DATABASE()')->fetchColumn();$q=$this->pdo->prepare("SELECT JSON_EXTRACT(profile_JSON,'$.gradeCorrectionFixture') FROM NB_AcademicStudent WHERE student_ID=?");$q->execute([$sid]);
        return $db==='northbridge_ow_rebuild_2026_88'&&getenv('NORTHBRIDGE_CORRECTION_TEST_POLICIES')==='1'&&$q->fetchColumn()==='true';
    }
    public static function year(float $credits):int{return $credits>=88?4:($credits>=57?3:($credits>=32?2:1));}
    public function preview(int $sid,int $crn):array
    {
        $this->authorize();if($sid<1||$crn<1||$sid>2147483647||$crn>2147483647)throw new AdminGradeDenied('Select exact valid student and section identifiers.');
        $q=$this->pdo->prepare("SELECT h.*,e.Grade enrollment_Grade,e.semester_ID enrollment_Semester,cs.course_ID section_Course,cs.semester_ID section_Semester,s.student_Type,s.student_Year,s.major_ID,u.first_Name,u.last_Name,se.semester_Name,c.course_Type,ug.undergraduate_student_Type FROM Student_History h JOIN Student s USING(student_ID) JOIN User u ON u.user_ID=s.student_ID JOIN Course_Section cs USING(CRN) JOIN Course c ON c.course_ID=h.course_ID JOIN Semester se ON se.semester_ID=h.semester_ID LEFT JOIN Enrollment e ON e.student_ID=h.student_ID AND e.CRN=h.CRN LEFT JOIN Undergraduate ug ON ug.student_ID=s.student_ID WHERE h.student_ID=? AND h.CRN=?");$q->execute([$sid,$crn]);$row=$q->fetch();if(!$row)throw new AdminGradeDenied('A previously recorded exact course attempt is required.');
        if($row['student_Type']==='Graduate'){require_once __DIR__.'/graduate/GradeCorrection.php';return \Northbridge\Graduate\GradeCorrection::preview($this->pdo,$sid,$crn,$row);}
        if($row['student_Type']!=='Undergraduate'||$row['course_Type']!=='Undergraduate'||!in_array($row['undergraduate_student_Type'],['Full-Time','Part-Time'],true))throw new AdminGradeDenied('Graduate and unsupported academic grade policies remain blocked.');
        if($row['course_ID']!==$row['section_Course']||(int)$row['semester_ID']!==(int)$row['section_Semester']||!isset(Northbridge\Academic\Transcript::POINTS[$row['Grade']??''])||($row['enrollment_Semester']!==null&&((int)$row['enrollment_Semester']!==(int)$row['semester_ID']||$row['enrollment_Grade']!==$row['Grade'])))throw new AdminGradeDenied('Grade, enrollment or historical identity requires registrar review.');
        $phase=academic_semester_status($row['semester_Name']);if($phase==='Upcoming')throw new AdminGradeDenied('Future-semester grade corrections are not authorized.');
        $course=(new Northbridge\Academic\CourseVersions($this->pdo))->byID($row['course_ID']);if(!$course)throw new AdminGradeDenied('An exact reviewed undergraduate course version is required.');
        preg_match('/^(Spring|Fall) ([0-9]{4})$/D',$row['semester_Name'],$m);$term=(int)($m[2].($m[1]==='Fall'?'09':'02'));
        if(Northbridge\Academic\RebuildRegistrar::coursePropertiesForTerm($course['properties'],$term)===null)throw new AdminGradeDenied('The applicable historical course evidence requires review.');
        grade_correction_assert_integrity($this->pdo,$sid);$states=grade_correction_states($this->pdo,$sid);$state=$states[$crn]??null;
        $releases=student_grade_releases($this->pdo,$sid);if($phase!=='Completed'&&(!in_array($releases[$crn]['state']??null,['released','corrected'],true)||($releases[$crn]['grade']??null)!==$row['Grade']))throw new AdminGradeDenied('A valid released final Faculty grade is required for an unfinished semester.');
        $q=$this->pdo->prepare('SELECT receipt_ID FROM NB_FacultyGradeSubmission WHERE student_ID=? AND CRN=?');$q->execute([$sid,$crn]);$receipt=$q->fetchColumn()?:null;
        if($receipt!==null&&(!in_array($releases[$crn]['state']??null,['released','corrected'],true)||($releases[$crn]['grade']??null)!==$row['Grade']))throw new AdminGradeDenied('Original Faculty release evidence requires review.');
        $transcript=student_records_transcript($this->pdo,$sid);$totals=student_records_totals($transcript['attempts']);if($totals['gradeReview']||$totals['creditReview'])throw new AdminGradeDenied('Academic totals or repeat/version evidence requires review before correction.');
        $table=$row['undergraduate_student_Type']==='Full-Time'?'Full_Time_Undergraduate':'Part_Time_Undergraduate';$q=$this->pdo->prepare("SELECT * FROM `$table` WHERE student_ID=?");$q->execute([$sid]);$subtype=$q->fetch();if($subtype&&!in_array($subtype['Status'],['Current Student','Freshman','Sophomore','Junior','Senior'],true))throw new AdminGradeDenied('Former-student or degree-award status requires separate registrar review.');if(!$subtype)throw new AdminGradeDenied('Student classification requires review.');
        $q=$this->pdo->prepare('SELECT * FROM Student_History WHERE student_ID=? ORDER BY CRN');$q->execute([$sid]);$histories=$q->fetchAll();$q=$this->pdo->prepare('SELECT e.*,s.semester_Name FROM Enrollment e JOIN Semester s USING(semester_ID) WHERE e.student_ID=? ORDER BY e.CRN');$q->execute([$sid]);$enrollments=$q->fetchAll();
        $packet=compact('row','phase','course','state','receipt','totals','subtype','histories','enrollments','transcript');$version=Northbridge\Academic\CourseVersions::hash($packet);return$packet+compact('version','table')+['enabled'=>$this->enabled($sid,$crn)];
    }
    /** Pure impact preview over the exact loaded attempts, shared by the form and commit. */
    public static function projection(array $records,int $crn,string $phase,string $grade):array
    {
        $attempts=$records['attempts'];$flat=[];foreach($records['terms']as$t)foreach($t['rows']as$r)$flat[]=$r;
        usort($flat,static fn($a,$b)=>[$a['termOrder'],$a['display_course_ID'],$a['course_ID'],(int)$a['CRN']]<=>[$b['termOrder'],$b['display_course_ID'],$b['course_ID'],(int)$b['CRN']]);$indices=[];foreach($flat as$i=>$r)if((int)$r['CRN']===$crn)$indices[]=$i;
        if(count($indices)!==1||!isset(Northbridge\Academic\Transcript::POINTS[$grade]))throw new AdminGradeDenied('Exact supported transcript attempt could not be resolved.');
        if($phase==='Completed')$attempts[$indices[0]]['grade']=$grade;return student_records_totals($attempts);
    }
    public function project(array $p,int $crn,string $grade):array
    {
        if(empty($p['graduate']))return self::projection($p['transcript'],$crn,$p['phase'],$grade);
        if(!array_key_exists($grade,\Northbridge\Graduate\ProjectPolicy::definition()['gradePoints']))throw new AdminGradeDenied('Choose an approved graduate letter grade.');
        return \Northbridge\Graduate\GradeCorrection::totals(\Northbridge\Graduate\GradeCorrection::evaluator($this->pdo,(int)$p['row']['student_ID'])->correctionProjection((int)$p['row']['student_ID'],$p['course']['graduateTerm'],$crn,$grade,$p['phase']==='Completed'));
    }
    public function save(int $sid,int $crn,int $manual,string $version,string $grade,string $reason,string $evidence,bool $attest,string $requestKey,?Closure $fault=null):array
    {
        if($this->pdo->inTransaction())throw new LogicException('Independent correction transaction required.');
        if(!in_array($manual,[76,85],true)||!preg_match('/^[a-f0-9]{64}$/D',$version)||!preg_match('/^[a-f0-9]{32}$/D',$requestKey)||!isset(Northbridge\Academic\Transcript::POINTS[$grade])||!$attest||trim($reason)===''||mb_strlen($reason)>1000||trim($evidence)===''||mb_strlen($evidence)>500)throw new AdminGradeDenied('Provide an allowed final letter grade, request evidence, reason and authorization attestation.');
        $this->authorize(true);
        try{$this->pdo->beginTransaction();$q=$this->pdo->prepare('SELECT student_ID FROM Student WHERE student_ID=? FOR UPDATE');$q->execute([$sid]);if(!$q->fetchColumn())throw new AdminGradeDenied('Student could not be found.');
            $this->authorize(true);$q=$this->pdo->prepare('SELECT CRN FROM Course_Section WHERE CRN=? FOR UPDATE');$q->execute([$crn]);if(!$q->fetchColumn())throw new AdminGradeDenied('Course section could not be found.');
            foreach(['Enrollment','Student_History','NB_FacultyGradeSubmission','NB_AdminGradeCorrection']as$t){$q=$this->pdo->prepare("SELECT student_ID FROM `$t` WHERE student_ID=? AND CRN=? FOR UPDATE");$q->execute([$sid,$crn]);$q->fetchAll();}
            $before=$this->preview($sid,$crn);if(!$before['enabled'])throw new AdminGradeDenied('Grade correction is unavailable: the required correction authorization is not active. No grade was changed.');
            if(!hash_equals($before['version'],$version))throw new AdminGradeDenied('The attempt, academic context or correction history changed. Review a fresh form.');
            if($before['row']['Grade']===$grade){$this->pdo->commit();return['changed'=>false,'grade'=>$grade];}
            $new=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');$id=bin2hex(random_bytes(16));$state=$before['state'];
            $after=$this->project($before,$crn,$grade);if($after['creditReview']||$after['gradeReview'])throw new AdminGradeDenied('The corrected repeat/credit result requires registrar review.');
            $q=$this->pdo->prepare('UPDATE Student_History SET Grade=? WHERE student_ID=? AND CRN=? AND Grade=?');$q->execute([$grade,$sid,$crn,$before['row']['Grade']]);if($q->rowCount()!==1)throw new AdminGradeDenied('The history grade changed. No correction was saved.');if($fault)$fault('history');
            if($before['row']['enrollment_Semester']!==null){$q=$this->pdo->prepare('UPDATE Enrollment SET Grade=? WHERE student_ID=? AND CRN=? AND semester_ID=? AND Grade=?');$q->execute([$grade,$sid,$crn,$before['row']['semester_ID'],$before['row']['Grade']]);if($q->rowCount()!==1)throw new AdminGradeDenied('The enrollment changed. No correction was saved.');}if($fault)$fault('enrollment');
            $afterYear=(int)$before['row']['student_Year'];if($before['phase']==='Completed'){if(empty($before['graduate'])){$afterYear=self::year((float)$after['earnedCredits']);$this->pdo->prepare('UPDATE Student SET student_Year=? WHERE student_ID=?')->execute([$afterYear,$sid]);if($fault)$fault('year');}$this->pdo->prepare('UPDATE `'.$before['table'].'` SET credits_Earned=? WHERE student_ID=?')->execute([$after['earnedCredits'],$sid]);if($fault)$fault('credits');}
            $review=array_values(array_map(static fn($r)=>['CRN'=>(int)$r['CRN'],'semester_ID'=>(int)$r['semester_ID'],'reason'=>'Re-evaluate dependent eligibility after completed grade correction; enrollment preserved.'],array_filter($before['enrollments'],static fn($r)=>(int)$r['CRN']!==$crn&&academic_semester_status($r['semester_Name'])!=='Completed')));
            $row=['correction_ID'=>$id,'student_ID'=>$sid,'CRN'=>$crn,'course_ID'=>$before['row']['course_ID'],'semester_ID'=>(int)$before['row']['semester_ID'],'admin_ID'=>$this->adminID,'manual_Case'=>$manual,'revision_No'=>($state['revision']??0)+1,'previous_ID'=>$state['head']??null,'receipt_ID'=>$before['receipt'],'original_Grade'=>$before['row']['Grade'],'corrected_Grade'=>$grade,'corrected_At'=>$new,'request_Key'=>$requestKey];
            $ordinary=empty($before['graduate'])&&AdminCorrectionPolicy::enabled();
            $payload=$row+['previousHash'=>$state['hash']??null,'policy'=>!empty($before['graduate'])?\Northbridge\Graduate\GradeCorrection::POLICY:($ordinary?AdminCorrectionPolicy::REVISION:'NB-admin-UG-correction-v1'),'authorized'=>true,'actorSecurity'=>'Write','synthetic'=>!empty($before['graduate'])?$before['authority']['approval']['synthetic']:!$ordinary,'reason'=>trim($reason),'evidence'=>trim($evidence),'versionKey'=>$before['course']['version_Key'],'beforeDigest'=>$version,'beforeTotals'=>$before['totals'],'afterTotals'=>$after,'beforeYear'=>(int)$before['row']['student_Year'],'afterYear'=>$afterYear,'phase'=>$before['phase'],'downstreamReview'=>$before['phase']==='Completed'?$review:[],'formalClearance'=>'Not granted by a correction'];
            if($ordinary)$payload+=['targetDatabase'=>(string)$this->pdo->query('SELECT DATABASE()')->fetchColumn(),'correctionPolicy'=>AdminCorrectionPolicy::definition(),'correctionPolicyHash'=>Northbridge\Academic\CourseVersions::hash(AdminCorrectionPolicy::definition())];
            if(!empty($before['graduate']))$payload+=['graduateCompletionVerified'=>$before['phase']==='Completed','correctionAuthority'=>$before['authority'],'projectPolicyRevision'=>\Northbridge\Graduate\ProjectPolicy::VERSION,'projectPolicyHash'=>\Northbridge\Graduate\Identity::hash(\Northbridge\Graduate\ProjectPolicy::definition())];
            $row['payload_JSON']=json_encode($payload,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION);$row['payload_Hash']=Northbridge\Academic\CourseVersions::hash($payload);$cols=array_keys($row);$this->pdo->prepare('INSERT INTO NB_AdminGradeCorrection(`'.implode('`,`',$cols).'`) VALUES('.implode(',',array_fill(0,count($cols),'?')).')')->execute(array_values($row));if($fault)$fault('ledger');
            $this->authorize(true);grade_correction_assert_integrity($this->pdo,$sid);if(empty($before['graduate'])&&!$this->enabled($sid,$crn))throw new AdminGradeDenied('Correction authorization changed before commit.');
            if(!empty($before['graduate'])){$reg=\Northbridge\Graduate\AcademicOperations::registry();$a=$before['authority'];$key=$sid.':'.$before['course']['graduateTerm'].':correction';if(\Northbridge\Graduate\Identity::hash($reg['operations'][$key]??null)!==\Northbridge\Graduate\Identity::hash(['payload'=>$a['payload'],'approval'=>$a['approval']])||in_array($a['packetHash'],$reg['revoked']??[],true))throw new AdminGradeDenied('Graduate correction authority changed before commit.');}
            $actual=!empty($before['graduate'])?\Northbridge\Graduate\GradeCorrection::totals(\Northbridge\Graduate\GradeCorrection::evaluator($this->pdo,$sid)->forStudent($sid,$before['course']['graduateTerm'])):student_records_totals(student_records_transcript($this->pdo,$sid)['attempts']);if($actual!==$after)throw new AdminGradeDenied('Academic reconciliation requires review. No correction was saved.');$this->pdo->commit();return['changed'=>true,'grade'=>$grade,'id'=>$id,'after'=>$after];
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }
}
