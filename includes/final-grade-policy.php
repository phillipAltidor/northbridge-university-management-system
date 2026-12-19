<?php
declare(strict_types=1);
require_once __DIR__.'/academic/course-versions.php';

/** Final grade entry and verification of immutable releases under either policy revision. */
final class FinalGradePolicy
{
    public const REVISION='NB-final-grade-entry-2026-11-24';
    public const WINDOWED_REVISION='NB-final-grade-window-2026-11-30';
    public static function definition(): array
    {
        $p=json_decode(file_get_contents(__DIR__.'/../config/final-grade-policy.json'),true,512,JSON_THROW_ON_ERROR);
        if(($p['revision']??null)!==self::REVISION||($p['approved']??null)!==true||($p['authority']??null)!=='northbridge-project-owner-decision'||($p['dateRestriction']??null)!=='none'||($p['firstEntryOnly']??null)!==true||($p['academicCompletion']??null)!=='separate-approved-semester-completion')throw new DomainException('The approved final-entry project policy requires review.');
        return $p;
    }
    private static function windowedDefinition(): array
    {
        return array_replace(self::definition(),[
            'version'=>2,
            'revision'=>self::WINDOWED_REVISION,
            'source'=>'System Manual use case 48 and November 30 presentation feedback',
            'dateRestriction'=>'reviewed-section-window',
        ]);
    }

    public static function gate(PDO $pdo,array $section,string $term,array $roster,?DateTimeImmutable $now=null): array
    {
        $denied=['allowed'=>false,'reason'=>'Approved academic course and assignment evidence requires review.','hash'=>null,'evidence'=>null];
        try{
            $policy=self::windowedDefinition();$graduate=$section['course_Type']==='Graduate';$expected=$graduate?'Graduate':'Undergraduate';
            if(!in_array($section['course_Type'],['Graduate','Undergraduate'],true)||!preg_match('/^(Spring|Fall) 20[0-9]{2}$/D',$term))return $denied;
            $database=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
            $manifest=json_decode(file_get_contents(__DIR__.'/../config/faculty-grading-windows.json'),true,512,JSON_THROW_ON_ERROR);
            $window=FacultyGradingWindow::evaluate($manifest,$section,$term,$now??academic_today(),$database);
            if(!$window['allowed'])return $window;
            $courses=[];
            if($graduate){
                require_once __DIR__.'/graduate/OfferingAuthorization.php';require_once __DIR__.'/section-management.php';
                $context=(new SectionManagement($pdo,(int)$section['faculty_ID']))->context((int)$section['CRN']);
                // Verify the published teaching approval. The grading transaction
                // already locks the section and does not execute a scheduling approval.
                Northbridge\Graduate\OfferingAuthorization::publishedSection($pdo,$context);
                $termId=Northbridge\Graduate\Repository::term($term);
            }
            foreach($roster as $student){
                if($student['student_Type']!==$expected)return $denied;
                if(!$graduate)continue;
                $sid=(int)$student['student_ID'];$identity=(new Northbridge\Graduate\Identity($pdo))->student($sid,$termId);
                if(!$identity||!in_array($identity['program']['degree_Level']??null,['Masters','PhD'],true))return $denied;
                $program=$identity['program']['program_Key'];$metadata=Northbridge\Graduate\OfferingAuthorization::metadata($pdo,$program);
                $matches=array_values(array_filter($metadata['courses'],static fn($c)=>$c['relational_Course_ID']===$section['course_ID']&&Northbridge\Graduate\CourseVersion::applies($c,$termId)));
                if(count($matches)!==1||$matches[0]['review_Status']!=='verified'||$matches[0]['degree_Level']!==$identity['program']['degree_Level'])return $denied;
                $course=$matches[0];$source=$metadata['sources'][$course['source_ID']]??null;
                if(!$source||$source['review_Status']!=='verified'||!in_array($source['authority'],['official','northbridge'],true))return $denied;
                $courses[(string)$sid]=['programKey'=>$program,'courseKey'=>$course['course_Key'],'courseVersionHash'=>Northbridge\Graduate\Identity::hash($course)];
            }
            $e=['kind'=>'northbridge-final-grade-entry','policy'=>$policy,'policyHash'=>Northbridge\Academic\CourseVersions::hash($policy),'targetDatabase'=>$database,'reviewed'=>true,'gradeKind'=>'final','CRN'=>(int)$section['CRN'],'semester_ID'=>(int)$section['semester_ID'],'course_ID'=>$section['course_ID'],'faculty_ID'=>(int)$section['faculty_ID'],'graduateCourses'=>$courses,
                'term'=>$term,'gradingWindow'=>$window['evidence']+['policyHash'=>$window['hash']]];
            return ['allowed'=>true,'reason'=>$window['reason'],'hash'=>Northbridge\Academic\CourseVersions::hash($e),'evidence'=>$e,'graduatePolicy'=>$graduate,'gradeValues'=>$graduate?FacultyGrades::GRADUATE_GRADES:FacultyGrades::GRADES];
        }catch(Throwable){return $denied;}
    }
    public static function proof(array $r,string $db,DateTimeImmutable $now,string $base): bool
    {
        try{
            require_once __DIR__.'/faculty-grades.php';
            $e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
            $windowed=($e['policy']['revision']??null)===self::WINDOWED_REVISION;
            $policy=$windowed?self::windowedDefinition():self::definition();
            if(($e['kind']??null)!=='northbridge-final-grade-entry'||($e['targetDatabase']??null)!==$db||($e['policyHash']??null)!==Northbridge\Academic\CourseVersions::hash($policy)||($e['policy']??null)!=$policy||Northbridge\Academic\CourseVersions::hash($e)!==$r['window_Hash']||$r['Grade']!==$base||$r['release_Kind']!=='immediate-final'||$r['student_Type']!==$r['course_Type']||!in_array($r['course_Type'],['Undergraduate','Graduate'],true))return false;
            foreach(['CRN','semester_ID','faculty_ID']as$key)if((int)($e[$key]??0)!==(int)$r[$key])return false;
            if(($e['course_ID']??null)!==$r['course_ID']||$r['course_ID']!==$r['history_Course']||$r['course_ID']!==$r['section_Course'])return false;
            foreach(['history_Semester','enrollment_Semester','section_Semester']as$key)if((int)$r[$key]!==(int)$r['semester_ID'])return false;
            $grades=$r['course_Type']==='Graduate'?FacultyGrades::GRADUATE_GRADES:FacultyGrades::GRADES;
            if(!in_array($base,$grades,true))return false;
            $dates=[];foreach(['submitted_At','released_At']as$key){$date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u',$r[$key],new DateTimeZone('UTC'));if(!$date||$date->format('Y-m-d H:i:s.u')!==$r[$key])return false;$dates[$key]=$date;}
            if($windowed){
                $manifest=['timezone'=>'America/New_York','gradeKind'=>'final','windows'=>[$e['gradingWindow']??null]];
                if(!FacultyGradingWindow::evaluate($manifest,$r,$e['term']??'',$dates['submitted_At'],$db)['allowed'])return false;
            }
            return $dates['released_At']>=$dates['submitted_At']&&$dates['released_At']<=$now;
        }catch(Throwable){return false;}
    }
    public static function graduateProof(PDO $pdo,array $r,int $sid,DateTimeImmutable $now): bool
    {
        try{
            require_once __DIR__.'/graduate/OfferingAuthorization.php';
            if((int)$r['student_ID']!==$sid||!self::proof($r,(string)$pdo->query('SELECT DATABASE()')->fetchColumn(),$now,$r['Grade']))return false;
            $e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);$scope=$e['graduateCourses'][(string)$sid]??null;if(!is_array($scope))return false;
            $metadata=Northbridge\Graduate\OfferingAuthorization::metadata($pdo,$scope['programKey']);$course=$metadata['courses'][$scope['courseKey']]??null;
            return $course&&$course['relational_Course_ID']===$r['course_ID']&&Northbridge\Graduate\Identity::hash($course)===$scope['courseVersionHash'];
        }catch(Throwable){return false;}
    }
    /** Derived projections only. Final submission never creates registrar term-completion evidence. */
    public static function reconcile(PDO $pdo,int $sid,array $section,string $term): void
    {
        if(!$pdo->inTransaction())throw new LogicException('Academic reconciliation belongs to the grade transaction.');
        if($section['course_Type']==='Graduate'){
            require_once __DIR__.'/graduate/Registrar.php';
            $projection=(new Northbridge\Graduate\Registrar($pdo,$sid))->progression(Northbridge\Graduate\Repository::term($term));
            if(($projection['status']??null)!=='calculated'||!in_array((int)$section['semester_ID'],$projection['completedSemesterIds']??[],true))return;
            $q=$pdo->prepare('SELECT graduate_Student_Type FROM Graduate_Student WHERE student_ID=?');$q->execute([$sid]);$type=$q->fetchColumn();
            if(!in_array($type,['Full-Time','Part-Time'],true))throw new DomainException('Graduate subtype requires review.');
            $table=$type==='Full-Time'?'Full_Time_Graduate':'Part_Time_Graduate';
            $pdo->prepare('UPDATE `'.$table.'` SET credits_Earned=? WHERE student_ID=?')->execute([$projection['careerTotals']['earnedCredits'],$sid]);
            return;
        }
        if(academic_semester_status($term)!=='Completed')return;
        require_once __DIR__.'/admin-grade-management.php';
        $totals=student_records_totals(student_records_transcript($pdo,$sid)['attempts']);
        if($totals['creditReview']||$totals['gradeReview'])return;
        $q=$pdo->prepare('SELECT undergraduate_student_Type FROM Undergraduate WHERE student_ID=?');$q->execute([$sid]);$type=$q->fetchColumn();
        if(!in_array($type,['Full-Time','Part-Time'],true))throw new DomainException('Undergraduate subtype requires review.');
        $table=$type==='Full-Time'?'Full_Time_Undergraduate':'Part_Time_Undergraduate';
        $pdo->prepare('UPDATE `'.$table.'` SET credits_Earned=? WHERE student_ID=?')->execute([$totals['earnedCredits'],$sid]);
        $pdo->prepare('UPDATE Student SET student_Year=? WHERE student_ID=?')->execute([AdminGradeManagement::year((float)$totals['earnedCredits']),$sid]);
    }
}

/** Only source-check reconstruction: current calculations still use every actual recorded attempt. */
function final_grade_base_facts(PDO $pdo,int $sid,array $facts): array
{
    require_once __DIR__.'/academic/grade-corrections.php';$remove=[];
    foreach(grade_release_rows($pdo,$sid)as$r){
        $e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
        if(($e['kind']??null)!=='northbridge-final-grade-entry')continue;
        if(!FinalGradePolicy::graduateProof($pdo,$r,$sid,academic_today()->setTimezone(new DateTimeZone('UTC'))))throw new DomainException('New final-entry evidence requires registrar review.');
        $remove[(int)$r['CRN']]=true;
    }
    $facts['history']=array_values(array_filter($facts['history'],static fn($h)=>!isset($remove[(int)$h['CRN']])));return $facts;
}
