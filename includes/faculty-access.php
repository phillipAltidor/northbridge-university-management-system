<?php
declare(strict_types=1);
require_once __DIR__.'/account/Access.php';
require_once __DIR__.'/graduate/Identity.php';
require_once __DIR__.'/student-directory-status.php';
/** Recheck the actual role/profile, not just a client selector or stale session role. */
function faculty_identity(PDO $pdo,int $id,bool $lock=false):array
{
 $q=$pdo->prepare("SELECT f.faculty_ID,f.faculty_Type,l.user_Password FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID JOIN Login l ON l.user_ID=f.faculty_ID WHERE f.faculty_ID=? AND u.user_Type='Faculty' AND l.user_Type='Faculty'".($lock?' FOR UPDATE':''));$q->execute([$id]);$f=$q->fetch();
 if(!$f||!\Northbridge\Account\Access::permitted($pdo,$id,$lock)||($_SESSION['user_type']??null)!=='Faculty'||(int)($_SESSION['user_id']??0)!==$id||!isset($_SESSION['auth_version'])||!hash_equals($_SESSION['auth_version'],hash('sha256',$f['user_Password'])))throw new DomainException('Your Faculty session is no longer valid. Please sign in again.');return$f;
}
function faculty_readonly():void{header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit('This information is read-only.');}}
function faculty_student_search(PDO $pdo,string $query):array
{
 if(trim($query)==='')return[];$q=$pdo->prepare("SELECT s.student_ID,s.student_Type,s.student_Year,u.first_Name,u.middle_Name,u.last_Name,m.major_Name FROM Student s JOIN User u ON u.user_ID=s.student_ID LEFT JOIN Major m ON m.major_ID=s.major_ID WHERE u.user_Type='Student' AND (CAST(s.student_ID AS CHAR)=? OR CONCAT_WS(' ',u.first_Name,u.middle_Name,u.last_Name) LIKE ? ESCAPE '!') ORDER BY u.last_Name,u.first_Name,s.student_ID LIMIT 25");$q->execute([$query,'%'.str_replace(['!','%','_'],['!!','!%','!_'],$query).'%']);$rows=$q->fetchAll();foreach($rows as&$row)if($row['student_Type']==='Graduate'){try{$identity=(new \Northbridge\Graduate\Identity($pdo))->student((int)$row['student_ID']);$row['graduate_Program']=$identity?$identity['program']['program_Name']:null;}catch(DomainException){$row['graduate_Program']=null;}}unset($row);require_once __DIR__.'/student-profile.php';require_once __DIR__.'/graduate/Repository.php';$timeline=require __DIR__.'/../config/academic-timeline.php';$term=\Northbridge\Graduate\Repository::term($timeline['current_semester']);foreach($rows as&$row)if($row['student_Type']==='Graduate'&&$term!==null){$future=student_profile_graduate_prospective($pdo,(int)$row['student_ID'],$term);$row['graduate_Prospective']=array_map(fn($b)=>$b['name'].' — effective '.\Northbridge\Graduate\CourseVersion::termLabel($b['effectiveTerm']),$future['bindings']);$row['graduate_ProspectiveReview']=$future['reviewRequired'];}unset($row);return$rows;
}

function require_faculty_identity(PDO $pdo):array{try{return faculty_identity($pdo,(int)$_SESSION['user_id']);}catch(DomainException){http_response_code(403);exit('Your Faculty access changed. Please sign in again.');}}

/** Academic-only directory; retains the existing Faculty student-read scope. */
function faculty_student_directory(PDO $pdo,string $query,string $level,string $program,int $page,string $academicStatus='all'):array
{
    if(!mb_check_encoding($query,'UTF-8')||mb_strlen($query)>100||preg_match('/[\x00-\x1f\x7f]/u',$query)
        ||!in_array($level,['','Undergraduate','Masters','PhD'],true)||($program!==''&&!preg_match('/^[1-9][0-9]{0,9}$/D',$program))
        ||$page<1||$page>1000000)throw new InvalidArgumentException('Select valid student search filters.');
    $options=$pdo->query("SELECT DISTINCT m.major_ID,m.major_Name FROM Major m WHERE EXISTS(SELECT 1 FROM Student s WHERE s.major_ID=m.major_ID) OR EXISTS(SELECT 1 FROM Student_Major sm WHERE sm.major_ID=m.major_ID) ORDER BY m.major_Name,m.major_ID")->fetchAll();
    if($program!==''&&!in_array((int)$program,array_map('intval',array_column($options,'major_ID')),true))throw new InvalidArgumentException('Select an existing major or program.');
    $from=" FROM Student s JOIN User u ON u.user_ID=s.student_ID LEFT JOIN Login l ON l.user_ID=s.student_ID LEFT JOIN Graduate_Student g ON g.student_ID=s.student_ID";
    $where=" WHERE u.user_Type='Student'".StudentDirectoryStatus::filter($academicStatus);$params=[];$query=trim($query);
    if($query!==''){
        $terms=preg_split('/\s+/u',$query,-1,PREG_SPLIT_NO_EMPTY);
        $where.=' AND (CAST(s.student_ID AS CHAR)=? OR LOCATE(?,l.user_Email)>0 OR ('.implode(' AND ',array_fill(0,count($terms),"LOCATE(?,CONCAT_WS(' ',u.first_Name,u.middle_Name,u.last_Name))>0")).'))';
        $params=[$query,$query,...$terms];
    }
    if($level==='Undergraduate')$where.=" AND s.student_Type='Undergraduate'";
    elseif($level!==''){$where.=" AND s.student_Type='Graduate' AND g.Program=?";$params[]=$level==='Masters'?"Master's":'PhD';}
    if($program!==''){$where.=' AND (s.major_ID=? OR (s.student_Type=\'Undergraduate\' AND EXISTS(SELECT 1 FROM Student_Major sm WHERE sm.student_ID=s.student_ID AND sm.major_ID=?)))';$params[]=(int)$program;$params[]=(int)$program;}
    $q=$pdo->prepare('SELECT COUNT(*)'.$from.$where);$q->execute($params);$total=(int)$q->fetchColumn();
    $pages=max(1,(int)ceil($total/25));$page=min($page,$pages);
    $q=$pdo->prepare('SELECT s.student_ID'.$from.$where.' ORDER BY u.last_Name,u.first_Name,s.student_ID LIMIT 25 OFFSET '.(($page-1)*25));$q->execute($params);
    $rows=[];foreach($q->fetchAll(PDO::FETCH_COLUMN)as$id){foreach(faculty_student_search($pdo,(string)$id)as$row)if((int)$row['student_ID']===(int)$id){$rows[]=$row;break;}}
    return compact('rows','options','total','page','pages');
}
