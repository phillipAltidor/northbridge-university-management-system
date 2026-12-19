<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';
require_once __DIR__.'/Policy.php';
require_once __DIR__.'/CourseVersion.php';

/** Internal transaction helper; caller must authorize an exact publication packet. */
final class CoursePublication
{
    /** Referencing an already published version never inserts or amends that row. */
    public static function versionAction(array $course):string
    {
        $action=$course['versionAction']??'create-new';
        if(!in_array($action,['create-new','reference-existing'],true))throw new \DomainException('Exact immutable course-version action required.');
        $proofFields=['approvedVersionHash','approvedVersionSourceHash','versionSource'];
        if($action==='create-new'){
            foreach($proofFields as$field)if(array_key_exists($field,$course))throw new \DomainException('A new course version cannot carry an existing-version reference.');
            return$action;
        }
        $v=$course['version']??null;$s=$course['versionSource']??null;
        $vc=['course_Key','relational_Course_ID','course_Code','title','credits','degree_Level','catalog_Version','first_Term','last_Term','review_Status','source_ID','prerequisites_JSON','corequisites_JSON'];
        $sc=['source_ID','authority','source_URL','edition','review_Status','evidence_JSON'];
        if(($course['physicalAction']??null)!=='reference-existing'||!is_array($v)||array_diff(array_keys($v),$vc)||array_diff($vc,array_keys($v))
            ||!is_array($s)||array_diff(array_keys($s),$sc)||array_diff($sc,array_keys($s))
            ||!preg_match('/^[a-f0-9]{64}$/D',$course['approvedVersionHash']??'')||Identity::hash($v)!==$course['approvedVersionHash']
            ||!preg_match('/^[a-f0-9]{64}$/D',$course['approvedVersionSourceHash']??'')||Identity::hash($s)!==$course['approvedVersionSourceHash']
            ||($s['source_ID']??null)!==($v['source_ID']??null)||isset($course['versionCompatibility'])
            ||!($v['review_Status']==='verified'&&$s['review_Status']==='verified'&&in_array($s['authority'],['official','northbridge'],true)
                ||$v['review_Status']==='synthetic'&&$s['review_Status']==='synthetic'&&$s['authority']==='synthetic'))throw new \DomainException('Existing immutable course-version and source require exact reviewed row hashes.');
        self::versionView($course);
        return$action;
    }
    /** Decode only for evaluation; immutable reference hashes always pin the raw DB rows. */
    public static function versionView(array $course):array
    {
        $v=$course['version']??null;if(!is_array($v))throw new \DomainException('Exact immutable course-version definition required.');
        foreach(['prerequisites_JSON','corequisites_JSON']as$f)if(is_string($v[$f]??null))$v[$f]=json_decode($v[$f],true,512,JSON_THROW_ON_ERROR);
        return$v;
    }
    public static function definition(array $course,int $host): string
    {
        $row=$course['physical']??null;$action=$course['physicalAction']??'create-new';
        $columns=['course_ID','dept_ID','course_Name','course_Credits','course_DSC','course_Type'];
        if (!is_array($row)||array_diff(array_keys($row),$columns)||array_diff($columns,array_keys($row))
            || !is_string($row['course_ID'])||mb_strlen($row['course_ID'])>20||trim($row['course_ID'])===''||trim($row['course_ID'])!==$row['course_ID']||preg_match('/[\x00-\x1f\x7f]/u',$row['course_ID'])
            || $row['course_Type']!=='Graduate'||Policy::creditUnits($row['course_Credits'])<0
            || !in_array($action,['create-new','reference-existing'],true)) {
            throw new \DomainException('Exact graduate physical course definition required.');
        }
        if(Policy::creditUnits($row['course_Credits'])===0){
            $r=$course['creditRule']??null;
            if(($course['zeroCreditRequirement']??null)!==true||!is_array($r))throw new \DomainException('A zero-credit requirement needs an explicit reviewed fixed-zero definition.');
            $validated=Policy::courseCreditRules([$row['course_ID']=>$r]);
            foreach(['minimum','default','maximumProgramCredits']as$f)if(Policy::creditUnits($validated[$row['course_ID']][$f])!==0)throw new \DomainException('Zero-default participation cannot conceal positive degree credits.');
            if(Policy::creditUnits($validated[$row['course_ID']]['maximum'])!==0&&($course['zeroCreditParticipationOnly']??null)!==true)throw new \DomainException('A reviewed zero-default credit range requires explicit participation-only degree accounting.');
        }
        if ($action==='create-new') {
            if ((int)$row['dept_ID']!==$host || isset($course['approvedPhysicalHash'])) throw new \DomainException('New graduate courses require the approved host department.');
        } elseif (!is_string($course['approvedPhysicalHash']??null)
            || Identity::hash($row)!==$course['approvedPhysicalHash']
            || ($course['approvedPhysicalDepartment']??null)!==(int)$row['dept_ID']) {
            throw new \DomainException('Existing-course and cross-department references require exact approved physical evidence.');
        }
        return $action;
    }

    /**
     * Existing physical meaning is immutable. A differing version title needs exact
     * programme/source/page evidence inside the independently approved publication.
     * This proof is not an equivalency, credit amendment or operational activation.
     */
    public static function versionDefinition(array $course,int $host,array $program,array $source):void
    {
        $action=self::definition($course,$host);$versionAction=self::versionAction($course);$row=$course['physical'];$v=self::versionView($course);$first=$program['requirements_JSON']['firstTerm']??null;
        if(!is_array($v)||!is_int($first)||$first<1||!CourseVersion::applies($v,$first)
            ||($v['relational_Course_ID']??null)!==$row['course_ID']||($v['course_Code']??null)!==$row['course_ID']
            ||Policy::creditUnits($v['credits']??null)!==Policy::creditUnits($row['course_Credits'])
            ||!is_string($v['title']??null)||trim($v['title'])===''||mb_strlen($v['title'])>200||preg_match('/[\x00-\x1f\x7f]/u',$v['title']))throw new \DomainException('Exact physical identity, immutable title, credits and effective applicability required.');
        if($versionAction==='reference-existing')return;
        $proof=$course['versionCompatibility']??null;$changed=$v['title']!==$row['course_Name'];
        if(!$changed){if($proof!==null)throw new \DomainException('Unchanged titles do not require a compatibility amendment.');return;}
        $fields=['version','kind','programKey','sourceId','physicalCourseId','physicalDefinitionHash','courseVersionHash','firstTerm','lastTerm','scope','changes','sourceEvidence','academicActivationAllowed'];
        if($action!=='reference-existing'||!is_array($proof)||array_diff(array_keys($proof),$fields)||array_diff($fields,array_keys($proof))
            ||($proof['version']??null)!==1||($proof['kind']??null)!=='graduate-physical-course-version-compatibility'
            ||($proof['programKey']??null)!==($program['program_Key']??null)||($proof['sourceId']??null)!==($source['source_ID']??null)
            ||($proof['sourceId']??null)!==($v['source_ID']??null)||($proof['physicalCourseId']??null)!==$row['course_ID']
            ||($proof['physicalDefinitionHash']??null)!==Identity::hash($row)||($proof['courseVersionHash']??null)!==Identity::hash($v)
            ||($proof['firstTerm']??null)!==$v['first_Term']||!array_key_exists('lastTerm',$proof)||$proof['lastTerm']!==$v['last_Term']
            ||($proof['scope']??null)!=='metadata-version-only'||($proof['academicActivationAllowed']??null)!==false
            ||($proof['changes']??null)!==['title'=>['from'=>$row['course_Name'],'to'=>$v['title']]])throw new \DomainException('A differing immutable title needs exact existing-course version compatibility evidence.');
        self::sourceEvidence($proof['sourceEvidence'],$source);
    }

    public static function sourceEvidence(array $e,array $source):void
    {
        $snapshots=$source['evidence_JSON']['sourceSnapshots']??null;
        if(!is_array($e)||array_diff(array_keys($e),['sourceId','sha256','pages','pageHashes'])||!is_string($e['sourceId']??null)
            ||!is_string($e['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$e['sha256'])||!is_array($e['pages']??null)||!array_is_list($e['pages'])||!$e['pages']
            ||count(array_unique($e['pages'],SORT_REGULAR))!==count($e['pages'])||!is_array($e['pageHashes']??null)||!is_array($snapshots))throw new \DomainException('Exact title-amendment source pages are required.');
        $matching=array_values(array_filter($snapshots,static fn($s)=>is_array($s)&&($s['id']??null)===$e['sourceId']&&($s['sha256']??null)===$e['sha256']));
        if(count($matching)!==1||count($e['pageHashes'])!==count($e['pages']))throw new \DomainException('Title evidence must belong to exactly one reviewed publication snapshot.');
        $snapshot=$matching[0];foreach($e['pages']as$page){$hash=is_int($page)?($e['pageHashes'][$page]??null):null;
            if(!is_int($page)||$page<1||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||($snapshot['pageHashes'][$page]??null)!==$hash)throw new \DomainException('Title-amendment source page hash differs.');
        }
    }

    public static function inspect(\PDO $pdo,array $course,int $host): string
    {
        if (!$pdo->inTransaction()) throw new \LogicException('Publication requires its caller’s transaction.');
        $action=self::definition($course,$host);
        $q=$pdo->prepare('SELECT * FROM Course WHERE course_ID=? FOR SHARE');$q->execute([$course['physical']['course_ID']]);$actual=$q->fetch(\PDO::FETCH_ASSOC);
        if ($action==='create-new' && $actual) throw new \DomainException('Physical identity already exists; it cannot be overwritten.');
        if ($action==='reference-existing' && (!$actual || Identity::hash($actual)!==$course['approvedPhysicalHash'])) {
            throw new \DomainException('Approved existing physical definition changed or is missing.');
        }
        return $action;
    }

    public static function apply(\PDO $pdo,array $course,int $host): string
    {
        $action=self::inspect($pdo,$course,$host);
        if ($action==='create-new') {
            $row=$course['physical'];$columns=array_keys($row);
            $pdo->prepare('INSERT INTO Course (`'.implode('`,`',$columns).'`) VALUES ('.implode(',',array_fill(0,count($columns),'?')).')')->execute(array_values($row));
        }
        return $action;
    }

    /** Run while the publisher holds its transaction and shared publication lock. */
    public static function inspectVersion(\PDO $pdo,array $course):string
    {
        if(!$pdo->inTransaction())throw new \LogicException('Publication requires its caller’s transaction.');
        $action=self::versionAction($course);if($action==='create-new')return$action;
        $q=$pdo->prepare('SELECT * FROM NB_GraduateCourseVersion WHERE course_Key=? FOR SHARE');$q->execute([$course['version']['course_Key']]);$actual=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$actual||Identity::hash($actual)!==$course['approvedVersionHash'])throw new \DomainException('The approved immutable course version changed or is missing.');
        $q=$pdo->prepare('SELECT * FROM NB_GraduateSource WHERE source_ID=? FOR SHARE');$q->execute([$actual['source_ID']]);$source=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$source||Identity::hash($source)!==$course['approvedVersionSourceHash'])throw new \DomainException('The existing course-version source changed or is missing.');
        require_once __DIR__.'/MetadataRevision.php';MetadataRevision::assertReadable($pdo,'course',$actual);
        return$action;
    }
}
