<?php
declare(strict_types=1);
namespace Northbridge\Academic;

/** Published prospective rights are selected only for a NEW declaration/account. */
function prospective_program_rights(\PDO $pdo,string $kind,int $id,int $term):?array
{
    if(!in_array($kind,['major','minor'],true)||$id<1||$term<1)throw new \DomainException('Select an exact undergraduate program and term.');
    $column=$kind.'_ID';$table=$kind==='major'?'Major':'Minor';
    if($kind==='major')\Northbridge\Graduate\Identity::exclude($pdo,$id);
    $q=$pdo->prepare("SELECT * FROM `$table` WHERE `$column`=?");$q->execute([$id]);$identity=$q->fetch();
    if(!$identity)throw new \DomainException('The program identity is unavailable.');
    $q=$pdo->prepare("SELECT package_Key,effective_Term FROM NB_ProgramAmendment WHERE `$column`=? AND action='Published' AND effective_Term<=? UNION ALL SELECT package_Key,effective_Term FROM NB_UndergraduateProgramPublication WHERE `$column`=? AND effective_Term<=? ORDER BY effective_Term DESC");
    $q->execute([$id,$term,$id,$term]);$rows=$q->fetchAll();if(!$rows)return null;
    $heads=array_values(array_filter($rows,static fn($r)=>(int)$r['effective_Term']===(int)$rows[0]['effective_Term']));
    if(count($heads)!==1)throw new \DomainException('The effective program publication is ambiguous.');
    $publication=program_package_publication($pdo,$heads[0]['package_Key']);
    $payload=$publication['payload']??null;
    if(!is_array($payload)||$payload['kind']!==$kind||$payload['name']!==$identity[$kind.'_Name']
        ||($payload['degree']??null)!=='Undergraduate'||(int)$publication[$column]!==$id
        ||(int)$publication['effective_Term']>$term)throw new \DomainException('The exact program publication requires review.');
    $versions=new CourseVersions($pdo);$package=$versions->package($heads[0]['package_Key']);
    $matches=array_values(array_filter($package['programs'],static fn($p)=>$p['kind']===$kind&&$p['program']===$identity[$kind.'_Name']));
    if(count($matches)!==1)throw new \DomainException('The published requirements do not match this program.');
    $approval=program_publication_approval($pdo,$payload);if(!$approval)throw new \DomainException('The published source approval is unavailable.');
    return ['key'=>$heads[0]['package_Key'],'package'=>$package,'program'=>$matches[0],'explicitBinding'=>false,
        'programCourseRefs'=>$package['programAmendmentCourseRefs']??null,'metadata'=>$payload['metadata']??null,
        'department'=>(int)$payload['department'],'publicationID'=>$publication['publication_ID'],
        'publicationHash'=>CourseVersions::hash($payload),'approvalHash'=>CourseVersions::hash($approval),
        'publicationSemester'=>(int)$publication['effective_Semester_ID'],'publicationTerm'=>(int)$publication['effective_Term']];
}

/** Immutable row + approved publication, never a form-created curriculum authority. */
function prospective_program_binding_valid(\PDO $pdo,array $binding,array $evidence):bool
{
    try{
        if(($evidence['kind']??null)==='student-self-service-program-binding')return student_program_binding_valid($pdo,$binding,$evidence);
        if(($evidence['kind']??null)!=='prospective-initial-program-binding'||($evidence['version']??null)!==1
            ||($evidence['approved']??null)!==true||($evidence['actorSecurity']??null)!=='Write'
            ||!in_array($evidence['scope']??null,['new-declaration','new-account'],true)
            ||$binding['action']!=='Bind'||$binding['predecessor_ID']!==null)return false;
        $identity=array_diff_key($binding,['evidence_JSON'=>true]);
        if(($evidence['bindingHash']??null)!==CourseVersions::hash($identity))return false;
        $kind=$binding['major_ID']!==null?'major':'minor';$id=(int)$binding[$kind.'_ID'];
        $rights=prospective_program_rights_at_package($pdo,$kind,$id,(int)$binding['effective_Term'],$binding['package_Key']);
        foreach(['publicationID','publicationHash','approvalHash']as$key)if(($evidence[$key]??null)!==$rights[$key])return false;
        $q=$pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$binding['effective_Semester_ID']]);$name=$q->fetchColumn();
        if(!is_string($name)||!preg_match('/^(Spring|Fall) (20[0-9]{2})$/D',$name,$m)
            ||(int)$binding['effective_Term']!==(int)($m[2].($m[1]==='Fall'?'09':'02')))return false;
        // The current actor's later lock/privilege changes do not revoke a past committed binding.
        $q=$pdo->prepare('SELECT 1 FROM Admin WHERE admin_ID=?');$q->execute([$binding['approved_By']]);
        return(bool)$q->fetchColumn();
    }catch(\Throwable){return false;}
}

/** Historical initial bindings keep the exact publication, never a newer effective head. */
function prospective_program_rights_at_package(\PDO $pdo,string $kind,int $id,int $term,string $key):array
{
    $publication=program_package_publication($pdo,$key);$p=$publication['payload']??null;
    if(!is_array($p)||$p['kind']!==$kind||(int)($publication[$kind.'_ID']??0)!==$id
        ||(int)$publication['effective_Term']>$term)throw new \DomainException('The bound program version is not applicable.');
    $approval=program_publication_approval($pdo,$p);if(!$approval)throw new \DomainException('The bound source requires review.');
    $package=(new CourseVersions($pdo))->package($key);$matches=array_values(array_filter($package['programs'],static fn($x)=>$x['kind']===$kind&&$x['program']===$p['name']));
    if(count($matches)!==1)throw new \DomainException('The bound program requirements are ambiguous.');
    return ['key'=>$key,'publicationID'=>$publication['publication_ID'],'publicationHash'=>CourseVersions::hash($p),'approvalHash'=>CourseVersions::hash($approval)];
}

function append_prospective_program_binding(\PDO $pdo,int $sid,string $kind,int $program,int $term,int $actor,string $scope,?int $request=null):?array
{
    if(!$pdo->inTransaction()||!in_array($scope,['new-declaration','new-account'],true))throw new \LogicException('An authenticated initial program transaction is required.');
    require_once dirname(__DIR__).'/admin-users.php';(new \AdminUsers($pdo,$actor))->authorize(true);
    $q=$pdo->prepare('SELECT student_Type FROM Student WHERE student_ID=? FOR UPDATE');$q->execute([$sid]);
    if($q->fetchColumn()!=='Undergraduate')throw new \DomainException('Graduate identities cannot use undergraduate catalog bindings.');
    $column=$kind.'_ID';if(!in_array($kind,['major','minor'],true))throw new \DomainException('Invalid program scope.');
    $q=$pdo->prepare("SELECT * FROM NB_UndergraduateProgramCatalogBinding WHERE student_ID=? AND `$column`=? FOR UPDATE");$q->execute([$sid,$program]);
    if($q->fetch())throw new \DomainException('Existing program rights require a separately reviewed transition.');
    $rights=prospective_program_rights($pdo,$kind,$program,$term);if($rights===null)return null;
    $q=$pdo->prepare("SELECT 1 FROM `".($kind==='major'?'Student_Major':'Student_Minor')."` WHERE student_ID=? AND `$column`=?");$q->execute([$sid,$program]);
    if(!$q->fetchColumn())throw new \DomainException('An initial catalog binding requires the exact active declaration.');
    $timeline=require dirname(__DIR__,2).'/config/academic-timeline.php';$label=$timeline['current_semester'];
    if(!preg_match('/^(Spring|Fall) (20[0-9]{2})$/D',$label,$m)||(int)($m[2].($m[1]==='Fall'?'09':'02'))!==$term)throw new \DomainException('The prospective declaration must use the reviewed current term.');
    $q=$pdo->prepare('SELECT semester_ID FROM Semester WHERE semester_Name=? ORDER BY semester_ID');$q->execute([$label]);$terms=$q->fetchAll(\PDO::FETCH_COLUMN);
    if(count($terms)!==1)throw new \DomainException('The declaration semester needs an exact reviewed identity.');
    $b=['binding_ID'=>bin2hex(random_bytes(16)),'student_ID'=>$sid,'major_ID'=>$kind==='major'?$program:null,'minor_ID'=>$kind==='minor'?$program:null,
        'package_Key'=>$rights['key'],'effective_Semester_ID'=>(int)$terms[0],'effective_Term'=>$term,'action'=>'Bind','predecessor_ID'=>null,'approved_By'=>$actor,'request_ID'=>$request];
    $e=['version'=>1,'kind'=>'prospective-initial-program-binding','approved'=>true,'actorSecurity'=>'Write','scope'=>$scope,
        'bindingHash'=>CourseVersions::hash($b),'publicationID'=>$rights['publicationID'],'publicationHash'=>$rights['publicationHash'],'approvalHash'=>$rights['approvalHash'],
        'recordedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'policy'=>'new-rights-only-existing-declarations-and-advisors-preserved'];
    $b['evidence_JSON']=json_encode($e,JSON_THROW_ON_ERROR);$columns=array_keys($b);
    $pdo->prepare('INSERT INTO NB_UndergraduateProgramCatalogBinding(`'.implode('`,`',$columns).'`) VALUES('.implode(',',array_fill(0,count($columns),'?')).')')->execute(array_values($b));
    if(!prospective_program_binding_valid($pdo,$b,$e))throw new \DomainException('Initial catalog binding could not be independently verified.');
    return$b;
}

/** Exact approved curriculum for a new student-selected declaration; no historical rebinding. */
function student_selection_initial_rights(\PDO $pdo,string $kind,int $program,int $term):array
{
    $right=prospective_program_rights($pdo,$kind,$program,$term);if($right!==null)return$right;
    $v=new CourseVersions($pdo);$key=$v->approvals()['baselinePackage']??null;if(!is_string($key))throw new \DomainException('The approved baseline catalog is unavailable.');
    $package=$v->package($key);$table=$kind==='major'?'Major':'Minor';$q=$pdo->prepare("SELECT {$kind}_Name name,dept_ID FROM `$table` WHERE {$kind}_ID=?");$q->execute([$program]);$identity=$q->fetch();
    $programs=array_values(array_filter($package['programs'],static fn($p)=>$p['kind']===$kind&&$p['program']===($identity['name']??null)));
    if(count($programs)!==1)throw new \DomainException('The selected program has no approved requirements.');
    return ['key'=>$key,'package'=>$package,'program'=>$programs[0],'explicitBinding'=>false,'programCourseRefs'=>$package['courseRefs'],'department'=>(int)$identity['dept_ID']];
}
function student_program_binding_head(array $rows):?array
{
    if(!$rows)return null;$ancestors=array_filter(array_column($rows,'predecessor_ID'));$heads=array_values(array_filter($rows,static fn($r)=>!in_array($r['binding_ID'],$ancestors,true)));
    if(count($heads)!==1)throw new \DomainException('Catalog binding history is ambiguous.');return$heads[0];
}
function student_program_binding_valid(\PDO $pdo,array $b,array $e):bool
{
    try{
        if(($e['kind']??null)!=='student-self-service-program-binding'||($e['version']??null)!==1||($e['actorRole']??null)!=='Student'||($e['actorId']??null)!==(int)$b['student_ID']||$b['approved_By']!==null||($e['policyRevision']??null)!=='student-self-service-2026-11-26'||($e['approved']??null)!==true||($e['bindingHash']??null)!==CourseVersions::hash(array_diff_key($b,['evidence_JSON'=>true])))return false;
        $q=$pdo->prepare('SELECT * FROM NB_ProgramChangeRequest WHERE request_ID=? AND student_ID=?');$q->execute([$b['request_ID'],$b['student_ID']]);$r=$q->fetch();if(!$r||$r['reviewed_By']!==null)return false;
        $before=json_decode($r['before_JSON'],true,512,JSON_THROW_ON_ERROR);if(($before['studentPolicy']['revision']??null)!==$e['policyRevision'])return false;
        if($r['status']!=='Applied'&& !($r['status']==='Applying'&&$pdo->inTransaction()&&($_SESSION['user_type']??null)==='Student'&&(int)($_SESSION['user_id']??0)===(int)$b['student_ID']))return false;
        $kind=$r['program_Kind'];$id=$b[$kind.'_ID'];$column=($b['action']==='Bind'?'new_':'old_').ucfirst($kind).'_ID';if($id===null||(int)$id!==(int)$r[$column])return false;
        $q=$pdo->prepare('SELECT student_Type FROM Student WHERE student_ID=?');$q->execute([$b['student_ID']]);if($q->fetchColumn()!=='Undergraduate')return false;if($kind==='major')\Northbridge\Graduate\Identity::exclude($pdo,(int)$id);
        $versions=new CourseVersions($pdo);$package=$versions->package($b['package_Key']);if(($e['packageHash']??null)!==CourseVersions::hash($package))return false;
        $table=$kind==='major'?'Major':'Minor';$q=$pdo->prepare("SELECT {$kind}_Name FROM `$table` WHERE {$kind}_ID=?");$q->execute([$id]);$name=$q->fetchColumn();if(count(array_filter($package['programs'],static fn($p)=>$p['kind']===$kind&&$p['program']===$name))!==1)return false;
        if($b['package_Key']!==($versions->approvals()['baselinePackage']??null)){$rights=prospective_program_rights_at_package($pdo,$kind,(int)$id,(int)$b['effective_Term'],$b['package_Key']);foreach(['publicationID','publicationHash','approvalHash']as$key)if(($e[$key]??null)!==$rights[$key])return false;}
        $q=$pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$b['effective_Semester_ID']]);$term=$q->fetchColumn();return is_string($term)&&preg_match('/^(Spring|Fall) (20[0-9]{2})$/D',$term,$m)&&(int)$b['effective_Term']===(int)($m[2].($m[1]==='Fall'?'09':'02'));
    }catch(\Throwable){return false;}
}
function student_program_can_redeclare(\PDO $pdo,int $sid,string $kind,int $id,int $term):bool
{
    $q=$pdo->prepare("SELECT * FROM NB_UndergraduateProgramCatalogBinding WHERE student_ID=? AND {$kind}_ID=?");$q->execute([$sid,$id]);$head=student_program_binding_head($q->fetchAll());
    return$head!==null&&$head['action']==='End'&&(int)$head['effective_Term']<=$term&&student_program_binding_valid($pdo,$head,json_decode($head['evidence_JSON'],true));
}
function append_student_program_binding(\PDO $pdo,int $sid,string $kind,int $id,string $action,int $request):array
{
    if(!$pdo->inTransaction()||!in_array($kind,['major','minor'],true)||!in_array($action,['Bind','End'],true)||($_SESSION['user_type']??null)!=='Student'||(int)($_SESSION['user_id']??0)!==$sid)throw new \LogicException('An authenticated student declaration transaction is required.');
    $q=$pdo->prepare("SELECT * FROM NB_UndergraduateProgramCatalogBinding WHERE student_ID=? AND {$kind}_ID=? FOR UPDATE");$q->execute([$sid,$id]);$head=student_program_binding_head($q->fetchAll());$term=program_amendment_current_term();
    if($head&&(int)$head['effective_Term']>$term)throw new \DomainException('A future catalog binding needs a separately reviewed transition.');
    if($action==='Bind'&&$head&&!student_program_can_redeclare($pdo,$sid,$kind,$id,$term))throw new \DomainException('An active catalog binding cannot be overwritten.');
    if($action==='End'&&$head&&$head['action']==='End')throw new \DomainException('This program was already removed.');
    $rights=student_selection_initial_rights($pdo,$kind,$id,$term);$key=$action==='End'&&$head?$head['package_Key']:$rights['key'];$versions=new CourseVersions($pdo);$package=$versions->package($key);
    $timeline=require dirname(__DIR__,2).'/config/academic-timeline.php';$q=$pdo->prepare('SELECT semester_ID FROM Semester WHERE semester_Name=?');$q->execute([$timeline['current_semester']]);$terms=$q->fetchAll(\PDO::FETCH_COLUMN);if(count($terms)!==1)throw new \DomainException('The declaration term requires an exact semester identity.');
    $b=['binding_ID'=>bin2hex(random_bytes(16)),'student_ID'=>$sid,'major_ID'=>$kind==='major'?$id:null,'minor_ID'=>$kind==='minor'?$id:null,'package_Key'=>$key,'effective_Semester_ID'=>(int)$terms[0],'effective_Term'=>$term,'action'=>$action,'predecessor_ID'=>$head['binding_ID']??null,'approved_By'=>null,'request_ID'=>$request];
    $e=['version'=>1,'kind'=>'student-self-service-program-binding','actorRole'=>'Student','actorId'=>$sid,'policyRevision'=>'student-self-service-2026-11-26','approved'=>true,'bindingHash'=>CourseVersions::hash($b),'packageHash'=>CourseVersions::hash($package),'recordedAt'=>gmdate('c')];
    if($key!==($versions->approvals()['baselinePackage']??null))$e+=prospective_program_rights_at_package($pdo,$kind,$id,$term,$key);
    $b['evidence_JSON']=json_encode($e,JSON_THROW_ON_ERROR);$cols=array_keys($b);$pdo->prepare('INSERT INTO NB_UndergraduateProgramCatalogBinding(`'.implode('`,`',$cols).'`) VALUES('.implode(',',array_fill(0,count($cols),'?')).')')->execute(array_values($b));
    if(!student_program_binding_valid($pdo,$b,$e))throw new \DomainException('The student catalog event could not be verified.');return$b;
}
