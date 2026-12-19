<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';
require_once __DIR__.'/Policy.php';
require_once __DIR__.'/CourseVersion.php';

/** Exact credit facts. Optional additive schema leaves legacy records unchanged. */
final class CreditRecording
{
    public static function installed(\PDO $pdo):bool
    {
        static $cache;
        $cache??=new \WeakMap();
        if(isset($cache[$pdo]))return $cache[$pdo];
        $q=$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='NB_GraduateSectionCredit'");return $cache[$pdo]=(int)$q->fetchColumn()===1;
    }
    public static function range(array $requirements,string $key,array $course):array
    {
        $r=$requirements['courseCreditRules'][$key]??null;
        if($r===null)return ['minimum'=>(float)$course['credits'],'maximum'=>(float)$course['credits']];
        if(!is_array($r)||!isset($r['minimum'],$r['maximum'])||Policy::creditUnits($r['minimum'])>Policy::creditUnits($r['maximum']))throw new \DomainException('Graduate course credit limits require review.');
        return $r;
    }
    public static function validateAmount(mixed $credits,array $rule):float
    {
        $units=Policy::creditUnits($credits);
        if($units<Policy::creditUnits($rule['minimum'])||$units>Policy::creditUnits($rule['maximum']))throw new \DomainException('Section credits exceed the approved course-version range.');
        return $units/100;
    }
    /** No public form can supply approval authority. Private operator packet only. */
    public static function approveSection(\PDO $pdo,int $crn,string $approvalKey):void
    {
        if(PHP_SAPI!=='cli'||getenv('NORTHBRIDGE_GRADUATE_SECTION_CREDIT_OPERATOR')!=='1')throw new \DomainException('Offering-credit publication requires the reviewed operator workflow.');
        require_once __DIR__.'/Repository.php';
        if(PHP_SAPI!=='cli'||getenv('NORTHBRIDGE_GRADUATE_SECTION_CREDIT_OPERATOR')!=='1')throw new \DomainException('Operator-reviewed offering-credit approval is required.');
        if($pdo->inTransaction())throw new \LogicException('Independent section-credit transaction required.');
        require_once __DIR__.'/Repository.php';
        $path=realpath(getenv('NORTHBRIDGE_GRADUATE_SECTION_CREDIT_FILE')?:'');$root=realpath(__DIR__.'/../..');
        if(!$path||str_starts_with($path,$root.'/')||!is_readable($path))throw new \DomainException('Reviewed offering-credit approval is required.');
        $registry=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);$p=$registry['packets'][$approvalKey]??null;
        if(($registry['version']??null)!==1||!is_array($p)||($p['approved']??null)!==true||($p['revoked']??true)!==false||($p['database']??null)!==$pdo->query('SELECT DATABASE()')->fetchColumn()||($p['CRN']??null)!==$crn||!is_string($p['reviewedBy']??null)||trim($p['reviewedBy'])===''||!is_string($p['sourceReference']??null)||trim($p['sourceReference'])==='')throw new \DomainException('Offering-credit authority is missing, stale or revoked.');
        $hash=Identity::hash($p);$registryHash=hash_file('sha256',$path);
        if(!preg_match('/^[a-f0-9]{64}$/D',$approvalKey)||!hash_equals($hash,$approvalKey))throw new \DomainException('Offering-credit approval identity does not match its exact packet.');
        try{$pdo->beginTransaction();
            $q=$pdo->prepare('SELECT cs.*,c.course_Type FROM Course_Section cs JOIN Course c USING(course_ID) WHERE CRN=? FOR UPDATE');$q->execute([$crn]);$s=$q->fetch(\PDO::FETCH_ASSOC);
            $q=$pdo->prepare('SELECT * FROM NB_GraduateCourseVersion WHERE course_Key=? FOR SHARE');$q->execute([$p['courseKey']??'']);$c=$q->fetch(\PDO::FETCH_ASSOC);
            $q=$pdo->prepare('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=? FOR SHARE');$q->execute([$p['programKey']??'']);$v=$q->fetch(\PDO::FETCH_ASSOC);
            $q=$pdo->prepare('SELECT 1 FROM NB_GraduateProgramCourse WHERE program_Key=? AND course_Key=?');$q->execute([$p['programKey']??'',$p['courseKey']??'']);$linked=(bool)$q->fetchColumn();
            if(!$s||!$c||!$v||!$linked||$s['course_Type']!=='Graduate'||$c['relational_Course_ID']!==$s['course_ID']||(int)$s['semester_ID']!==($p['semesterId']??null)||$s['course_ID']!==($p['physicalCourseId']??null)||!hash_equals(Identity::hash($c),$p['courseVersionHash']??'')||!hash_equals(Identity::hash($v),$p['programVersionHash']??''))throw new \DomainException('Offering credits do not match exact published identities.');
            $q=$pdo->prepare('SELECT * FROM NB_GraduateSource WHERE source_ID=? FOR SHARE');$q->execute([$c['source_ID']]);$source=$q->fetch(\PDO::FETCH_ASSOC);
            if(!$source||Identity::hash($source)!==($p['sourceHash']??null)||$c['degree_Level']!==$v['degree_Level'])throw new \DomainException('Offering-credit source identity requires review.');
            $programSource=$source;
            if($v['source_ID']!==$c['source_ID']){$q->execute([$v['source_ID']]);$programSource=$q->fetch(\PDO::FETCH_ASSOC);if(!$programSource||Identity::hash($programSource)!==($p['programSourceHash']??null))throw new \DomainException('The independent program-source approval requires review.');}
            $synthetic=($p['synthetic']??false)===true;
            if($synthetic){if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='northbridge_ow_rebuild_2026_136'||!FixtureScope::source($pdo,$c['source_ID'])||!FixtureScope::source($pdo,$v['source_ID'])||$c['review_Status']!=='synthetic'||$v['review_Status']!=='synthetic'||$source['authority']!=='synthetic'||$source['review_Status']!=='synthetic'||$programSource['authority']!=='synthetic'||$programSource['review_Status']!=='synthetic')throw new \DomainException('Synthetic credit authority is isolated to136.');}
            elseif($c['review_Status']!=='verified'||$v['review_Status']!=='verified'||$source['review_Status']!=='verified'||$programSource['review_Status']!=='verified'||!in_array($source['authority'],['official','northbridge'],true)||!in_array($programSource['authority'],['official','northbridge'],true))throw new \DomainException('Published reviewed credit authority is required.');
            $q=$pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$s['semester_ID']]);$name=$q->fetchColumn();$term=is_string($name)?Repository::term($name):null;
            if($term===null||!CourseVersion::applies($c,$term))throw new \DomainException('Offering-credit term is outside its version.');
            $r=self::range(json_decode($v['requirements_JSON'],true,512,JSON_THROW_ON_ERROR),$c['course_Key'],$c);$credits=self::validateAmount($p['credits']??null,$r);
            $q=$pdo->prepare('SELECT 1 FROM Enrollment WHERE CRN=? UNION SELECT 1 FROM Student_History WHERE CRN=? LIMIT 1');$q->execute([$crn,$crn]);if($q->fetchColumn())throw new \DomainException('Offering credits must be approved before enrollment or history exists.');
            $pdo->prepare('INSERT INTO NB_GraduateSectionCredit(CRN,semester_ID,course_ID,course_Key,program_Key,credits,receipt_ID,approval_Hash,evidence_JSON,recorded_At) VALUES(?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(6))')->execute([$crn,$s['semester_ID'],$s['course_ID'],$c['course_Key'],$v['program_Key'],$credits,bin2hex(random_bytes(16)),$hash,json_encode($p,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)]);
            if(hash_file('sha256',$path)!==$registryHash)throw new \DomainException('Offering-credit approval changed during submission.');
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public static function section(\PDO $p,array $r,?int $sid=null):array{return self::sections($p,[$r],$sid)[0];}
    public static function enrollment(\PDO $p,array $r,?int $sid=null):array{return self::enrollments($p,[$r],$sid)[0];}
    public static function attempt(\PDO $p,array $r,?int $sid=null):array{return self::attempts($p,[$r],$sid)[0];}
    public static function sections(\PDO $p,array $r,?int $sid=null):array{return self::decorate($p,$r,'section',$sid);}
    public static function enrollments(\PDO $p,array $r,?int $sid=null):array{return self::decorate($p,$r,'enrollment',$sid);}
    public static function attempts(\PDO $p,array $r,?int $sid=null):array{return self::decorate($p,$r,'attempt',$sid);}
    private static function decorate(\PDO $pdo,array $rows,string $kind,?int $sid):array
    {
        if(!$rows||!self::installed($pdo))return $rows;
        $ids=array_values(array_unique(array_filter(array_map(static fn($r)=>(int)($r['CRN']??0),$rows))));if(!$ids)return $rows;
        $table=match($kind){'section'=>'NB_GraduateSectionCredit','enrollment'=>'NB_GraduateEnrollmentCredit','attempt'=>'NB_GraduateAttemptCredit'};
        $sql=$kind==='section'?'SELECT r.*,r.receipt_ID section_Receipt_ID FROM NB_GraduateSectionCredit r':'SELECT r.*,s.approval_Hash,s.evidence_JSON FROM '.$table.' r JOIN NB_GraduateSectionCredit s ON s.receipt_ID=r.section_Receipt_ID';
        $q=$pdo->prepare($sql.' WHERE r.CRN IN ('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute($ids);$facts=[];foreach($q->fetchAll(\PDO::FETCH_ASSOC)as$f)$facts[$f['CRN'].':'.($f['student_ID']??0)]=$f;
        $required=[];
        if($kind!=='section'){$q=$pdo->prepare('SELECT CRN FROM NB_GraduateSectionCredit WHERE CRN IN ('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute($ids);foreach($q->fetchAll(\PDO::FETCH_COLUMN)as$id)$required[(int)$id]=true;}
        foreach($rows as&$row){$id=$sid??(isset($row['student_ID'])?(int)$row['student_ID']:null);$f=$facts[($row['CRN']??0).':'.($kind==='section'?0:($id??0))]??null;if(!$f){if(isset($required[(int)($row['CRN']??0)]))throw new \DomainException('Recorded graduate enrollment or attempt credits are missing.');continue;}
            if(($row['course_ID']??null)!==$f['course_ID']||(int)($row['semester_ID']??0)!==(int)$f['semester_ID']||($row['course_Type']??'Graduate')!=='Graduate')throw new \DomainException('Recorded graduate credits conflict with academic identities.');
            $proof=json_decode($f['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
            if(!hash_equals($f['approval_Hash'],Identity::hash($proof))||($proof['courseKey']??null)!==$f['course_Key']||($proof['CRN']??null)!==(int)$f['CRN']||($proof['semesterId']??null)!==(int)$f['semester_ID']||($proof['physicalCourseId']??null)!==$f['course_ID']||Policy::creditUnits($proof['credits']??null)!==Policy::creditUnits($f['credits']))throw new \DomainException('Recorded graduate credit evidence requires review.');
            $physical=$row['physical_Credits']??$row['course_Credits']??$row['original_Credits']??$row['credits']??null;
            if($physical!==null)$row['physical_Credits']=$physical;
            $row['course_Credits']=(float)$f['credits'];foreach(['original_Credits','credits']as$key)if(array_key_exists($key,$row))$row[$key]=(float)$f['credits'];
            $row['credit_Review']='recorded-approved';$row['credit_Receipt']=['kind'=>$kind,'courseKey'=>$f['course_Key'],'sectionReceiptId'=>$f['section_Receipt_ID'],'credits'=>(float)$f['credits'],'receiptHash'=>$f['approval_Hash']];
        }unset($row);return $rows;
    }
    public static function recordEnrollment(\PDO $pdo,int $sid,int $crn):void
    {
        if(!self::installed($pdo))return;if(!$pdo->inTransaction())throw new \LogicException('Enrollment credit snapshot requires the enrollment transaction.');
        $q=$pdo->prepare('SELECT * FROM NB_GraduateSectionCredit WHERE CRN=? FOR SHARE');$q->execute([$crn]);$s=$q->fetch(\PDO::FETCH_ASSOC);if(!$s)return;
        $pdo->prepare('INSERT INTO NB_GraduateEnrollmentCredit(student_ID,CRN,semester_ID,course_ID,course_Key,credits,section_Receipt_ID) VALUES(?,?,?,?,?,?,?)')->execute([$sid,$crn,$s['semester_ID'],$s['course_ID'],$s['course_Key'],$s['credits'],$s['receipt_ID']]);
    }
    public static function recordAttempt(\PDO $pdo,int $sid,int $crn):void
    {
        if(!self::installed($pdo))return;if(!$pdo->inTransaction())throw new \LogicException('Attempt credit snapshot requires the grading transaction.');
        $q=$pdo->prepare('SELECT * FROM NB_GraduateEnrollmentCredit WHERE student_ID=? AND CRN=? FOR SHARE');$q->execute([$sid,$crn]);$s=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$s){$q=$pdo->prepare('SELECT 1 FROM NB_GraduateSectionCredit WHERE CRN=?');$q->execute([$crn]);if($q->fetchColumn())throw new \DomainException('Enrolled graduate credit evidence is missing.');return;}
        $pdo->prepare('INSERT INTO NB_GraduateAttemptCredit(student_ID,CRN,semester_ID,course_ID,course_Key,credits,section_Receipt_ID,recorded_At) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP(6))')->execute([$sid,$crn,$s['semester_ID'],$s['course_ID'],$s['course_Key'],$s['credits'],$s['section_Receipt_ID']]);
    }
}
