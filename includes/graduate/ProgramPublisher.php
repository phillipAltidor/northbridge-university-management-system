<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/../admin-users.php';require_once __DIR__.'/IdentityWriter.php';require_once __DIR__.'/CourseVersion.php';require_once __DIR__.'/CoursePublication.php';require_once __DIR__.'/PublicationRehearsal.php';require_once __DIR__.'/Audit.php';require_once __DIR__.'/MetadataRevision.php';
/** Operator-reviewed metadata publication only. Does not grant admission, enrollment or clearance. */
final class ProgramPublisher
{
    public function __construct(private \PDO $pdo,private int $actor){}
    public function packet(string $key):array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \DomainException('Select an exact reviewed graduate publication.');
        $path=realpath(getenv('NORTHBRIDGE_GRADUATE_PUBLICATION_FILE')?:__DIR__.'/../../config/graduate-publication-approvals.json');$root=realpath(__DIR__.'/../..');
        if(!$path||!is_readable($path))throw new \DomainException('Graduate publication evidence is unavailable.');
        $registry=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);$e=$registry['packets'][$key]??null;$p=$e['payload']??null;$a=$e['approval']??null;
        if(($registry['version']??null)!==1||!is_array($registry['packets']??null)||!empty($registry['packets'])&&str_starts_with($path,$root.'/')||!is_array($p)||Identity::hash($p)!==$key||!is_array($a)||($a['status']??null)!=='approved'||($a['revoked']??null)!==false||!is_string($a['approvedBy']??null)||trim($a['approvedBy'])===''||trim($a['approvalId']??'')===''||strtotime($a['approvedAt']??'invalid')===false||strtotime($a['approvedAt'])>time())throw new \DomainException('Exact graduate publication approval requires review.');
        $reference=realpath($a['referenceFile']??'');$artifact=realpath($a['sourceArtifact']??'');
        if(!$reference||!str_starts_with($reference,$root.'/database/graduate/')||!is_readable($reference)||Identity::hash(json_decode(file_get_contents($reference),true,512,JSON_THROW_ON_ERROR))!==$key||!$artifact||str_starts_with($artifact,$root.'/')||!is_readable($artifact)||hash_file('sha256',$artifact)!==($a['sourceSHA256']??null))throw new \DomainException('Publication source or exact approved metadata changed.');
        $proofs=$a['sourceFiles']??null;$snapshots=$p['source']['evidence_JSON']['sourceSnapshots']??null;if(!is_array($proofs)||!is_array($snapshots)||count($proofs)!==count($snapshots)+1||array_diff(array_column($snapshots,'sha256'),array_column($proofs,'sha256')))throw new \DomainException('Complete reviewed source snapshots are required.');
        foreach($a['sourceFiles']??[]as$f)if(!is_string($f['path']??null)||!is_readable($f['path'])||hash_file('sha256',$f['path'])!==($f['sha256']??null))throw new \DomainException('A reviewed source snapshot changed.');
        if(($p['database']??null)!==$this->pdo->query('SELECT DATABASE()')->fetchColumn()||($p['version']??null)!==1||($p['kind']??null)!=='graduate-program-metadata-publication'||($p['academicActivationAllowed']??null)!==false||!empty($p['studentAssignments'])||!empty($p['admissions'])||!empty($p['sections'])||!empty($p['legacyEquivalencies']))throw new \DomainException('Publication is outside the approved metadata-only target.');
        if(($p['source']['authority']??null)==='synthetic'&&(($a['synthetic']??null)!==true||!PublicationRehearsal::publication($this->pdo,$p)))throw new \DomainException('Synthetic publication is outside its exact isolated rehearsal.');
        return $e;
    }
    /** Pure metadata structure proof; never substitutes for source approval or academic activation. */
    public static function validateStructure(array $p): void
    {
        $v=$p['program']??null;$r=$v['requirements_JSON']??null;$i=$p['parentIdentity']??null;$source=$p['source']??null;$policy=$p['policy']??null;
        if(!is_array($v)||!is_array($r)||!is_array($i)||!is_array($source)||!is_array($policy)
            || !is_int($p['departmentId']??null)||$p['departmentId']<1||!preg_match('/^[a-f0-9]{64}$/D',$p['departmentRecordHash']??'')
            || !in_array($v['degree_Level']??null,['Masters','PhD'],true)||!in_array($v['award']??null,($v['degree_Level']??null)==='Masters'?['MS','MA','MAT']:['PhD'],true)
            || ($i['department']??null)!==$p['departmentId']||($i['degree']??null)!==$v['degree_Level']||($i['code']??null)!==($v['program_Code']??null)
            || ($i['track']??null)!==($v['track']??null)||!is_string($v['program_Key']??null)||trim($v['program_Key'])===''||!is_string($v['catalog_Version']??null)||trim($v['catalog_Version'])===''
            || !is_int($r['firstTerm']??null)||$r['firstTerm']<1||($r['academicActivationAllowed']??null)!==false
            || !is_array($r['required']??null)||!array_is_list($r['required'])||!is_array($r['electives']??null)||!array_is_list($r['electives'])
            || !is_array($p['courses']??null)||!array_is_list($p['courses'])||!$p['courses']||count($p['courses'])>500
            || !is_string($source['source_ID']??null)||trim($source['source_ID'])===''||($v['source_ID']??null)!==$source['source_ID']
            || ($policy['source_ID']??null)!==$source['source_ID']||($policy['policy_Key']??null)!==($v['policy_Key']??null)||($policy['degree_Level']??null)!==$v['degree_Level']
            || !is_array($policy['policy_JSON']??null)||($policy['policy_JSON']['degreeLevel']??null)!==$v['degree_Level'])throw new \DomainException('Exact program, policy, department and effective version structure required.');
        MetadataRevision::validateStructure($p);Policy::validate($policy['policy_JSON']);$total=Policy::creditUnits($r['credits']??null);if($total<1)throw new \DomainException('A known positive degree-credit requirement is required.');
        $keys=static function($list):bool{return is_array($list)&&array_is_list($list)&&count(array_filter($list,static fn($k)=>is_string($k)&&trim($k)!==''))===count($list)&&count(array_unique($list))===count($list);};
        if(!$keys($r['required']))throw new \DomainException('Required courses must have exact distinct version identities.');
        $needed=$r['required'];$slots=[];
        foreach($r['electives']as$pool){if(!is_array($pool)||!is_int($pool['count']??null)||$pool['count']<1||!$keys($pool['courses']??null)||$pool['count']>count($pool['courses']))throw new \DomainException('Exact elective pools and counts required.');$needed=array_merge($needed,$pool['courses']);for($n=0;$n<$pool['count'];$n++)$slots[]=$pool['courses'];}
        if(!$needed||count($slots)>500)throw new \DomainException('A bounded nonempty course allocation is required.');
        $seen=[];$physicalSeen=[];$units=[];
        foreach($p['courses']as$c){$physical=$c['physical']??null;$versionAction=CoursePublication::versionAction($c);$cv=CoursePublication::versionView($c);
            if(!is_array($physical)||!is_array($cv)||!is_string($cv['course_Key']??null)||trim($cv['course_Key'])===''||isset($seen[$cv['course_Key']])||!is_string($physical['course_ID']??null)||isset($physicalSeen[$physical['course_ID']])
                ||$physical['course_ID']!==($cv['relational_Course_ID']??null)||$physical['course_ID']!==($cv['course_Code']??null)
                ||!is_string($physical['course_Name']??null)||trim($physical['course_Name'])===''||!is_string($cv['title']??null)||Policy::creditUnits($physical['course_Credits']??null)!==Policy::creditUnits($cv['credits']??null)||($physical['course_Type']??null)!=='Graduate'||($cv['degree_Level']??null)!==$v['degree_Level']
                ||!CourseVersion::applies($cv,$r['firstTerm'])||$versionAction==='create-new'&&(($cv['catalog_Version']??null)!==$v['catalog_Version']||$cv['source_ID']!==$source['source_ID'])
                ||!array_key_exists('prerequisites_JSON',$cv)||!array_key_exists('corequisites_JSON',$cv)||$cv['prerequisites_JSON']!==null&&!is_array($cv['prerequisites_JSON'])||$cv['corequisites_JSON']!==null&&!is_array($cv['corequisites_JSON'])
                ||($c['category']??null)!==(in_array($cv['course_Key'],$r['required'],true)?'Required':'Elective'))throw new \DomainException('Exact distinct physical graduate course/version mapping required.');
            if(Policy::creditUnits($cv['credits'])>999999)throw new \DomainException('Course credits exceed the immutable schema precision.');CoursePublication::versionDefinition($c,$p['departmentId'],$v,$source);$seen[$cv['course_Key']]=true;$physicalSeen[$physical['course_ID']]=true;$units[$cv['course_Key']]=Policy::creditUnits($cv['credits']);
        }
        foreach($r['researchRequirements']??[]as$q){if(!is_array($q)||!is_array($q['courses']??null)||!$keys($q['courses'])||!is_int($q['minimumOccurrences']??null)||$q['minimumOccurrences']<1||Policy::creditUnits($q['minimumCredits']??null)<0||Policy::creditUnits($q['maximumCredits']??null)<Policy::creditUnits($q['minimumCredits']))throw new \DomainException('Exact research credit and occurrence requirements are needed.');$needed=array_merge($needed,$q['courses']);}
        if(isset($r['catalogueOnlyCourseKeys'])){if(!$keys($r['catalogueOnlyCourseKeys']))throw new \DomainException('Catalogue-only version references must be exact.');$needed=array_merge($needed,$r['catalogueOnlyCourseKeys']);}
        $needed=array_values(array_unique($needed));if(array_diff($needed,array_keys($seen))||array_diff(array_keys($seen),$needed))throw new \DomainException('Requirement and physical course version sets differ.');
        $rules=Policy::courseCreditRules($r['courseCreditRules']??[]);if(array_diff(array_keys($rules),array_keys($seen)))throw new \DomainException('Course credit rules require exact programme course versions.');
        $permission=[];foreach($r['permissionDefinitions']??[]as$m){if(!is_array($m)||!is_string($m['code']??null)||isset($permission[$m['code']])||!is_array($m['requiredCourses']??null)||array_diff($m['requiredCourses'],array_keys($seen))||!is_array($m['dependsOn']??null)||!is_array($m['evidenceRequirements']??null)||!$m['evidenceRequirements'])throw new \DomainException('Exact permission evidence definitions are required.');$permission[$m['code']]=$m;}
        foreach($p['courses']as$c)foreach(['prerequisites_JSON','corequisites_JSON']as$f)if(CoursePublication::versionView($c)[$f]!==null){
            if(!is_array($r['designSequence']??null)||!is_string($r['northbridgeDesignVersion']??null)||!preg_match('/^nb(?:135|136):/D',$r['northbridgeDesignVersion'])||!is_array($r['permissionDefinitions']??null)||!is_array($r['admissionRequirements']??null))throw new \DomainException('Legacy source-only metadata cannot infer approved prerequisite or corequisite graphs. An explicit complete Northbridge design contract is required.');
            self::validateGraph(CoursePublication::versionView($c)[$f],$seen,$permission);
        }
        if(array_key_exists('capstone',$r)){if(!is_array($r['capstone'])||!in_array($r['capstone']['courseKey']??null,$r['required'],true)||!is_string($r['capstone']['evidence']??null)||trim($r['capstone']['evidence'])==='')throw new \DomainException('A declared capstone requires its exact required course and evidence code.');}
        if(array_key_exists('milestones',$r)&&!$keys($r['milestones']))throw new \DomainException('Milestones need exact distinct evidence codes.');
        if(isset($r['residentCredits'])&&Policy::creditUnits($r['residentCredits'])>$total)throw new \DomainException('Resident credit minimum exceeds degree total.');
        if(array_key_exists('designSequence',$r)){self::validateDesignSequence($p,$permission);return;}
        // Maximum-credit distinct matching proves a feasible allocation, including overlapping pools.
        // The actual academic allocation is still evaluated by the shared Audit service below.
        $available=array_values(array_diff(array_keys($seen),$r['required']));$sourceNode=0;$courseOffset=1;$slotOffset=1+count($available);$sink=$slotOffset+count($slots);$edges=[];$adj=array_fill(0,$sink+1,[]);
        $add=function(int$a,int$b,int$cost)use(&$edges,&$adj):int{$id=count($edges);$edges[]=['to'=>$b,'cap'=>1,'cost'=>$cost];$edges[]=['to'=>$a,'cap'=>0,'cost'=>-$cost];$adj[$a][]=$id;$adj[$b][]=$id+1;return$id;};$courseEdges=[];
        foreach($available as$n=>$key){$courseEdges[$key]=$add($sourceNode,$courseOffset+$n,-$units[$key]);foreach($slots as$j=>$pool)if(in_array($key,$pool,true))$add($courseOffset+$n,$slotOffset+$j,0);}
        foreach($slots as$j=>$pool)$add($slotOffset+$j,$sink,0);$flow=0;
        while($flow<count($slots)){$dist=array_fill(0,$sink+1,PHP_INT_MAX);$prev=[];$dist[0]=0;for($pass=0;$pass<$sink;$pass++){$changed=false;foreach($adj as$a=>$ids){if($dist[$a]===PHP_INT_MAX)continue;foreach($ids as$id){$e=$edges[$id];if($e['cap']&&$dist[$a]+$e['cost']<$dist[$e['to']]){$dist[$e['to']]=$dist[$a]+$e['cost'];$prev[$e['to']]=$id;$changed=true;}}}if(!$changed)break;}if(!isset($prev[$sink]))break;for($node=$sink;$node!==0;){$id=$prev[$node];$edges[$id]['cap']--;$edges[$id^1]['cap']++;$node=$edges[$id^1]['to'];}$flow++;}
        if($flow!==count($slots))throw new \DomainException('Elective pools cannot be satisfied by distinct course identities.');
        $selected=$r['required'];foreach($courseEdges as$key=>$edge)if($edges[$edge]['cap']===0)$selected[]=$key;
        $grade=null;$best=-1;foreach($policy['policy_JSON']['grades']as$code=>$rule)if($rule['earned']&&$rule['points']!==null&&$rule['points']>$best){$grade=$code;$best=$rule['points'];}if($grade===null)throw new \DomainException('An explicit passing grade policy is required for allocation proof.');
        $attempts=[];foreach($selected as$n=>$key)$attempts[]=['courseKey'=>$key,'credits'=>$units[$key]/100,'resident'=>true,'status'=>'completed','grade'=>$grade,'order'=>$n+1];
        $milestones=array_fill_keys($r['milestones']??[],'approved');if(array_key_exists('capstone',$r))$milestones[$r['capstone']['evidence']]='approved';
        $result=Audit::evaluate($r,$attempts,$policy['policy_JSON'],$milestones,true);if(!$result['academicRequirementsComplete'])throw new \DomainException('The exact curriculum has no complete feasible shared-audit allocation.');
    }
    /** Exact known version graphs; unknown remains NULL, never an inferred none. */
    private static function validateGraph(array$g,array$courses,array$permissions,int$depth=0):void
    {
        if($depth>64)throw new \DomainException('Graduate graph depth is invalid.');$type=$g['type']??null;
        $fields=match($type){'none'=>['type'],'course'=>['type','courseKey','minimumPoints'],'permission'=>['type','code'],'all','any'=>['type','items'],default=>[]};
        if(!$fields||array_diff(array_keys($g),$fields)||array_diff($fields,array_keys($g)))throw new \DomainException('Exact supported prerequisite/corequisite fields required.');
        if($type==='course'&&(!is_string($g['courseKey'])||!isset($courses[$g['courseKey']])||!is_numeric($g['minimumPoints'])||!is_finite((float)$g['minimumPoints'])||$g['minimumPoints']<0||$g['minimumPoints']>4))throw new \DomainException('A graph must reference its exact immutable programme course version and minimum grade.');
        if($type==='permission'&&(!is_string($g['code'])||!isset($permissions[$g['code']])))throw new \DomainException('A course permission needs exact designed evidence; missing rules are not none.');
        if(in_array($type,['all','any'],true)){if(!is_array($g['items'])||!array_is_list($g['items'])||!$g['items'])throw new \DomainException('A nonempty exact AND/OR graph is required.');foreach($g['items']as$q){if(!is_array($q))throw new \DomainException('Typed prerequisite/corequisite nodes required.');self::validateGraph($q,$courses,$permissions,$depth+1);}}
    }
    /** Pure structural existence proof, not approved attempts, milestone events or eligibility. */
    private static function validateDesignSequence(array$p,array$permissions):void
    {
        require_once __DIR__.'/Registrar.php';$r=$p['program']['requirements_JSON'];$path=$r['designSequence'];
        if(!is_array($path)||!array_is_list($path)||!$path||count($path)>500||!is_string($r['northbridgeDesignVersion']??null)||trim($r['northbridgeDesignVersion'])==='')throw new \DomainException('An explicit version-bound Northbridge degree sequence is required.');
        $courses=[];foreach($p['courses']as$c)$courses[$c['version']['course_Key']]=CoursePublication::versionView($c);
        $rules=Policy::courseCreditRules($r['courseCreditRules']??[]);if(array_diff(array_keys($courses),array_keys($rules)))throw new \DomainException('Every designed course needs an explicit credit rule.');
        foreach($courses as$key=>$c)if(Policy::creditUnits($c['credits'])!==Policy::creditUnits($rules[$key]['default']))throw new \DomainException('Physical/version credit default differs from its exact programme credit rule.');
        $policy=$p['policy']['policy_JSON'];$policy['repeatableCourses']=array_filter($rules,static fn($q)=>$q['repeatable']);Policy::validate($policy);
        $grade=null;$points=-1;foreach($policy['grades']as$code=>$rule)if($rule['earned']&&$rule['points']!==null&&$rule['points']>$points){$grade=$code;$points=$rule['points'];}if($grade===null)throw new \DomainException('A known passing grade is required for structural proof.');
        $attempts=[];$done=[];$counts=[];$order=0;$total=0;$flat=[];
        $permissionCourses=function(string$key,array$visiting=[])use(&$permissionCourses,$permissions):array{
            if(!isset($permissions[$key])||isset($visiting[$key]))throw new \DomainException('Permission dependencies are missing or cyclic.');$visiting[$key]=true;$rows=$permissions[$key]['requiredCourses'];foreach($permissions[$key]['dependsOn']as$prior)$rows=array_merge($rows,$permissionCourses($prior,$visiting));return array_values(array_unique($rows));
        };
        foreach(array_keys($permissions)as$key)$permissionCourses($key);
        foreach($path as$term=>$list){if(!is_array($list)||!array_is_list($list)||!$list||count(array_unique($list))!==count($list)||array_diff($list,array_keys($courses)))throw new \DomainException('Each designed term requires exact distinct programme course versions.');
            $load=0;$current=array_fill_keys($list,true);$available=[];foreach(array_keys($permissions)as$key)if(!array_diff($permissionCourses($key),array_keys($done)))$available[$key]='approved';
            $context=['courses'=>$courses,'policy'=>$policy,'attempts'=>$attempts,'milestones'=>$available];
            foreach($list as$key){$cv=$courses[$key];$counts[$key]=($counts[$key]??0)+1;if($counts[$key]>$rules[$key]['maximumOccurrences'])throw new \DomainException('A sequence exceeds its reviewed occurrence limit.');
                foreach(['prerequisites_JSON','corequisites_JSON']as$f)if($cv[$f]===null||Registrar::rule($cv[$f],$context,$f==='corequisites_JSON'?$current:[],$f==='corequisites_JSON')!=='satisfied')throw new \DomainException('The publication sequence violates exact prerequisite, corequisite or permission ordering.');
                $load+=Policy::creditUnits($cv['credits']);$flat[]=$key;
            }
            if($load>1600)throw new \DomainException('The structural degree path exceeds the16credit term limit.');$total+=$load;
            foreach($list as$key){$done[$key]=true;$attempts[]=['attemptId'=>'design-proof:'.(++$order),'semesterId'=>$term+1,'courseKey'=>$key,'credits'=>$courses[$key]['credits'],'grade'=>$grade,'resident'=>true,'status'=>'completed','order'=>$order];}
        }
        if($total!==Policy::creditUnits($r['credits']))throw new \DomainException('The complete degree path must preserve its exact total, without inflated or duplicated credits.');
        $milestones=array_fill_keys($r['milestones']??[],'approved');if(isset($r['capstone']))$milestones[$r['capstone']['evidence']]='approved';
        foreach($r['constraints']??[]as$q)if(($q['type']??null)==='reviewed-course-selection')$milestones[$q['evidence']]=['status'=>'approved','courseKeys'=>array_values(array_diff(array_unique($flat),$r['required']))];
        $result=Audit::evaluate($r,$attempts,$policy,$milestones,true);if(!$result['academicRequirementsComplete'])throw new \DomainException('The proposed sequence does not satisfy the exact shared degree audit.');
    }

    /** Non-executing readiness classification; only packet() can validate a real registry and source files. */
    public static function readiness(array $payload,?array $reviewedEntry=null,?string $targetDatabase=null):array
    {
        $complete=false;$blockers=[];
        try{self::validateStructure($payload);$complete=true;}catch(\DomainException|\TypeError|\JsonException $e){$blockers[]=$e->getMessage();}
        try{$payloadHash=Identity::hash($payload);}catch(\Throwable){$payloadHash=null;$complete=false;$blockers[]='The publication definition is not an exact serializable JSON payload.';}
        $target=$payload['database']??null;$targetMatches=is_string($targetDatabase)&&preg_match('/^northbridge_ow_rebuild_2026_[0-9]+$/D',$targetDatabase)===1&&$target===$targetDatabase;
        if(!$targetMatches)$blockers[]='The payload has no exact matching deployment-target approval.';
        $entryMatches=false;
        if($reviewedEntry!==null){$a=$reviewedEntry['approval']??null;$p=$reviewedEntry['payload']??null;
            try{$entryMatches=$targetMatches&&is_array($p)&&Identity::hash($p)===Identity::hash($payload)&&is_array($a)&&($a['status']??null)==='approved'&&($a['revoked']??null)===false
                &&is_string($a['approvalId']??null)&&trim($a['approvalId'])!==''&&is_string($a['approvedBy']??null)&&trim($a['approvedBy'])!==''
                &&is_string($a['approvedAt']??null)&&strtotime($a['approvedAt'])!==false&&strtotime($a['approvedAt'])<=time();}catch(\Throwable){$entryMatches=false;}
        }
        if(!$entryMatches)$blockers[]='An exact unrevoked operator-reviewed publication packet is still required.';
        return ['kind'=>'graduate-publication-readiness','definitionComplete'=>$complete,'definitionStatus'=>$complete?'structurally-complete':'review-required',
            'payloadHash'=>$payloadHash,'payloadTarget'=>$target,'requestedTarget'=>$targetDatabase,'targetMatches'=>$targetMatches,
            'operatorApprovalShapeMatchesExactPayload'=>$entryMatches,'realRegistryAndSourceFilesValidated'=>false,'publicationAuthorized'=>false,
            'academicReadiness'=>'not-certified-by-metadata-publication','academicActivationAllowed'=>false,'admissionsAllowed'=>false,'studentBindingAllowed'=>false,
            'registrationAllowed'=>false,'gradingAllowed'=>false,'graduationClearanceAllowed'=>false,'blockers'=>array_values(array_unique($blockers)),
            'remainingAcademicEvidence'=>['Exact applicable prerequisite/corequisite graphs','Person-specific admission or approved transition','Actual reviewed offerings, meetings and appointments','Supervision and milestone authority','Graduate grading windows and registrar completion','Final degree-clearance authority'],
            'recordsChanged'=>0];
    }

    public static function jsonRow(\PDO $pdo,array $row):array
    {
        foreach($row as$k=>$v)if(str_ends_with($k,'_JSON')&&is_array($v)){$q=$pdo->prepare('SELECT CAST(? AS JSON)');$q->execute([json_encode($v,JSON_THROW_ON_ERROR)]);$row[$k]=$q->fetchColumn();}return $row;
    }
    private function insert(string $table,array $row,array $columns):void
    {
        if(array_diff(array_keys($row),$columns)||array_diff($columns,array_keys($row)))throw new \DomainException('Publication columns differ from the approved schema.');
        $row=self::jsonRow($this->pdo,$row);$this->pdo->prepare('INSERT INTO `'.$table.'` (`'.implode('`,`',$columns).'`) VALUES('.implode(',',array_fill(0,count($columns),'?')).')')->execute(array_map(fn($k)=>$row[$k],$columns));
    }
    /** Existing single-program API retains independent transaction and fault-stage behavior. */
    public function publish(string $key,string $identityKey,string $mappingKey,?\Closure $fault=null):array
    {
        $result=$this->publishBatch([['publication'=>$key,'identity'=>$identityKey,'mapping'=>$mappingKey]],
            $fault===null?null:static function(string $stage,int $index)use($fault):void{$fault($stage);});
        return $result['programs'][0];
    }

    /** One connection, one allocation lock, one transaction; no receipt escapes before COMMIT.
     * Each exact operation requires the existing publication AND identity/mapping authority.
     * No new approval tier, registry writer, admission or academic activation is introduced.
     */
    public function publishBatch(array $operations,?\Closure $fault=null):array
    {
        (new \AdminUsers($this->pdo,$this->actor))->authorize(true);
        if($this->pdo->inTransaction())throw new \LogicException('An independent publication transaction is required.');
        if(!array_is_list($operations)||!$operations||count($operations)>22)throw new \DomainException('Select one exact ordered publication operation for each program.');
        $entries=[];$identityEntries=[];$seen=[];$programs=[];$identities=(new Identity($this->pdo))->packets();
        foreach($operations as $op){
            if(!is_array($op)||count($op)!==3||array_diff(array_keys($op),['publication','identity','mapping']))throw new \DomainException('Exact publication, identity and mapping keys are required.');
            foreach($op as $key)if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \DomainException('Exact reviewed publication keys are required.');
            $entry=$this->packet($op['publication']);$program=$entry['payload']['program']['program_Key']??null;
            $batch=$entry['approval']['batch']??null;
            if(count($operations)>1||$batch!==null){
                $wanted=['version'=>1,'database'=>$entry['payload']['database'],'operationHash'=>Identity::hash($operations),'programCount'=>count($operations)];
                if(!is_array($batch)||Identity::hash($batch)!==Identity::hash($wanted))throw new \DomainException('Exact ordered batch publication approval requires review.');
            }
            if(isset($seen[$op['publication']])||!is_string($program)||isset($programs[$program]))throw new \DomainException('Duplicate programs cannot enter a publication transaction.');
            $seen[$op['publication']]=true;$programs[$program]=true;$entries[]=$entry;
            foreach(['identity','mapping']as$kind){$key=$op[$kind];$row=$identities[$key]??null;
                if(!is_array($row)||!is_array($row['payload']??null)||Identity::hash($row['payload'])!==$key||($row['payload']['kind']??null)!==$kind)throw new \DomainException('Exact graduate identity approval requires review.');
                $identityEntries[$key]=$row;
            }
        }
        // Current write graph only. Refuse engines that cannot honor the promised rollback.
        $tables=['Course','Major','NB_GraduateSource','NB_GraduatePolicyVersion','NB_GraduateProgramVersion','NB_GraduateCourseVersion','NB_GraduateProgramCourse','NB_GraduateProgramIdentity','NB_GraduateProgramIdentityVersion','NB_GraduateMetadataRevision'];
        $q=$this->pdo->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.implode(',',array_fill(0,count($tables),'?')).')');$q->execute($tables);$engines=$q->fetchAll(\PDO::FETCH_KEY_PAIR);
        if(count($engines)!==count($tables)||array_filter($engines,static fn($engine)=>$engine!=='InnoDB'))throw new \DomainException('Publication requires transactional metadata tables.');
        $lock='nb-program:'.$this->pdo->query('SELECT DATABASE()')->fetchColumn();$q=$this->pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);
        if((int)$q->fetchColumn()!==1)throw new \DomainException('Another program writer is active. Reload.');
        try{
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$this->pdo->beginTransaction();$results=[];
            foreach($operations as $index=>$op){
                if(Identity::hash($this->packet($op['publication']))!==Identity::hash($entries[$index]))throw new \DomainException('Publication approval changed before commit.');
                $stage=$fault===null?null:static function(string$name)use($fault,$index):void{$fault($name,$index);};
                $results[]=$this->publishInTransaction($op['publication'],$op['identity'],$op['mapping'],$entries[$index],$stage);
                if($fault)$fault('before-commit',$index);
            }
            // Revalidate ALL earlier packets immediately before the sole commit, not only the last.
            foreach($operations as$index=>$op)if(Identity::hash($this->packet($op['publication']))!==Identity::hash($entries[$index]))throw new \DomainException('Publication approval changed before commit.');
            $current=(new Identity($this->pdo))->packets();
            foreach($identityEntries as$key=>$original){if(Identity::hash($current[$key]??null)!==Identity::hash($original))throw new \DomainException('Graduate identity approval changed before commit.');(new Identity($this->pdo))->packet($key,$original['payload']['kind']);}
            (new \AdminUsers($this->pdo,$this->actor))->authorize(true);
            $this->pdo->commit();
            return ['programs'=>$results,'programCount'=>count($results),'operationHash'=>Identity::hash($operations),'committed'=>true,'academicActivation'=>false];
        }catch(\Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof \PDOException&&(int)($e->errorInfo[1]??0)===1062)throw new \DomainException('The approved publication already exists. Reload.');throw$e;}
        finally{$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }

    /** Existing publication body; only the public composition methods own transaction/lock. */
    private function publishInTransaction(string$key,string$identityKey,string$mappingKey,array$entry,?\Closure$fault):array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('An active publication transaction is required.');
        $p=$entry['payload'];(new \AdminUsers($this->pdo,$this->actor))->authorize(true);
            $q=$this->pdo->prepare('SELECT * FROM Department WHERE dept_ID=? FOR SHARE');$q->execute([$p['departmentId']]);$dept=$q->fetch();if(!$dept||Identity::hash($dept)!==$p['departmentRecordHash'])throw new \DomainException('Approved graduate department changed.');
            $v=$p['program'];$i=$p['parentIdentity'];$r=$v['requirements_JSON'];
            if(!in_array($v['degree_Level'],['Masters','PhD'],true)||$i['department']!==$p['departmentId']||$i['degree']!==$v['degree_Level']||$i['code']!==$v['program_Code']||!is_int($r['firstTerm']??null)||!is_array($r['required']??null)||!is_array($r['electives']??null)||($r['academicActivationAllowed']??null)!==false||!($p['source']['authority']==='northbridge'&&$p['source']['review_Status']==='verified'||PublicationRehearsal::publication($this->pdo,$p))||($p['source']['evidence_JSON']['academicActivationAllowed']??null)!==false)throw new \DomainException('Approved project identity and academic boundaries differ.');
            self::validateStructure($p);$revisionPlan=MetadataRevision::inspectPublication($this->pdo,$p);$seen=[];foreach($p['courses'] as $course){CoursePublication::inspect($this->pdo,$course,$p['departmentId']);CoursePublication::inspectVersion($this->pdo,$course);$seen[$course['version']['course_Key']]=true;}
            $this->insert('NB_GraduateSource',$p['source'],['source_ID','authority','source_URL','edition','review_Status','evidence_JSON']);
            $this->insert('NB_GraduatePolicyVersion',$p['policy'],['policy_Key','degree_Level','review_Status','source_ID','policy_JSON']);
            $this->insert('NB_GraduateProgramVersion',$v,['program_Key','program_Code','program_Name','award','degree_Level','catalog_Version','track','review_Status','source_ID','policy_Key','requirements_JSON']);if($fault)$fault('program');
            foreach($p['courses']as$c){CoursePublication::apply($this->pdo,$c,$p['departmentId']);if(CoursePublication::versionAction($c)==='create-new')$this->insert('NB_GraduateCourseVersion',$c['version'],['course_Key','relational_Course_ID','course_Code','title','credits','degree_Level','catalog_Version','first_Term','last_Term','review_Status','source_ID','prerequisites_JSON','corequisites_JSON']);$this->insert('NB_GraduateProgramCourse',['program_Key'=>$v['program_Key'],'course_Key'=>$c['version']['course_Key'],'category'=>$c['category']],['program_Key','course_Key','category']);}MetadataRevision::recordPublication($this->pdo,$p,$revisionPlan,$this->actor,$entry['approval']);if($fault)$fault('revisions');if($fault)$fault('courses');
            $result=(new IdentityWriter($this->pdo,$this->actor))->publishInTransaction($identityKey,$mappingKey,$fault);
            if(Identity::hash($this->packet($key))!==Identity::hash($entry))throw new \DomainException('Publication approval changed before commit.');
            (new \AdminUsers($this->pdo,$this->actor))->authorize(true);
            (new Identity($this->pdo))->mapping($v['program_Key']);
            $referenced=count(array_filter($p['courses'],static fn($c)=>($c['versionAction']??'create-new')==='reference-existing'));
            return $result+['physicalCourses'=>count($seen),'courseVersionsCreated'=>count($seen)-$referenced,'courseVersionsReferenced'=>$referenced,'credits'=>$r['credits'],'academicActivation'=>false];
    }
}
