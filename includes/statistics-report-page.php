<?php
require __DIR__.'/statistics-page.php';require_once __DIR__.'/statistics-reports.php';require_once __DIR__.'/statistics-report-view.php';statistics_readonly();$error='';$summary=null;$population=null;$available=[];$department=null;$course=null;
try{$get=statistics_get(['semester_id','department_id','course_id']);$service=new StatisticsReports($pdo);$available=$service->summaries();if($reportMode==='users')$population=$service->population();if(isset($get['semester_id'])&&$get['semester_id']!==''){$semester=StatisticsReports::id($get['semester_id']);$summary=$service->summary($semester);if(!$summary)throw new StatisticsDenied('An Admin has not published a reviewed summary for this exact semester.');if(isset($get['department_id'])&&$get['department_id']!=='')$department=StatisticsReports::id($get['department_id']);if(isset($get['course_id'])&&$get['course_id']!==''){if(!preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$get['course_id']))throw new StatisticsDenied('Choose an exact course identifier.');$course=$get['course_id'];}if($department!==null&&!in_array($department,array_map(fn($r)=>(int)$r['dept_ID'],$summary['payload']['departments']),true))throw new StatisticsDenied('Choose a department present in this published report.');if($course!==null&&!in_array($course,array_column($summary['payload']['courses'],'course_ID'),true))throw new StatisticsDenied('Choose a course present in this published report.');}elseif(($get['department_id']??'')!==''||($get['course_id']??'')!=='')throw new StatisticsDenied('Select a published semester before filtering.');}catch(Throwable$e){$summary=null;$error=statistics_error($e);}page_start($reportMode==='users'?'Anonymous User Data':'Admin-Provided Summaries','StatStaff',$reportMode==='users'?'statistics/users.php':'statistics/summaries.php');
?>
<?php if($error):?><p role="alert"><?=e($error)?></p><?php endif;?>
<?php if ($population !== null): ?>
<section aria-labelledby="statistics-current-totals">
  <h2 id="statistics-current-totals">Current student totals</h2>
  <dl>
    <dt>Undergraduate students</dt>
    <dd data-undergraduate-count><?= e(number_format($population['undergraduate'])) ?></dd>
    <dt>Graduate students</dt>
    <dd data-graduate-count><?= e(number_format($population['graduate'])) ?></dd>
  </dl>
</section>
<?php endif; ?>
<form method="get"><label for="published-semester">Published semester</label><select id="published-semester" name="semester_id"><option value="">Select Summary</option><?php foreach($available as$a):$t=$service->term((int)$a['semester_ID']);?><option value="<?=e($a['semester_ID'])?>"<?=(int)$a['semester_ID']===($semester??0)?' selected':''?>><?=e($t['semester_Name'].' · ID '.$a['semester_ID'])?></option><?php endforeach;?></select><label for="stats-department">Department (optional)</label><select id="stats-department" name="department_id"><option value="">All Departments</option><?php foreach($summary['payload']['departments']??[]as$d):?><option value="<?=e($d['dept_ID'])?>"<?=(int)$d['dept_ID']===($department??0)?' selected':''?>><?=e($d['dept_Name'])?></option><?php endforeach;?></select><label for="stats-course">Course (optional)</label><select id="stats-course" name="course_id"><option value="">All Courses</option><?php foreach($summary['payload']['courses']??[]as$c):?><option value="<?=e($c['course_ID'])?>"<?=$c['course_ID']===($course??null)?' selected':''?>><?=e($c['course_ID'].' · '.$c['course_Name'])?></option><?php endforeach;?></select><button>View Summary</button></form>
<?php if(!$available):?><p>No reviewed summary has been published by Admin.</p><?php endif;?>
<?php if ($summary):
  $published = DateTimeImmutable::createFromFormat('!Y-m-d', substr($summary['publishedAt'], 0, 10));
  $publishedPopulation = $summary['payload']['population'];
?>
<section data-statistics-summary aria-labelledby="statistics-published-summary">
  <h2 id="statistics-published-summary"><?= e($summary['payload']['semester']['semester_Name']) ?> · ID <?= e($semester) ?></h2>
  <?php if ($published): ?>
    <p>Published <time datetime="<?= e($published->format('Y-m-d')) ?>"><?= e($published->format('M j, Y')) ?></time></p>
  <?php else: ?>
    <p>Published <?= e($summary['publishedAt']) ?></p>
  <?php endif; ?>
  <h3>Student totals at publication</h3>
  <dl>
    <dt>Undergraduate students</dt>
    <dd data-published-undergraduate-count><?= e(number_format($publishedPopulation['undergraduate'])) ?></dd>
    <dt>Graduate students</dt>
    <dd data-published-graduate-count><?= e(number_format($publishedPopulation['graduate'])) ?></dd>
  </dl>
  <?php statistics_render_grades($summary['payload'], $department, $course); ?>
</section>
<?php endif; page_end(); ?>
