<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/OriginalTransitionService.php';
require_once __DIR__.'/BindingAuthorization.php';
/** Operator-pinned authority for one section, never admission or student eligibility. */
final class OfferingAuthorization
{
    public const PERMISSIONS=['offering'=>true,'admission'=>false,'studentBinding'=>false,'registration'=>false,'progression'=>false,'grading'=>false,'supervision'=>false,'graduationClearance'=>false];
    public static function registry():array
    {
        $f=realpath(getenv('NORTHBRIDGE_GRADUATE_OFFERING_APPROVAL_FILE')?:'');$root=realpath(__DIR__.'/../..');$pin=getenv('NORTHBRIDGE_GRADUATE_OFFERING_APPROVAL_SHA256');
        if(!$f||str_starts_with($f,$root.'/')||!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin)||!hash_equals($pin,hash_file('sha256',$f)))throw new \DomainException('Graduate offering approval requires a private independently pinned registry.');
        $raw=file_get_contents($f);if(!hash_equals($pin,hash('sha256',$raw)))throw new \DomainException('Graduate offering approval changed.');static $registries=[];$r=$registries[hash('sha256',$raw)]??=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(($r['version']??null)!==1)throw new \DomainException('Graduate offering registry requires review.');return$r;
    }
    /** Private147 scenario calendar; never changes the ordinary university calendar. */
    public static function calendar(\PDO $pdo):array
    {
        $normal=require __DIR__.'/../../config/registration-windows.php';
        $scope=FixtureScope::integration147($pdo);$test=$scope['offeringCalendar']??null;
        return is_array($test)&&($test['synthetic147']??null)===true&&($test['timezone']??null)==='America/New_York'&&($test['approved']??null)===true?$test:$normal;
    }
    public static function metadata(\PDO $pdo,string $program):array
    {
        $zone=$pdo->query('SELECT @@session.time_zone')->fetchColumn();
        try{$pdo->exec("SET time_zone = '+00:00'");return OriginalTransitionService::metadata($pdo,$program);}
        finally{$pdo->exec('SET time_zone = '.$pdo->quote($zone));}
    }
    public static function facultyFacts(\PDO $pdo,int $id):array
    {
        $q=$pdo->prepare('SELECT f.*,u.first_Name,u.middle_Name,u.last_Name,u.user_Type FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID WHERE f.faculty_ID=?');$q->execute([$id]);$f=$q->fetch(\PDO::FETCH_ASSOC);if(!$f||$f['user_Type']!=='Faculty')throw new \DomainException('The named Faculty identity requires review.');
        $q=$pdo->prepare('SELECT * FROM Faculty_Department WHERE faculty_ID=? ORDER BY dept_ID');$q->execute([$id]);return ['faculty'=>$f,'appointments'=>$q->fetchAll(\PDO::FETCH_ASSOC)];
    }
    /** Generic engineering targets remain explicit, private-pinned and production-forbidden. */
    private static function engineeringTarget(\PDO $pdo,array $registry):bool
    {
        $db=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        return getenv('APP_ENV')==='test'&&getenv('NORTHBRIDGE_GRADUATE_TEST_POLICIES')==='1'&&preg_match('/^northbridge_[a-z0-9_]+_test_[a-z0-9_]+$/D',$db)===1&&($registry['targets'][$db]['scope']??null)==='synthetic-only';
    }
    private static function entry(\PDO $pdo,array $registry,string $kind,string $key,?int $actor,bool $execution):array
    {
        \runtime_assert_safe_environment();
        if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \DomainException('Select an exact reviewed graduate offering packet.');$db=$pdo->query('SELECT DATABASE()')->fetchColumn();$e=$registry[$kind][$key]??null;$p=$e['payload']??null;$a=$e['approval']??null;
        if(($registry['targets'][$db]['reviewed']??null)!==true||!is_array($p)||Identity::hash($p)!==$key||!is_array($a)||($a['status']??null)!=='approved'||($a['revoked']??null)!==false||in_array($key,$registry['revoked']??[],true)||($a['targetDatabase']??null)!==$db||($a['packetHash']??null)!==$key||!is_bool($a['synthetic']??null))throw new \DomainException('Graduate teaching or offering authority is missing, stale, revoked or belongs to another target.');
        if(($registry['targets'][$db]['scope']??null)==='synthetic-only'&&$a['synthetic']!==true)throw new \DomainException('Disposable offering authority cannot approve real academic operations.');
        foreach(['ownerDecisionId','operatorApprovalId','ownerName','operatorName']as$k)if(!is_string($a[$k]??null)||trim($a[$k])==='')throw new \DomainException('Separate owner/operator approval evidence is required.');BindingAuthorization::artifacts($a);
        $at=strtotime($a['approvedAt']??'');$end=strtotime($a['expiresAt']??'');if(!$at||!$end||$at>time()||$end<=$at||($execution&&$end<=time()))throw new \DomainException('Graduate offering execution authority is expired or not yet valid.');
        if($execution&&($a['actorId']??null)!==$actor)throw new \DomainException('Only the named authenticated Write Admin may execute this offering.');
        if($execution){require_once __DIR__.'/../admin-users.php';(new \AdminUsers($pdo,$actor))->authorize(true);}
        if($a['synthetic']&&!(($db==='northbridge_ow_rebuild_2026_1411'&&getenv('NORTHBRIDGE_GRADUATE_1411_FIXTURES')==='1'&&getenv('NORTHBRIDGE_GRADUATE_TEST_POLICIES')==='1')||($db==='northbridge_ow_rebuild_2026_147'&&FixtureScope::integration147($pdo)!==null)||self::engineeringTarget($pdo,$registry)))throw new \DomainException('Synthetic graduate offering authority is limited to explicit disposable targets.');
        return$e;
    }
    public static function qualification(\PDO $pdo,string $key,array $course,int $term,int $faculty,?int $actor,bool $execution):array
    {
        $r=self::registry();$e=self::entry($pdo,$r,'qualifications',$key,$actor,$execution);$p=$e['payload'];$facts=self::facultyFacts($pdo,$faculty);
        if(($p['version']??null)!==1||($p['kind']??null)!=='graduate-course-teaching-only'||($p['facultyId']??null)!==$faculty||($p['facultyFactsHash']??null)!==Identity::hash($facts)||($p['courseVersions'][$course['course_Key']]??null)!==Identity::hash($course)||($p['department']??null)!==(int)($p['department']??0)||!is_int($p['firstTerm']??null)||!is_int($p['lastTerm']??null)||$p['firstTerm']<1||$p['lastTerm']<$p['firstTerm']||$p['firstTerm']>$term||($p['lastTerm']??PHP_INT_MIN)<$term||($p['teaching']??null)!==true||($p['supervision']??null)!==false||($p['grading']??null)!==false)throw new \DomainException('Exact Faculty/course/version/term teaching qualification requires review.');
        $q=$pdo->prepare('SELECT dept_ID FROM Course WHERE course_ID=?');$q->execute([$course['relational_Course_ID']]);if((int)$q->fetchColumn()!==$p['department'])throw new \DomainException('Teaching authority belongs to another course department.');
        $proof=$p['qualificationEvidence']??[];$path=\evidence_artifact_path($proof['artifact']??null,$proof['sha256']??null);$root=realpath(__DIR__.'/../..');if(!in_array($proof['authority']??null,['verified-personnel-source','northbridge-project-fictional'],true)||!is_string($proof['description']??null)||trim($proof['description'])===''||!$path||str_starts_with($path,$root.'/')||hash_file('sha256',$path)!==($proof['sha256']??null))throw new \DomainException('Source-bound graduate teaching evidence is missing or changed.');
        if($e['approval']['synthetic']){
            $db=$pdo->query('SELECT DATABASE()')->fetchColumn();$engineering=self::engineeringTarget($pdo,$r);$name=$engineering?($r['targets'][$db]['fictionalFacultyFirstName']??null):($db==='northbridge_ow_rebuild_2026_147'?'Synthetic147':'Synthetic1411');
            if($engineering&&(!is_string($name)||!preg_match('/^Synthetic[0-9]+$/D',$name)||!in_array($faculty,$r['targets'][$db]['facultyIds']??[],true)))throw new \DomainException('Only exact named disposable Faculty may use engineering authority.');
            if($facts['faculty']['first_Name']!==$name||$db==='northbridge_ow_rebuild_2026_147'&&!in_array($faculty,FixtureScope::integration147($pdo)['facultyIds']??[],true))throw new \DomainException('Original Faculty cannot use synthetic teaching authority.');
        }return$e;
    }
    /** Validates source/version/pattern/qualification without writing anything. */
    public static function review(\PDO $pdo,string $key,?int $actor,bool $execution=true):array
    {
        $registry=self::registry();$e=self::entry($pdo,$registry,'offerings',$key,$actor,$execution);$p=$e['payload'];$db=$pdo->query('SELECT DATABASE()')->fetchColumn();
        if(($p['version']??null)!==1||($p['kind']??null)!=='graduate-exact-section-offering'||($p['targetDatabase']??null)!==$db||Identity::hash($p['permissions']??null)!==Identity::hash(self::PERMISSIONS))throw new \DomainException('This packet does not authorize only the exact graduate offering.');
        $m=self::metadata($pdo,$p['programKey']??'');if(($p['metadataTimezone']??null)!=='UTC')throw new \DomainException('Canonical UTC metadata evidence is required.');if(($p['metadataHash']??null)!==Identity::hash($m))throw new \DomainException('Published curriculum/source/identity metadata changed.');$programSource=$m['sources'][$m['version']['source_ID']]??null;if($m['version']['review_Status']!=='verified'||!$programSource||$programSource['review_Status']!=='verified'||!in_array($programSource['authority'],['official','northbridge'],true))throw new \DomainException('The graduate program source and version are not verified.');$c=$m['courses'][$p['courseKey']??'']??null;if(!$c){foreach($m['courses']as$cv)if($cv['course_Key']===($p['courseKey']??null))$c=$cv;}
        if(!$c||$c['review_Status']!=='verified'||($p['courseVersionHash']??null)!==Identity::hash($c)||($p['courseId']??null)!==$c['relational_Course_ID']||$c['prerequisites_JSON']===null||$c['corequisites_JSON']===null)throw new \DomainException('Exact published graduate course and reviewed prerequisite/corequisite graphs are required.');
        $cs=$m['sources'][$c['source_ID']]??null;if(!$cs||$cs['review_Status']!=='verified'||!in_array($cs['authority'],['official','northbridge'],true))throw new \DomainException('The course source requires review.');foreach(['prerequisites_JSON','corequisites_JSON']as$graph){$g=json_decode($c[$graph],true,512,JSON_THROW_ON_ERROR);if(!is_array($g)||!is_string($g['type']??null))throw new \DomainException('The approved prerequisite/corequisite graph requires review.');}
        $q=$pdo->prepare('SELECT * FROM Course WHERE course_ID=?');$q->execute([$p['courseId']]);$physical=$q->fetch(\PDO::FETCH_ASSOC);if(!$physical||$physical['course_Type']!=='Graduate'||($p['physicalCourseHash']??null)!==Identity::hash($physical)||(float)$physical['course_Credits']!==(float)$c['credits']||($p['credits']??null)!==(float)$c['credits'])throw new \DomainException('Physical graduate identity or credits disagree with the approved version.');
        foreach(['CRN','sectionNo','semesterId','facultyId','timeSlotId','patternCRN','capacity']as$k)if(!is_int($p[$k]??null)||$p[$k]<1||$p[$k]>2147483647)throw new \DomainException('Exact positive section identities are required.');
        $q=$pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$p['semesterId']]);$name=$q->fetchColumn();$term=$name?Repository::term($name):null;if(!$term||!CourseVersion::applies($c,$term)||($p['graduateTerm']??null)!==$term||($p['semesterName']??null)!==$name)throw new \DomainException('The exact semester and immutable course version do not apply.');
        $requirements=json_decode($m['version']['requirements_JSON'],true,512,JSON_THROW_ON_ERROR);if($term<($requirements['firstTerm']??PHP_INT_MAX))throw new \DomainException('The graduate curriculum is not effective in this term.');
        $calendar=self::calendar($pdo);$part=$calendar['terms'][$name]['parts']['full']??null;if(!$part||($calendar['approved']??null)!==true||($p['calendarHash']??null)!==Identity::hash($calendar)||$p['capacity']!==10)throw new \DomainException('Approved calendar and ten-seat section policy are required.');
        $adoption=FixtureScope::integration147($pdo)['futurePatternAdoptions'][$key]??null;$future=is_array($adoption)&&($adoption['reviewed']??null)===true&&($adoption['syntheticOnly']??null)===true&&($adoption['patternHash']??null)===($p['patternContextHash']??null)&&($adoption['meetingsHash']??null)===Identity::hash($p['meetings']??null)&&($adoption['graduateTerm']??null)===$term;
        $sm=new \SectionManagement($pdo,$actor??1);$pattern=$sm->context($p['patternCRN']);if(($p['patternContextHash']??null)!==\SectionManagement::version($pattern)||((int)$pattern['section']['semester_ID']!==$p['semesterId']&&!$future)||(int)$pattern['section']['time_Slot_ID']!==$p['timeSlotId']||($p['patternAdoptedForThisCourse']??null)!==true)throw new \DomainException('The exact reviewed meeting pattern requires explicit adoption for this course.');
        \SectionManagement::validateMeetings($p['meetings']??[]);$normalize=static function($rows){$v=[];foreach($rows as$r)$v[]=array_intersect_key($r,array_flip(['day_Of_Week','start_Time','end_Time','start_Date','end_Date']));usort($v,fn($a,$b)=>strcmp(Identity::hash($a),Identity::hash($b)));return$v;};if((Identity::hash($normalize($pattern['meetings']))!==Identity::hash($normalize($p['meetings']))&&!$future)||min(array_column($p['meetings'],'start_Date'))!==$part['start']||max(array_column($p['meetings'],'end_Date'))!==$part['end'])throw new \DomainException('Meeting rows or full-term dates disagree with their exact reviewed pattern.');
        $q=self::qualification($pdo,$p['qualificationHash']??'',$c,$term,$p['facultyId'],$actor,$execution);
        $sql=$pdo->prepare('SELECT r.*,b.Bldg_Name,l.avail_Seats FROM Room r JOIN Building b USING(Bldg_ID) JOIN Lecture l ON l.lecture_ID=r.room_ID WHERE r.room_ID=?');$sql->execute([$p['roomId']??'']);$room=$sql->fetch(\PDO::FETCH_ASSOC);if(!$room||($p['roomFactsHash']??null)!==Identity::hash($room))throw new \DomainException('The exact teaching room/capacity evidence changed.');
        $new=['CRN'=>$p['CRN'],'course_ID'=>$p['courseId'],'section_No'=>$p['sectionNo'],'faculty_ID'=>$p['facultyId'],'time_Slot_ID'=>$p['timeSlotId'],'room_ID'=>$p['roomId'],'semester_ID'=>$p['semesterId'],'available_Seats'=>$p['capacity']];
        return ['key'=>$key,'packet'=>$p,'approval'=>$e['approval'],'qualification'=>$q,'course'=>$c,'metadata'=>$m,'pattern'=>$pattern,'section'=>$new,'room'=>$room,'calendar'=>$calendar,'version'=>Identity::hash([$e,$q,$pattern,$m,$room,$calendar])];
    }
    /** Separate adoption evidence never rewrites the immutable historical offering receipt. */
    public static function adoptionState(array $context,array $receipt):array
    {
        $section=$context['section'];unset($section['available_Seats']);
        return ['section'=>$section,'capacity'=>$context['capacity'],'meetings'=>$context['meetings'],'source'=>$context['source'],'originalReceiptHash'=>Identity::hash($receipt)];
    }
    private static function adoptedSection(\PDO $pdo,array $context,array $receipt,bool $lock):?array
    {
        $registry=self::registry();$key=$registry['adoptionByReceipt'][$receipt['receipt_ID']]??null;
        if($key===null)return null;
        $actor=$lock?(int)($_SESSION['user_id']??0):null;
        $entry=self::entry($pdo,$registry,'adoptions',$key,$actor,$lock);$p=$entry['payload'];
        $db=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();$uuid=(string)$pdo->query('SELECT @@server_uuid')->fetchColumn();
        if(($p['version']??null)!==1||($p['kind']??null)!=='graduate-existing-offering-adoption'||($p['targetDatabase']??null)!==$db||($p['targetServerUuid']??null)!==$uuid
            ||($p['originalReceiptHash']??null)!==Identity::hash($receipt)||($p['originalRequestHash']??null)!==$receipt['request_Hash']
            ||($p['offeringStateHash']??null)!==Identity::hash(self::adoptionState($context,$receipt))||Identity::hash($p['permissions']??null)!==Identity::hash(self::PERMISSIONS))throw new \DomainException('Graduate offering adoption is stale or belongs to another exact target, receipt or section.');
        $saved=json_decode($receipt['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);$original=$saved['packet']??null;
        $prior=$registry['offerings'][$receipt['request_Hash']]??null;$priorQualification=$registry['qualifications'][$receipt['qualification_Hash']]??null;
        $projection=static fn($v)=>Identity::hash(json_decode(json_encode($v,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR));
        if(!is_array($prior)||!is_array($priorQualification)||Identity::hash($prior['payload'])!==$receipt['request_Hash']
            ||$projection($prior['payload'])!==$projection($original)||($saved['approvalHash']??null)!==Identity::hash($prior['approval'])
            ||$projection($saved['qualification']??null)!==$projection($priorQualification)||($saved['qualificationHash']??null)!==$receipt['qualification_Hash']
            ||Identity::hash($saved['permissions']??null)!==Identity::hash(self::PERMISSIONS)||($prior['approval']['revoked']??null)!==false||($priorQualification['approval']['revoked']??null)!==false
            ||in_array($receipt['request_Hash'],$registry['revoked']??[],true)||in_array($receipt['qualification_Hash'],$registry['revoked']??[],true))throw new \DomainException('Original offering evidence is inconsistent or revoked; adoption cannot repair it.');
        $r=self::review($pdo,$p['adoptedOfferingHash']??'',$actor,$lock);$packet=$r['packet'];
        if(!is_array($original)||($packet['programKey']??null)!==$receipt['program_Key']||($packet['courseKey']??null)!==$receipt['course_Key']||($packet['facultyId']??null)!==(int)$receipt['faculty_ID']
            ||Identity::hash($packet['permissions'])!==Identity::hash(self::PERMISSIONS)||$entry['approval']['synthetic']!==$r['approval']['synthetic']||$entry['approval']['actorId']!==$r['approval']['actorId'])throw new \DomainException('Offering adoption cannot change the program, course, instructor or authorization scope.');
        foreach(['CRN','sectionNo','semesterId','graduateTerm','courseId','courseKey','programKey','facultyId','roomId','capacity','credits','meetings']as$field)
            if(Identity::hash(json_decode(json_encode($packet[$field]??null,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR))!==Identity::hash($original[$field]??null))throw new \DomainException('Offering adoption cannot alter the original academic or scheduling facts.');
        foreach(['CRN','semester_ID','faculty_ID','time_Slot_ID','section_No','course_ID','room_ID']as$field)
            if((string)$context['section'][$field]!== (string)$r['section'][$field])throw new \DomainException('Adopted graduate section differs from its reviewed identity.');
        $normal=static function(array$rows):array{$out=[];foreach($rows as$m)$out[]=array_intersect_key($m,array_flip(['day_Of_Week','start_Time','end_Time','start_Date','end_Date']));usort($out,fn($a,$b)=>strcmp(Identity::hash($a),Identity::hash($b)));return$out;};
        $source=json_decode($context['source']['source_JSON']??'null',true,512,JSON_THROW_ON_ERROR);
        if((int)$context['capacity']!==$packet['capacity']||Identity::hash($normal($context['meetings']))!==Identity::hash($normal($packet['meetings']))
            ||($source['graduateOfferingReceipt']??null)!==$receipt['receipt_ID']||($source['graduateOfferingPacket']??null)!==$receipt['request_Hash'])throw new \DomainException('Adopted graduate meeting or original provenance differs.');
        // New approval remains separately revocable; original evidence stays historical.
        return $r+['adoption'=>['hash'=>$key,'entry'=>$entry,'originalReceiptHash'=>Identity::hash($receipt)]];
    }
    /** Revalidate an already-published section without granting any new academic operation. */
    public static function publishedSection(\PDO $pdo,array $context,bool $lock=false):array
    {
        $section=$context['section'];
        $q=$pdo->prepare('SELECT * FROM NB_GraduateOfferingReceipt WHERE CRN=?'.($lock?' FOR SHARE':''));$q->execute([$section['CRN']]);$receipt=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$receipt)throw new \DomainException('A reviewed graduate offering receipt is required before schedule publication.');
        $adopted=self::adoptedSection($pdo,$context,$receipt,$lock);if($adopted!==null)return$adopted;
        $r=self::review($pdo,$receipt['request_Hash'],null,false);$p=$r['packet'];
        $saved=json_decode($receipt['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
        // Historical creator JSON omitted PRESERVE_ZERO_FRACTION: compare its JSON numeric projection, never relax packet/approval hashes.
        $snapshotHash=static fn($v)=>Identity::hash(json_decode(json_encode($v,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR));
        if($snapshotHash($saved['packet']??null)!==$snapshotHash($p)||($saved['approvalHash']??null)!==Identity::hash($r['approval'])||($saved['qualificationHash']??null)!==$p['qualificationHash']||($receipt['qualification_Hash']??null)!==$p['qualificationHash']||$snapshotHash($saved['qualification']??null)!==$snapshotHash($r['qualification'])||Identity::hash($saved['permissions']??null)!==Identity::hash(self::PERMISSIONS)||($saved['version']??null)!==$r['version'])throw new \DomainException('Immutable graduate offering evidence differs from the reviewed approval.');
        foreach(['CRN','semester_ID','faculty_ID','time_Slot_ID','section_No','course_ID','room_ID']as$key)if((string)$section[$key]!== (string)$r['section'][$key])throw new \DomainException('The graduate section identity differs from its approved offering.');
        if($receipt['program_Key']!==$p['programKey']||$receipt['course_Key']!==$p['courseKey']||(int)$receipt['faculty_ID']!==$p['facultyId']||(int)$receipt['actor_ID']!==$r['approval']['actorId']||(int)$context['capacity']!==$p['capacity'])throw new \DomainException('The graduate course version, actor or capacity requires review.');
        $normal=static function(array$rows):array{$out=[];foreach($rows as$m)$out[]=array_intersect_key($m,array_flip(['day_Of_Week','start_Time','end_Time','start_Date','end_Date']));usort($out,fn($a,$b)=>strcmp(Identity::hash($a),Identity::hash($b)));return$out;};
        if(Identity::hash($normal($context['meetings']))!==Identity::hash($normal($p['meetings'])))throw new \DomainException('Graduate meeting rows differ from the approved offering.');
        $source=json_decode($context['source']['source_JSON']??'null',true,512,JSON_THROW_ON_ERROR);
        if(!is_array($source)||($source['graduateOfferingReceipt']??null)!==$receipt['receipt_ID']||($source['graduateOfferingPacket']??null)!==$receipt['request_Hash']||($source['graduateCourseVersion']??null)!==$p['courseKey']||($source['courseKey']??null)!==$p['courseId']||(int)($source['termId']??0)!==$p['semesterId'])throw new \DomainException('Graduate section provenance requires review.');
        return$r;
    }
    public static function resourceQualification(\PDO $pdo,array $after,array $context):void
    {
        $pending=$context['graduateOfferingPacket']??null;
        if(is_string($pending)){$r=self::review($pdo,$pending,$context['graduateOfferingActor']??null,true);if(Identity::hash($r['section'])!==Identity::hash($after))throw new \DomainException('Resource check differs from the authorized graduate offering.');return;}
        $q=$pdo->prepare('SELECT * FROM NB_GraduateOfferingReceipt WHERE CRN=?');$q->execute([$after['CRN']]);$receipt=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$receipt){$q=$pdo->prepare('SELECT 1 FROM NB_GraduateCourseVersion WHERE relational_Course_ID=?');$q->execute([$after['course_ID']]);if($q->fetchColumn())throw new \DomainException('Published graduate section teaching requires a reviewed offering receipt.');return;}
        $adopted=self::adoptedSection($pdo,$context,$receipt,false);if($adopted!==null){if((int)$after['faculty_ID']!==$adopted['packet']['facultyId']||$after['room_ID']!==$adopted['packet']['roomId'])throw new \DomainException('Graduate reassignment requires a separate exact teaching/offering approval.');return;}
        $r=self::review($pdo,$receipt['request_Hash'],null,false);if((int)$after['faculty_ID']!==$r['packet']['facultyId']||$after['room_ID']!==$r['packet']['roomId'])throw new \DomainException('Graduate reassignment requires a separate exact teaching/offering approval.');
        $saved=json_decode($receipt['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);if(($saved['approvalHash']??null)!==Identity::hash($r['approval'])||($saved['qualificationHash']??null)!==$receipt['qualification_Hash'])throw new \DomainException('Original offering authorization snapshot differs.');
    }
}
