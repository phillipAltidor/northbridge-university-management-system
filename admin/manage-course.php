<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/layout.php';require_role(['Admin']);require_once __DIR__.'/../includes/admin.php';require_admin($pdo);require_once __DIR__.'/../includes/course-management.php';require_once __DIR__.'/../includes/student-university.php';
header('Cache-Control: no-store, private');
$method=$_SERVER['REQUEST_METHOD'];
if(!in_array($method,['GET','HEAD','POST'],true)){http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported course action.');}
$path=$courseNav??'admin/manage-course.php';
$directCreate=$path==='admin/create-course.php';
require_once __DIR__.'/../includes/course-create-prerequisites.php';
$title=$directCreate?'Create Course':'Update Course';
$service=new CourseManagement($pdo,(int)$_SESSION['user_id']);
$departments=$pdo->query('SELECT dept_ID,dept_Name FROM Department ORDER BY dept_Name')->fetchAll(PDO::FETCH_ASSOC);
$courseCodePreviews=$directCreate?$service->courseCodePreviews($departments, null):[];
$courseLevel=null;
$id=$_GET['draft']??null;$base=$_GET['course']??null;$draft=null;$baseHash=null;$loaded=false;$error='';
$courseSearch=$_GET['q']??'';$courseOptions=[];
if(!is_string($courseSearch)||mb_strlen($courseSearch)>100||preg_match('/[\x00-\x1f\x7f]/',$courseSearch)){http_response_code(400);exit('Use a course search of no more than 100 characters.');}
$courseSearch=trim($courseSearch);
$departmentSearch=$directCreate?'':($_GET['department']??'');
if($departmentSearch!==''&&(!is_string($departmentSearch)||!ctype_digit($departmentSearch)
    ||!in_array((int)$departmentSearch,array_map('intval',array_column($departments,'dept_ID')),true))){
 http_response_code(400);exit('Select an existing department.');
}
$departmentSearch=$departmentSearch===''?null:(int)$departmentSearch;
$notice=$_SESSION['course_notice']??'';$publishedCourse=$_SESSION['course_published']??null;
unset($_SESSION['course_notice'],$_SESSION['course_published']);
$value=['code'=>'','catalog'=>'2026-2027','degree'=>'Undergraduate','department'=>'','title'=>'','description'=>'','credits'=>'','rule'=>['type'=>'review-required'],'source'=>['reference'=>'','sha256'=>''],'origin'=>'northbridge-created','base'=>null];
try{
 if($directCreate&&($id!==null||$base!==null))throw new DomainException('Use Update Course to select an existing course or revision.');
 if($id!==null){
  if(!is_string($id))throw new DomainException('Invalid course revision.');
  $draft=$service->draft($id);$value=$draft['payload'];
  if($value['base']===null)throw new DomainException('Select a published course below to prepare an update.');
  $baseHash=$service->courseHash($value['base']);$loaded=true;
 }elseif($base!==null){
  if(!is_string($base))throw new DomainException('Invalid course.');
  $value=$service->fromCourse($base);$baseHash=$service->courseHash($base);$loaded=true;
 }
}catch(DomainException $e){http_response_code(422);$error=$e->getMessage();}
$effectiveTerm=null;
if($loaded){
 $timeline=require __DIR__.'/../config/academic-timeline.php';
 $currentOrder=academic_semester_order($timeline['current_semester']);
 $savedSemester=$draft ? ($value['effectiveSemester']??null) : null;
 if($savedSemester!==null){
  $query=$pdo->prepare('SELECT semester_ID,semester_Name FROM Semester WHERE semester_ID=?');
  $query->execute([$savedSemester]);
  $term=$query->fetch(PDO::FETCH_ASSOC);
  if($term && (($draft['state']??null)==='Published' ||
      (preg_match('/^(Spring|Fall) [0-9]{4}$/D',$term['semester_Name']) && academic_semester_order($term['semester_Name'])>$currentOrder))){
   $effectiveTerm=$term;
  }
 }
 if($effectiveTerm===null && ($draft['state']??null)!=='Published'
     && academic_semester_order($timeline['next_semester'])>$currentOrder){
  $query=$pdo->prepare('SELECT semester_ID,semester_Name FROM Semester WHERE semester_Name=?');
  $query->execute([$timeline['next_semester']]);
  $terms=$query->fetchAll(PDO::FETCH_ASSOC);
  if(count($terms)===1 && $terms[0]['semester_Name']===$timeline['next_semester'])$effectiveTerm=$terms[0];
 }
 if($effectiveTerm!==null && $savedSemester===null)$value['effectiveSemester']=(int)$effectiveTerm['semester_ID'];
}
$legacyEditor=$loaded&&isset($value['projectReason']);
$savedRule=$loaded&&$id===null&&!$legacyEditor?$value['rule']:null;
$savedCourseCode=$value['code'];
$inspection=null;$recordedPrerequisites=[];
if(!$directCreate&&is_string($base)&&$id===null&&$error==='This legacy or graduate course requires a reviewed version mapping before it can be revised.'){
 $reader=new StudentUniversity($pdo);
 foreach($reader->courses()as$course)if($course['course_ID']===$base){$inspection=$course;break;}
 if($inspection){$recordedPrerequisites=$reader->legacyPrerequisites($base);$error='';http_response_code(200);}
}
$_SESSION['course_csrf']??=bin2hex(random_bytes(32));
$binding=['page'=>$path,'draft'=>is_string($id)?$id:null,'course'=>$value['base'],'revision'=>(int)($draft['revision']??0),'baseHash'=>$baseHash];
if($method==='POST'){
 $nonce=$_POST['nonce']??null;$token=$_POST['form_token']??null;
 if(!is_string($nonce)||!is_string($token)||!hash_equals($_SESSION['course_csrf'],$token)||($_SESSION['course_nonces'][$nonce]??null)!==$binding){http_response_code(403);$error='This course form has expired. Reload before trying again.';}
 else{
  unset($_SESSION['course_nonces'][$nonce]);
  try{
   if($error)throw new DomainException($error);
   $revision=$_POST['revision']??null;
   if(!is_string($revision)||!ctype_digit($revision)||(int)$revision!==$binding['revision'])throw new DomainException('The course revision changed. Reload before publishing.');
   if(($_POST['action']??null)!==($directCreate?'create_publish':'update_publish'))throw new DomainException('Use the course publication button to submit this form.');
   if(!$directCreate&&!$loaded)throw new DomainException('Select an existing course to update.');
   $payload=$_POST['payload']??null;
   if(!is_string($payload)||strlen($payload)>30000)throw new DomainException('Invalid course definition.');
   try{$payload=json_decode($payload,true,32,JSON_THROW_ON_ERROR);}catch(JsonException){throw new DomainException('Course definition must be valid JSON.');}
   if(!is_array($payload))throw new DomainException('Provide a course definition.');
   if(($payload['base']??null)!==$binding['course'])throw new DomainException('The course selection does not match this form. Reload before publishing.');
   if($directCreate){
    if(!is_array($payload['rule']??null))throw new DomainException('Select the prerequisite requirements.');
    course_create_validate_prerequisites($payload['rule']);
    $department=filter_var($payload['department']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($department===false||!array_key_exists($department,$courseCodePreviews))throw new DomainException('Select an existing department.');
    $level=filter_var($_POST['course_level']??null,FILTER_VALIDATE_INT);
    if (!in_array($level,CourseManagement::courseLevelsForDegree($payload['degree']??null),true)) {
        throw new DomainException('Select a course level for the chosen degree level.');
    }
    $courseLevel=$level;
    $payload['code']=$courseCodePreviews[$department][$courseLevel]??throw new DomainException('No course codes are available at this level for this department.');
   }else{
    $semester=filter_var($payload['effectiveSemester']??null,FILTER_VALIDATE_INT);
    if($effectiveTerm===null || ($draft['state']??null)==='Published' || $semester!==(int)$effectiveTerm['semester_ID']){
     throw new DomainException('Select the eligible upcoming semester before publishing.');
    }
   }
   if(isset($value['projectReason'])&&($_POST['confirm_legacy']??null)!=='1')throw new DomainException('Confirm the prospective project-only revision before publishing.');
   $value=$service->validate($payload,true);
   try{
    $published=$directCreate?$service->createAndPublish($value,generateCode:true,courseLevel:$courseLevel,projectCourse:true):$service->updateAndPublish($value,$baseHash,$id,$id===null?null:(int)$revision);
   }catch(DomainException $e){
    throw new DomainException(str_replace([' The draft remains available for review.',' Preserve this draft for graduate review.'],[' No course changes were committed.',' No course changes were committed.'],$e->getMessage()));
   }
   $projectGradeUpdate=!$directCreate && $published===$value['base'];
   $_SESSION['course_notice']=$directCreate?'Course '.$published.' published successfully. No section or enrollment was created.'
    :($projectGradeUpdate?'Prerequisite minimum grades updated.':'Course update published successfully. Existing sections and academic records retain their recorded course versions.');
   if($directCreate)$_SESSION['course_published']=$published;
   header('Location: '.app_url($path).($directCreate?'':'?course='.rawurlencode($published).($projectGradeUpdate?'#course-prerequisites':'')),true,303);exit;
  }catch(DomainException $e){http_response_code(422);$error=$e->getMessage();}
  catch(PDOException $e){http_response_code(503);$error='The course could not be published. No changes were committed. Reload before trying again.';}
 }
}
$legacyEditor=$loaded&&isset($value['projectReason']);
$readonly=($GLOBALS['admin_security_level']??null)==='Read-Only';
$nonce=bin2hex(random_bytes(24));$_SESSION['course_nonces'][$nonce]=$binding;
while(count($_SESSION['course_nonces'])>10)array_shift($_SESSION['course_nonces']);
$showEditor=$directCreate||$loaded;if($legacyEditor){$legacyState=(new LegacyCourseBaseline($pdo))->state($value['base']);$recordedPrerequisites=(new StudentUniversity($pdo))->legacyPrerequisites($legacyState['root']);}
$prerequisiteOptions=$directCreate||$savedRule!==null?course_create_prerequisite_options($pdo):[];
$savedPrerequisites=null;
if($savedRule!==null){
 $optionsByCode=[];
 foreach($prerequisiteOptions as $option)if($option['course_Type']==='Undergraduate')$optionsByCode[$option['code']][$option['catalog']]=$option['course_Name'];
 $savedPrerequisites=student_university_prerequisite($savedRule,static function(array $rule)use($optionsByCode): ?string{
  $code=$rule['courseCode']??null;$edition=$rule['catalogVersion']??null;
  if($code===null||$edition===null||!isset($optionsByCode[$code][$edition]))return null;
  return $code.' · '.$optionsByCode[$code][$edition].(count($optionsByCode[$code])>1?' (catalog '.$edition.')':'');
 });
}
if(!$directCreate){
 $sql='SELECT c.course_ID,c.course_Name,c.course_Type,EXISTS(SELECT 1 FROM NB_AcademicCourse a WHERE a.course_ID=c.course_ID) AS versioned FROM Course c';$params=[];$filters=[];
 if($courseSearch!==''){
  $pattern='%'.strtr($courseSearch,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
  $codePattern='%'.strtr(preg_replace('/\s+/u','',$courseSearch),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
  $filters[]="(LOWER(c.course_ID) LIKE LOWER(?) ESCAPE '!' OR c.course_Name LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM NB_AcademicCourse a WHERE a.course_ID=c.course_ID AND LOWER(JSON_UNQUOTE(JSON_EXTRACT(a.definition_JSON,'$.courseCode'))) LIKE LOWER(?) ESCAPE '!') OR EXISTS (SELECT 1 FROM NB_GraduateCourseVersion g WHERE g.relational_Course_ID=c.course_ID AND LOWER(g.course_Code) LIKE LOWER(?) ESCAPE '!'))";
  $params=[$codePattern,$pattern,$codePattern,$codePattern];
 }
 if($departmentSearch!==null){$filters[]='c.dept_ID=?';$params[]=$departmentSearch;}
 if($filters)$sql.=' WHERE '.implode(' AND ',$filters);
 $legacyIDs=array_keys(json_decode(file_get_contents(__DIR__.'/../config/legacy-course-baselines.json'),true,512,JSON_THROW_ON_ERROR)['baselines']);
 $query=$pdo->prepare($sql.' ORDER BY c.course_ID');$query->execute($params);$courseOptions=$query->fetchAll();
}
page_start($title,'Admin',$path);
echo '<link rel="stylesheet" href="'.e(app_url('assets/css/admin-course-management.css')).'"><section class="course-management-page">';
if($error)echo '<p role="alert" tabindex="-1" autofocus>'.e($error).'</p>';
if($notice){echo '<p role="status">'.e($notice);if($publishedCourse!==null)echo ' <a href="'.e(app_url('admin/manage-course.php').'?course='.rawurlencode($publishedCourse).'#course-prerequisites').'">View Saved Prerequisites</a>';echo '</p>';}
?>
<?php if (!$directCreate): ?>
<form method="get" class="course-revision-selector" role="search" aria-label="Search courses">
<div class="course-field"><label for="department-search">Department</label><select name="department" id="department-search"><option value="">All Departments</option><?php foreach($departments as$dep):?><option value="<?=e($dep['dept_ID'])?>"<?=$departmentSearch===(int)$dep['dept_ID']?' selected':''?>><?=e($dep['dept_Name'])?></option><?php endforeach;?></select></div>
<div class="course-field"><label for="course-search">Search Courses</label><input type="search" id="course-search" name="q" maxlength="100" value="<?=e($courseSearch)?>" placeholder="Course code, title or physical ID"></div>
<button>Search Courses</button><?php if($courseSearch!==''||$departmentSearch!==null): ?><a href="<?=e(app_url($path))?>">Clear Search</a><?php endif; ?></form>
<p class="course-search-count" aria-live="polite"><?=count($courseOptions)?> course<?=count($courseOptions)===1?'':'s'?> found</p>
<?php if($courseOptions): ?><form method="get" class="course-revision-selector"><input type="hidden" name="q" value="<?=e($courseSearch)?>"><?php if($departmentSearch!==null):?><input type="hidden" name="department" value="<?=e($departmentSearch)?>"><?php endif;?><div class="course-field"><label for="course">Course</label><select name="course" id="course" required><option value="">Select Course</option><?php foreach($courseOptions as$r):?><option value="<?=e($r['course_ID'])?>"<?=($inspection['course_ID']??$value['base']??null)===$r['course_ID']?' selected':''?>><?=e($r['course_ID'].' · '.$r['course_Name'].((int)$r['versioned']===1&&$r['course_Type']==='Undergraduate'||in_array($r['course_ID'],$legacyIDs,true)||str_starts_with($r['course_ID'],'NBL')?'':' · View recorded details'))?></option><?php endforeach;?></select></div><button>Select Course</button></form>
<?php else: ?><p>No courses match your search.</p><?php endif; ?>
<?php endif; ?>
<?php if($inspection):?><section class="course-definition-card course-recorded-details" aria-label="Selected course details" data-recorded-course="<?=e($inspection['course_ID'])?>">
<h2><?=e($inspection['course_ID'].' · '.$inspection['course_Name'])?></h2>
<dl class="course-recorded-facts"><div><dt>Department</dt><dd><?=e($inspection['dept_Name'])?></dd></div><div><dt>Academic Level</dt><dd><?=e($inspection['course_Type'])?></dd></div><div><dt>Credits</dt><dd><?=e($inspection['course_Credits'])?></dd></div><div><dt>Catalog Version</dt><dd><?=e($inspection['version']??'Not recorded')?></dd></div></dl>
<p><?=e($inspection['course_DSC'])?></p>
<p role="status"><?php if($inspection['course_Type']==='Graduate'&&($inspection['metadataReviewed']??false)):?>This graduate course has a published version. Graduate revisions require the graduate publication workflow; this form supports reviewed undergraduate version updates.<?php elseif($inspection['course_Type']==='Graduate'):?><?=e($inspection['sourceLabel'])?>. Graduate revisions require an exact approved predecessor version and the graduate publication workflow.<?php else:?>This is a recorded legacy course. Its Northbridge baseline must be approved before publishing a prospective version update.<?php endif;?></p>
<h3 id="course-prerequisites">Prerequisites</h3>
<?php if($inspection['course_Type']==='Graduate'):?><p><?=e($inspection['ruleText'])?></p>
<?php elseif($inspection['rule']):?><p><?=e(student_university_prerequisite($inspection['rule']))?></p>
<?php elseif($recordedPrerequisites):?><div class="course-history-scroll"><table><caption>Recorded prerequisite links</caption><thead><tr><th scope="col">Course</th><th scope="col">Course Name</th><th scope="col">Minimum Grade</th></tr></thead><tbody><?php foreach($recordedPrerequisites as$link):?><tr><th scope="row"><?=e($link['prerequisite_course_ID'])?></th><td><?=e($link['course_Name'])?></td><td><?=e($link['min_Grade_Req']?:'Not recorded')?></td></tr><?php endforeach;?></tbody></table></div><p>These recorded links do not establish a complete approved prerequisite rule.</p>
<?php else:?><p>No prerequisite links are recorded. This does not establish that the course has no prerequisites.</p><?php endif;?>
</section><?php endif;?>
<?php $creditOptions=$directCreate?$pdo->query('SELECT DISTINCT course_Credits,course_Type FROM Course WHERE course_Credits BETWEEN 0 AND 2147483647 ORDER BY course_Credits,course_Type')->fetchAll(PDO::FETCH_ASSOC):[];?>
<?php if($showEditor): ?><h2><?=e($directCreate?'New Course':$value['code'])?></h2>
<form method="post" class="course-draft-form"><fieldset class="course-definition-card"<?=($readonly||($draft&&$draft['state']==='Published'))?' disabled':''?>><legend>Course definition</legend>
<input type="hidden" name="form_token" value="<?=e($_SESSION['course_csrf'])?>"><input type="hidden" name="nonce" value="<?=e($nonce)?>"><input type="hidden" name="revision" value="<?=e($draft['revision']??0)?>">
<input type="hidden" id="payload" name="payload" value="<?=e(json_encode($value,JSON_THROW_ON_ERROR))?>">
<div id="course-editor">
<?php $fields=['code'=>'Course Code','catalog'=>'Catalog Version','title'=>'Course Title','description'=>'Description','credits'=>'Credits'];
$fields=$directCreate?['department'=>'Department','level'=>'Course Level']+$fields:$fields+['department'=>'Department'];
foreach($fields as $k=>$label):?><p class="course-field course-field-<?=e($k)?>"><label for="course_<?=e($k)?>"><?=e($label)?></label><?php if($k==='department'):?>
<select id="course_department" data-field="department" required><option value="">Select Department</option><?php foreach($departments as $dep):?><option value="<?=e($dep['dept_ID'])?>"<?php if($directCreate):?> data-course-codes="<?=e(json_encode($courseCodePreviews[(int)$dep['dept_ID']],JSON_THROW_ON_ERROR))?>"<?php endif;?><?=(int)$value['department']===(int)$dep['dept_ID']?' selected':''?>><?=e($dep['dept_Name'].' · '.$dep['dept_ID'])?></option><?php endforeach;?></select>
<?php elseif($k==='level'):?>
<select id="course_level" name="course_level" required>
    <option value="">Select Course Level</option>
    <?php foreach (CourseManagement::COURSE_LEVELS as $career=>$levels): foreach ($levels as $level): ?>
    <option value="<?=e($level)?>" data-career="<?=e($career)?>"<?=$courseLevel===$level?' selected':''?>><?=e($level)?>-level</option>
    <?php endforeach; endforeach; ?>
</select>
<?php elseif($k==='code'&&$directCreate):?>
<input id="course_code" data-field="code" readonly placeholder="Select a department and course level" value="<?=e($value['code'])?>">
<?php elseif($k==='description'):?><textarea id="course_<?=e($k)?>" data-field="<?=e($k)?>" maxlength="500" required><?=e($value[$k])?></textarea><?php elseif($k==='credits'&&$directCreate):?><select id="course_credits" data-field="credits" required><option value="">Select Credits</option><?php foreach($creditOptions as$credit):$credits=(int)$credit['course_Credits'];?><option value="<?=e($credits)?>" data-level="<?=e($credit['course_Type'])?>"<?=$value['credits']!==''&&(int)$value['credits']===$credits&&($value['degree']==='Undergraduate'?'Undergraduate':'Graduate')===$credit['course_Type']?' selected':''?>><?=e($credits===0?'0 credits — noncredit requirement':($credits===12?'12 credits — student teaching':$credits.' '.($credits===1?'credit':'credits')))?></option><?php endforeach;?></select><?php else:?><input id="course_<?=e($k)?>" data-field="<?=e($k)?>" value="<?=e($value[$k])?>"<?=in_array($k,['credits','department'],true)?' type="number" min="'.($k==='credits'?'0':'1').'" step="1"':''?><?=match($k){'code'=>' maxlength="20" pattern="[A-Z]{2,5}[0-9]{3,5}"','catalog'=>' maxlength="9" pattern="20[0-9]{2}-20[0-9]{2}"','title'=>' maxlength="255"','credits'=>' max="2147483647"',default=>''}?> required><?php endif;?></p><?php endforeach;?>
<?php if($value['base']!==null):?>
<p><label for="effectiveSemester">Effective Semester</label>
<select id="effectiveSemester" data-field="effectiveSemester" required>
<?php if($effectiveTerm===null):?>
<option value=""><?=($draft['state']??null)==='Published'?'No semester recorded':'No upcoming semester available'?></option>
<?php else:
$selectedSemester=(int)($value['effectiveSemester']??0)===(int)$effectiveTerm['semester_ID'];
if(!$selectedSemester):?><option value="">Select Upcoming Semester</option><?php endif;?>
<option value="<?=e($effectiveTerm['semester_ID'])?>"<?=$selectedSemester?' selected':''?>><?=e($effectiveTerm['semester_Name'])?></option>
<?php endif;?>
</select></p>
<p>Existing sections and completed work retain the predecessor version. Different-edition publication requires separate source and effective-semester approval.</p>
<?php endif;?>
<p><label for="degree">Degree Level</label><select id="degree" data-field="degree"><?php foreach($legacyEditor&&$value['degree']==='Graduate'?['Graduate']:['Undergraduate','Masters','PhD']as$d):?><option<?=$value['degree']===$d?' selected':''?>><?=e($d)?></option><?php endforeach;?></select></p>
<fieldset class="course-prerequisites" id="course-prerequisites"><legend>Prerequisites</legend>
<?php if($savedPrerequisites!==null):?><p><strong>Saved Prerequisites for <?=e($savedCourseCode)?></strong><br><?=e($savedPrerequisites)?></p><?php endif;?>
<?php if($directCreate):?><div id="rule-editor" data-simple-prerequisites="true"></div>
<script type="application/json" id="course-prerequisite-options"><?=json_encode($prerequisiteOptions,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?></script>
<?php elseif($legacyEditor):?><p>Recorded prerequisite links are preserved. Complete prerequisite and corequisite evidence remains review-required; this metadata revision does not authorize registration.</p><div id="rule-editor" data-legacy-readonly="true"></div><?php if($recordedPrerequisites):?><div class="course-history-scroll"><table><caption>Recorded prerequisite links (original physical identities)</caption><thead><tr><th>Course ID</th><th>Course Name</th><th>Minimum Grade</th></tr></thead><tbody><?php foreach($recordedPrerequisites as$pr):?><tr><td><?=e($pr['prerequisite_course_ID'])?></td><td><?=e($pr['course_Name'])?></td><td><?=e($pr['min_Grade_Req'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?><?php else:?><p>Choose completed courses or concurrent requirements, and combine them with All or Any. A reviewed no-prerequisite decision still needs academic source approval before publication.</p><div id="rule-editor"></div><?php endif;?></fieldset>
<?php if($legacyEditor):?><p class="course-field"><label for="legacy-reason">Reason for prospective update</label><textarea id="legacy-reason" data-field="projectReason" maxlength="1000" required><?=e($value['projectReason'])?></textarea></p><p><label><input type="checkbox" name="confirm_legacy" value="1" required> I confirm this Northbridge project metadata revision. Existing academic records, curriculum requirements and offering restrictions remain unchanged.</label></p><?php endif;?>
</div>
<noscript><p role="alert">Enable JavaScript to edit this course definition. No course changes will be submitted.</p></noscript>
<div class="course-form-actions"><button name="action" value="<?=$directCreate?'create_publish':'update_publish'?>" data-course-action disabled><?=$directCreate?'Publish Project Course':'Publish Course Update'?></button></div></fieldset></form>
<script>
(()=>{
 const payload=document.getElementById('payload'),state=JSON.parse(payload.value),root=document.getElementById('rule-editor');let seq=0;
 if(root.dataset.legacyReadonly==='true'){for(const key of ['code','degree']){const i=document.querySelector('[data-field="'+key+'"]');if(i){if(i.tagName==='SELECT')i.disabled=true;else i.readOnly=true;}}}
 const sync=()=>{payload.value=JSON.stringify(state);};
 const field=(label,control)=>{
  const wrap=document.createElement('p'),text=document.createElement('label');
  control.id='rule_'+(++seq);
  text.htmlFor=control.id;text.textContent=label;
  wrap.append(text,control);
  return wrap;
 };
 const input=(label,value,change)=>{
  const control=document.createElement('input');
  control.type='text';control.value=value??'';
  control.addEventListener('input',()=>{change(control.value);sync();});
  return field(label,control);
 };
 const minimumGrades=<?=json_encode(CourseManagement::PREREQUISITE_GRADES,JSON_THROW_ON_ERROR)?>;
 const minimumGradeField=rule=>{
  const select=document.createElement('select');
  select.append(new Option('No minimum grade',''),...minimumGrades.map(grade=>new Option(grade,grade)));
  const current=rule.minimumGrade??'';
  if(current!==''&&!minimumGrades.includes(current)){
   const recorded=new Option('Recorded grade requires review','review',false,true);
   recorded.disabled=true;
   select.append(recorded);
  }else{
   select.value=current;
  }
  select.addEventListener('change',()=>{
   if(select.value==='')delete rule.minimumGrade;
   else if(minimumGrades.includes(select.value))rule.minimumGrade=select.value;
   sync();
  });
  return field('Minimum Grade (optional)',select);
 };
 const types={'review-required':'Needs Academic Review','no-course-prerequisites':'Reviewed: No Prerequisites','course':'Completed Course','and':'All Requirements','or':'Any Requirement','completed-or-concurrent-condition':'Completed or Concurrent','corequisite-condition':'Corequisite'};
 const isGroup=type=>type==='and'||type==='or';
 const isEmpty=type=>type==='no-course-prerequisites'||type==='review-required';
 const newCourse=()=>({type:'course',courseCode:'',catalogVersion:state.catalog});
 const addPrerequisite=(rule,replace)=>{
  const button=document.createElement('button');
  button.type='button';button.textContent='Add Prerequisite';
  button.disabled=isGroup(rule.type)&&rule.rules.length>=20;
  button.addEventListener('click',()=>{
   const course=newCourse();
   if(isGroup(rule.type))rule.rules.push(course);
   else replace(isEmpty(rule.type)?course:{type:'and',rules:[rule,course]});
   render(course);sync();
  });
  return button;
 };
 const node=(rule,replace,focusRule)=>{
  const box=document.createElement('fieldset'),legend=document.createElement('legend');legend.textContent='Requirement';box.append(legend);
  const l=document.createElement('label'),sel=document.createElement('select');sel.id='rule_'+(++seq);l.htmlFor=sel.id;l.textContent='Condition';box.append(l,sel);
  if(!types[rule.type]){const p=document.createElement('p');p.textContent='This imported academic rule is preserved. Replacing it requires a supported, reviewed definition.';box.append(p);}
  for(const [v,t] of Object.entries(types)){const o=document.createElement('option');o.value=v;o.textContent=t;o.selected=v===rule.type;sel.append(o);}
  sel.addEventListener('change',()=>{
   const type=sel.value;
   let next={type};
   if(type==='course')next=newCourse();
   if(isGroup(type)){
    const first=Object.hasOwn(types,rule.type)&&!isEmpty(rule.type)?rule:newCourse();
    next.rules=isGroup(rule.type)?rule.rules:[first,newCourse()];
   }
   if(type==='completed-or-concurrent-condition'||type==='corequisite-condition')next.rule=newCourse();
   if(type==='no-course-prerequisites')next.sourceExplicitlyStatesNone=true;
   replace(next);render();sync();
  });
  if(rule.type==='course'){
   const code=input('Prerequisite Course Code',rule.courseCode,v=>rule.courseCode=v);
   if(rule===focusRule)code.querySelector('input').dataset.focusPrerequisite='';
   box.append(code,input('Prerequisite Catalog Version',rule.catalogVersion,v=>rule.catalogVersion=v),minimumGradeField(rule));
  }
  if(isGroup(rule.type)){
   rule.rules.forEach((child,index)=>{
    box.append(node(child,v=>rule.rules[index]=v,focusRule));
    const remove=document.createElement('button');
    remove.type='button';remove.textContent='Remove Requirement';
    remove.addEventListener('click',()=>{
     rule.rules.splice(index,1);
     if(rule.rules.length===1)replace(rule.rules[0]);
     render();sync();
    });
    box.append(remove);
   });
   box.append(addPrerequisite(rule,replace));
  }
  if(rule.rule)box.append(node(rule.rule,v=>rule.rule=v,focusRule));
  return box;
 };
 const render=focusRule=>{
  const replace=rule=>state.rule=rule;
  root.replaceChildren(node(state.rule,replace,focusRule));
  if(Object.hasOwn(types,state.rule.type)&&!isGroup(state.rule.type))root.append(addPrerequisite(state.rule,replace));
  if(focusRule)root.querySelector('[data-focus-prerequisite]')?.focus();
 };
 if(root.dataset.simplePrerequisites!=='true'&&root.dataset.legacyReadonly!=='true')render();
 root.addEventListener('course-prerequisites-change',event=>{state.rule=event.detail;sync();});
 document.querySelectorAll('[data-field]').forEach(i=>i.addEventListener('input',()=>{state[i.dataset.field]=['credits','department','effectiveSemester'].includes(i.dataset.field)?Number(i.value):i.value;sync();}));
 document.querySelectorAll('[data-source]').forEach(i=>i.addEventListener('input',()=>{state.source[i.dataset.source]=i.value;sync();}));
 if(root.dataset.simplePrerequisites!=='true')document.querySelectorAll('[data-course-action]').forEach(i=>i.disabled=false);sync();
})();
</script>
<?php if($directCreate):?><script src="<?=e(app_url('assets/js/course-create-prerequisites.js').'?v='.filemtime(__DIR__.'/../assets/js/course-create-prerequisites.js'))?>" defer></script><?php endif;?>
<?php endif; ?>
<?php $historyID=$draft['draft_ID']??($legacyEditor?(new LegacyCourseBaseline($pdo))->state($value['base'])['receipt']:null);if($historyID):$history=$pdo->prepare('SELECT revision,actor_ID,action,recorded_At FROM NB_CourseDraftRevision WHERE draft_ID=? ORDER BY revision');$history->execute([$historyID]);?><h2>Revision History</h2><div class="course-history-scroll" role="region" aria-label="Course revision history" tabindex="0"><table><caption>Course draft and publication history</caption><thead><tr><th scope="col">Revision</th><th scope="col">Admin ID</th><th scope="col">Action</th><th scope="col">Recorded (database time)</th></tr></thead><tbody><?php foreach($history as$r):?><tr><?php foreach($r as$cell):?><td><?=e($cell)?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div><?php endif;?>
</section>
<?php page_end(); ?>
