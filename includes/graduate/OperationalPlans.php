<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/MetadataRevision.php';require_once __DIR__.'/SourcePlans.php';require_once __DIR__.'/Repository.php';require_once __DIR__.'/GraduateDisposition.php';require_once __DIR__.'/PublicationStatus.php';require_once __DIR__.'/../student-registration.php';
/** Read-only operational review. A plan never executes a binding or enrollment. */
final class OperationalPlans
{
    public static function packet(\PDO $pdo):array
    {
        $path=realpath(getenv('NORTHBRIDGE_GRADUATE_OPERATIONS_FILE')?:'');$root=realpath(__DIR__.'/../..');$hash=getenv('NORTHBRIDGE_GRADUATE_OPERATIONS_SHA256');
        if(!$path||!is_readable($path)||str_starts_with($path,$root.'/')||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||hash_file('sha256',$path)!==$hash)throw new \DomainException('The reviewed graduate operations packet is unavailable.');
        $p=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if(($p['version']??null)!==1||($p['kind']??null)!=='graduate-operations-review133'||($p['database']??null)!==$pdo->query('SELECT DATABASE()')->fetchColumn()||($p['executable']??null)!==false||($p['academicActivationAllowed']??null)!==false||!is_array($p['students']??null)||!is_array($p['sections']??null)||!is_array($p['dispositions']??null))throw new \DomainException('The graduate operations packet does not match this database.');
        $ids=array_keys($p['students']);$expected=$p['scope']['originalStudentIds']??[];sort($ids);sort($expected);if($ids!==$expected||count($ids)!==1138)throw new \DomainException('The original graduate cohort requires exact review.');
        return$p;
    }
    /** Factual inventory for the explicitly isolated curated cohort, never activation authority. */
    public static function curatedInventory(\PDO $pdo):?array
    {
        require_once __DIR__.'/FixtureScope.php';
        $scope=FixtureScope::integration147($pdo);if(!$scope)return null;
        $ids=[];foreach(array_keys($scope['students']??[])as$id)if(FixtureScope::curatedStudent147($pdo,(int)$id))$ids[]=(int)$id;
        if(!$ids)return ['programs'=>[],'students'=>0,'provisioningReceipts'=>0,'disposableOnly'=>true];
        $q=$pdo->prepare("SELECT p.program_Code,p.program_Name,p.degree_Level,p.program_Key,p.catalog_Version,COUNT(DISTINCT g.student_ID) studentCount,COUNT(DISTINCT r.student_ID) receiptCount FROM NB_GraduateProgramVersion p JOIN NB_GraduateAssignment a ON a.program_Key=p.program_Key AND a.approval_Status='approved' JOIN Graduate_Student g ON g.student_ID=a.student_ID JOIN User u ON u.user_ID=g.student_ID LEFT JOIN NB_GraduateProvisioningReceipt r ON r.student_ID=g.student_ID WHERE g.student_ID IN(".implode(',',array_fill(0,count($ids),'?')).") GROUP BY p.program_Code,p.program_Name,p.degree_Level,p.program_Key,p.catalog_Version ORDER BY p.degree_Level,p.program_Name");$q->execute($ids);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        $publication=PublicationStatus::inventory($pdo);foreach($rows as&$r)$r['published']=($publication[$r['program_Key']]['published']??false)===true;unset($r);
        return ['programs'=>$rows,'students'=>array_sum(array_column($rows,'studentCount')),'provisioningReceipts'=>array_sum(array_column($rows,'receiptCount')),'disposableOnly'=>true];
    }
    /** Counts exact recorded program assignments without conferring academic authority. */
    public static function recordedInventory(\PDO $pdo):array
    {
        return $pdo->query("SELECT p.program_Name,p.degree_Level,p.catalog_Version,p.review_Status,
            COUNT(DISTINCT r.student_ID) AS studentCount
            FROM NB_GraduateProvisioningReceipt r
            JOIN NB_GraduateAssignment a ON a.assignment_ID=r.assignment_ID AND a.student_ID=r.student_ID
            JOIN NB_GraduateProgramVersion p ON p.program_Key=a.program_Key
            WHERE a.approval_Status='approved'
            GROUP BY p.program_Key,p.program_Name,p.degree_Level,p.catalog_Version,p.review_Status
            ORDER BY p.program_Name,p.catalog_Version")->fetchAll(\PDO::FETCH_ASSOC);
    }
    /** Exact accepted immutable metadata pins, not a self-asserted verified database flag. */
    public static function verifiedMetadata(array $v,array $pin):bool
    {
        if(($v['immutableVersionReviewRequired']??false)===true)return false;
        if(($pin['metadataOnly']??null)!==true||!is_string($pin['acceptedCheckpoint']??null))return false;
        foreach(['p'=>'programHash','m'=>'mappingHash','i'=>'identityHash','major'=>'majorHash','links'=>'linksHash','courses'=>'coursesHash','physical'=>'physicalHash','sources'=>'sourcesHash','policy'=>'policyHash']as$key=>$hash)if(!isset($v[$key])||($pin[$hash]??null)!==Identity::hash($v[$key]))return false;
        $p=$v['p'];$r=json_decode($p['requirements_JSON']??'null',true);$source=$v['sources'][$p['source_ID']]??null;
        if($p['review_Status']!=='verified'||!$source||$source['review_Status']!=='verified'||!in_array($source['authority'],['northbridge','official'],true)||!is_array($r)||!is_int($r['firstTerm']??null))return false;
        $policy=$v['policy'];$policySource=$v['sources'][$policy['source_ID']??'']??null;
        if(($policy['policy_Key']??null)!==($p['policy_Key']??null)||($policy['degree_Level']??null)!==$p['degree_Level']||($policy['review_Status']??null)!=='verified'||!$policySource||$policySource['review_Status']!=='verified')return false;
        try{Policy::validate(json_decode($policy['policy_JSON'],true,512,JSON_THROW_ON_ERROR));}catch(\Throwable){return false;}
        if($v['m']['program_Key']!==$p['program_Key']||(int)$v['m']['major_ID']!==(int)$v['i']['major_ID']||(int)$v['major']['major_ID']!==(int)$v['i']['major_ID']||$v['i']['program_Code']!==$p['program_Code']||$v['i']['degree_Level']!==$p['degree_Level']||$v['i']['track']!==$p['track']||(int)$v['major']['dept_ID']!==(int)$v['i']['dept_ID'])return false;
        $required=$r['required']??null;$pools=$r['electives']??null;if(!is_array($required)||!is_array($pools)||!$required)return false;$need=$required;
        foreach($pools as$pool){if(!is_int($pool['count']??null)||$pool['count']<1||!is_array($pool['courses']??null)||$pool['count']>count($pool['courses']))return false;$need=array_merge($need,$pool['courses']);}
        $links=[];foreach($v['links']as$l){if($l['program_Key']!==$p['program_Key']||isset($links[$l['course_Key']]))return false;$links[$l['course_Key']]=$l;}
        foreach($v['courses']as$key=>$c){$physical=$v['physical'][$c['relational_Course_ID']]??null;$src=$v['sources'][$c['source_ID']]??null;
            if(!$physical||!$src||$src['review_Status']!=='verified'||!in_array($src['authority'],['northbridge','official'],true)||$c['review_Status']!=='verified'||$c['degree_Level']!==$p['degree_Level']||!CourseVersion::applies($c,$r['firstTerm'])||$physical['course_Type']!=='Graduate'||$physical['course_ID']!==$c['relational_Course_ID']||$physical['course_Name']!==$c['title']||!isset($links[$key]))return false;
            try{if(Policy::creditUnits($physical['course_Credits'])!==Policy::creditUnits($c['credits']))return false;}catch(\DomainException){return false;}
        }
        foreach(array_unique($need)as$key)if(!isset($v['courses'][$key],$links[$key])||$links[$key]['category']!==(in_array($key,$required,true)?'Required':'Elective'))return false;
        return true;
    }
    /** A pinned predecessor is not verified when its native edition group is contradictory. */
    public static function immutableMetadataReadable(\PDO $pdo,array $records):bool
    {
        try{MetadataRevision::assertReadable($pdo,'program',$records['p']);foreach($records['courses']as$c)MetadataRevision::assertReadable($pdo,'course',$c);return true;}
        catch(\Throwable){return false;}
    }
    private static function metadataRows(\PDO $pdo,array $p):array
    {
        $one=static function(string$table,string$column,mixed$value)use($pdo):array{$q=$pdo->prepare("SELECT * FROM `$table` WHERE `$column`=?");$q->execute([$value]);return$q->fetch(\PDO::FETCH_ASSOC)?:[];};
        $m=$one('NB_GraduateProgramIdentityVersion','program_Key',$p['program_Key']);$i=$one('NB_GraduateProgramIdentity','major_ID',$m['major_ID']??0);$major=$one('Major','major_ID',$m['major_ID']??0);$q=$pdo->prepare('SELECT * FROM NB_GraduateProgramCourse WHERE program_Key=? ORDER BY course_Key');$q->execute([$p['program_Key']]);$links=$q->fetchAll(\PDO::FETCH_ASSOC);$courses=[];$physical=[];$sources=[];
        foreach($links as$l){$c=$one('NB_GraduateCourseVersion','course_Key',$l['course_Key']);if(!$c)continue;$courses[$c['course_Key']]=$c;$physical[$c['relational_Course_ID']]=$one('Course','course_ID',$c['relational_Course_ID']);$sources[$c['source_ID']]=$one('NB_GraduateSource','source_ID',$c['source_ID']);}
        $sources[$p['source_ID']]=$one('NB_GraduateSource','source_ID',$p['source_ID']);$policy=$one('NB_GraduatePolicyVersion','policy_Key',$p['policy_Key']);$records=compact('p','m','i','major','links','courses','physical','sources','policy');$records['immutableVersionReviewRequired']=!self::immutableMetadataReadable($pdo,$records);return$records;
    }
    public static function metrics(\PDO $pdo,array $packet,array $book):array
    {
        $ids=array_keys($packet['students']);$marks=implode(',',array_fill(0,count($ids),'?'));$q=$pdo->prepare("SELECT COUNT(*) FROM NB_GraduateAssignment WHERE student_ID IN($marks) AND approval_Status='approved'");$q->execute($ids);$recorded=(int)$q->fetchColumn();$bindings=0;
        foreach($packet['dispositions']as$sid=>$d)if($d['disposition']==='approved-bound'){$c=(new Repository($pdo))->context((int)$sid,$packet['scope']['asOfTerm']);$q=$pdo->prepare('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?');$q->execute([$d['programKey']]);$version=$q->fetch(\PDO::FETCH_ASSOC);if($c['status']==='configured'&&$version&&Identity::hash($version)===$d['programVersionHash'])$bindings++;}
        $publication=PublicationStatus::inventory($pdo);
        $pub=$pdo->query("SELECT * FROM NB_GraduateProgramVersion WHERE review_Status='verified'")->fetchAll(\PDO::FETCH_ASSOC);$programs=[];$published=0;$associated=0;
        foreach($book['programs']as$p){$versions=array_values(array_filter($pub,fn($v)=>$v['program_Code']===$p['program']['code']&&$v['degree_Level']===$p['program']['degreeLevel']));$valid=[];$recordedVersions=[];
            foreach($versions as$v){$records=self::metadataRows($pdo,$v);$pin=$packet['acceptedMetadata'][$v['program_Key']]??null;$verified=($pin&&self::verifiedMetadata($records,$pin))||($publication[$v['program_Key']]['published']??false)===true;$recordedVersions[]=['programKey'=>$v['program_Key'],'catalogVersion'=>$v['catalog_Version'],'metadataReviewRequired'=>!$verified];if(!$verified)continue;$req=json_decode($v['requirements_JSON'],true,512,JSON_THROW_ON_ERROR);$valid[]=['version'=>$v['program_Key'],'courseAssociationsVerified'=>true,'academicActivationAllowed'=>$req['academicActivationAllowed']??false];}
            $has=(bool)$valid;$published+=(int)$has;$associated+=(int)$has;$programs[]=['code'=>$p['program']['code'],'name'=>$p['program']['name'],'degree'=>$p['program']['degreeLevel'],'publishedApprovedMetadata'=>$has,'verifiedCourseAssociations'=>$has,'versions'=>$valid,'recordedVersions'=>$recordedVersions,'metadataReviewRequired'=>(bool)array_filter($recordedVersions,fn($v)=>$v['metadataReviewRequired']),'editionSourceDocumentVerified'=>$p['editionSpecificSourceVerified']??(bool)$p['sourceReview'],'newSourceProposalApproved'=>false,'originalBindingsCertified'=>false];
        }
        $currentFuture=array_filter($packet['sections'],fn($s)=>in_array($s['semesterId'],[1,2],true));$dated=count(array_filter($currentFuture,fn($s)=>($s['meetingEvidenceVerified']??false)===true));
        return['programs'=>$programs,'counts'=>['approvedCurriculaPublished'=>$published,'verifiedCourseAssociationPrograms'=>$associated,'selectedPrograms'=>22,'originalStudents'=>1138,'recordedApprovedAssignmentRows'=>$recorded,'approvedOriginalBindings'=>$bindings,'certifiedOriginalDegreeAudits'=>$bindings===0?0:null,'certifiedOriginalEnrollmentEligibility'=>$bindings===0?0:null,'authorizedOriginalEnrollmentsExecuted'=>0,'currentSpringSections'=>count($currentFuture),'approvedDatedCurrentSpringOfferings'=>$dated,'operationalAcademicPrograms'=>0],'dispositions'=>$packet['summary']['dispositions'],'fullGraduateReadiness'=>'NO-GO','academicAuthority'=>false,'recordsChanged'=>0];
    }
    public static function enrollmentPreview(\PDO $pdo,array $packet,int $sid,int $crn):array
    {
        if(!isset($packet['students'][$sid],$packet['dispositions'][$sid],$packet['sections'][$crn]))throw new \DomainException('Select an exact original graduate student and recorded graduate section.');
        $student=$packet['students'][$sid];$section=$packet['sections'][$crn];$q=$pdo->prepare('SELECT s.major_ID,g.Program,g.graduate_Student_Type,l.lock_var FROM Student s JOIN Graduate_Student g USING(student_ID) JOIN Login l ON l.user_ID=s.student_ID WHERE s.student_ID=?');$q->execute([$sid]);$r=$q->fetch();$degree=$r&&$r['Program']==="Master's"?'Masters':($r&&$r['Program']==='PhD'?'PhD':null);
        if(!$r||(int)$r['major_ID']!==$student['legacyMajorId']||$degree!==$student['degreeLevel']||$r['graduate_Student_Type']!==$student['employment']||(bool)$r['lock_var']!==$student['accountLocked'])throw new \DomainException('The student facts changed after the reviewed snapshot.');
        $q=$pdo->prepare('SELECT course_ID,semester_ID FROM Course_Section WHERE CRN=?');$q->execute([$crn]);$r=$q->fetch();if(!$r||$r['course_ID']!==$section['courseId']||(int)$r['semester_ID']!==$section['semesterId'])throw new \DomainException('The recorded section differs from its reviewed identity.');
        $service=new \StudentRegistration($pdo,$sid,\student_registration_policy());$evaluation=$service->evaluate($crn,'register');
        return['studentId'=>$sid,'CRN'=>$crn,'physicalCourseId'=>$r['course_ID'],'semesterId'=>(int)$r['semester_ID'],'disposition'=>$packet['dispositions'][$sid]['disposition'],'existingRegistrationServiceAllowed'=>$evaluation['allowed'],'existingRegistrationServiceReasons'=>$evaluation['reasons'],'snapshotDispositionHash'=>$packet['dispositions'][$sid]['dispositionHash'],'recordsChanged'=>0,'status'=>'review-required','executable'=>false,'academicActivationAllowed'=>false,'registrationAllowed'=>false,'reason'=>'This inspection cannot bind a program, approve an offering or execute enrollment. Separate exact student/section/term authorization is required.'];
    }
}
