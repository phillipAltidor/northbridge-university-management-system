<?php
declare(strict_types=1);
namespace Northbridge\Graduate;

require_once __DIR__.'/AcademicOperations.php';

/** Composes independent grading authority with the existing first-entry writer. */
final class GradingAuthorization
{
    public static function resolve(\PDO $pdo, array $section, string $term, array $roster, string $password, bool $lock): array
    {
        $deny = ['allowed'=>false, 'reason'=>'Graduate grading requires an exact reviewed section window and separate grading authority.', 'hash'=>null, 'evidence'=>null, 'graduatePolicy'=>true, 'gradeValues'=>\FacultyGrades::GRADUATE_GRADES];
        try {
            require_once __DIR__.'/../account/Access.php';
            $faculty=(int)$section['faculty_ID']; $termId=Repository::term($term);
            if (!$termId || !$roster || ($_SESSION['user_type']??null)!=='Faculty'
                || (int)($_SESSION['user_id']??0)!==$faculty
                || !is_string($_SESSION['auth_version']??null)
                || !hash_equals($_SESSION['auth_version'],hash('sha256',$password))
                || !\Northbridge\Account\Access::permitted($pdo,$faculty,$lock)) return $deny;
            $ids=array_map('intval',array_column($roster,'student_ID'));sort($ids,SORT_NUMERIC);
            $q=$pdo->prepare('SELECT * FROM Course_Section WHERE CRN=?'.($lock?' FOR SHARE':''));
            $q->execute([$section['CRN']]);$physical=$q->fetch(\PDO::FETCH_ASSOC);
            if (!$physical) return $deny;unset($physical['available_Seats']);
            $receipts=[];$common=null;$clock=null;$window=null;$synthetic=null;
            foreach ($roster as $student) {
                if ($student['student_Type']!=='Graduate') return $deny;
                $sid=(int)$student['student_ID'];$e=AcademicOperations::resolve($pdo,$sid,$termId,'grading');$p=$e['payload'];
                $s=$p['sections'][(string)$section['CRN']]??null;
                if (($p['facultyId']??null)!==$faculty || ($p['rosterStudentIds']??null)!==$ids
                    || !is_array($s) || ($s['sectionHash']??null)!==Identity::hash($physical)
                    || ($s['courseId']??null)!==$section['course_ID'] || ($s['semesterId']??null)!==(int)$section['semester_ID']) return $deny;
                $metadata=OfferingAuthorization::metadata($pdo,$p['programKey']);$course=null;
                foreach($metadata['courses'] as $c) if($c['relational_Course_ID']===$section['course_ID'] && CourseVersion::applies($c,$termId)) {
                    if($course!==null) return $deny;$course=$c;
                }
                $source=$course ? ($metadata['sources'][$course['source_ID']]??null) : null;
                if (!$course || $course['review_Status']!=='verified' || !$source || $source['review_Status']!=='verified'
                    || !in_array($source['authority'],['official','northbridge'],true)
                    || ($s['courseVersionHash']??null)!==Identity::hash($course)) return $deny;
                $qualification=$p['qualification']??null;$proof=$qualification['evidence']??null;
                $file=is_array($proof)?\evidence_artifact_path($proof['artifact']??null,$proof['sha256']??null):false;
                if (!is_array($qualification) || ($qualification['kind']??null)!=='graduate-course-grading-only'
                    || ($qualification['facultyId']??null)!==$faculty
                    || ($qualification['facultyFactsHash']??null)!==Identity::hash(OfferingAuthorization::facultyFacts($pdo,$faculty))
                    || ($qualification['courseVersionHash']??null)!==Identity::hash($course)
                    || ($qualification['term']??null)!==$termId || ($qualification['grading']??null)!==true
                    || ($qualification['supervision']??null)!==false || !$file
                    || str_starts_with($file,realpath(__DIR__.'/../..').'/')
                    || ($proof['sha256']??null)!==hash_file('sha256',$file)
                    || !in_array($proof['authority']??null,['verified-personnel-source','northbridge-project-fictional'],true)) return $deny;
                $isSynthetic=$e['approval']['synthetic'];
                if ($isSynthetic) {
                    $engineering=FixtureScope::engineering($pdo);$scope=$engineering??FixtureScope::integration147($pdo);
                    if(!$scope || !in_array($faculty,$scope['facultyIds']??[],true)
                        || !FixtureScope::student147($pdo,$sid,$metadata['version'])
                        || OfferingAuthorization::facultyFacts($pdo,$faculty)['faculty']['first_Name']!==($engineering['facultyFirstName']??'Synthetic147')) return $deny;
                    $raw=$p['syntheticClock']??null;
                    if(!is_string($raw)||!preg_match('/^20\d\d-\d\d-\d\dT\d\d:\d\d:\d\d(?:-04:00|-05:00)$/D',$raw)) return $deny;
                    $now=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$raw);
                    if(!$now||$now->setTimezone(new \DateTimeZone('America/New_York'))->format(DATE_ATOM)!==$raw) return $deny;
                } else {
                    if(($p['syntheticClock']??null)!==null) return $deny;
                    $now=new \DateTimeImmutable('now',new \DateTimeZone('America/New_York'));
                }
                $w=$p['window']??null;
                if(!is_array($w)||($w['synthetic']??null)!==$isSynthetic) return $deny;
                $checked=\FacultyGradingWindow::evaluate(['timezone'=>'America/New_York','gradeKind'=>'final','windows'=>[$w]],$section,$term,$now,(string)$pdo->query('SELECT DATABASE()')->fetchColumn(),$isSynthetic,false,$isSynthetic);
                if(!$checked['allowed']) return array_replace($deny,['reason'=>$checked['reason']]);
                $signature=Identity::hash([$w,$qualification,$p['syntheticClock'],$isSynthetic]);
                if($common!==null && $signature!==$common) return $deny;
                $common=$signature;$clock=$now;$window=$checked;$synthetic=$isSynthetic;
                $receipts[(string)$sid]=['packetHash'=>$e['packetHash'],'approvalHash'=>Identity::hash($e['approval']), 'payload'=>$p, 'approval'=>$e['approval']];
            }
            $evidence=['version'=>1,'kind'=>'graduate-final-grade-release-authority','targetDatabase'=>$pdo->query('SELECT DATABASE()')->fetchColumn(),'window'=>$window['evidence'],'authority'=>$receipts,'courseVersionHash'=>Identity::hash($course),'qualification'=>$qualification,'synthetic'=>$synthetic];
            return array_replace($deny,['allowed'=>true,'reason'=>$synthetic?'Isolated synthetic final-grading scenario. This does not authorize grading original students.':'First-time final grade submission is open under reviewed graduate authority.',
                'hash'=>Identity::hash($evidence),'evidence'=>$evidence,'syntheticOperationalGrading'=>$synthetic,
                'gradingClock'=>$synthetic?$clock->format(DATE_ATOM):null]);
        } catch (\Throwable) { return $deny; }
    }

    /** Immutable read proof; expiration of write authority never grants or withdraws academic credit. */
    public static function releaseValid(\PDO $pdo, array $r, int $sid, \DateTimeImmutable $instant): bool
    {
        try {
            $current=json_decode($r['evidence_JSON']??'null',true);
            if(($current['kind']??null)==='northbridge-final-grade-entry'){require_once __DIR__.'/../final-grade-policy.php';return \FinalGradePolicy::graduateProof($pdo,$r,$sid,$instant);}
            if(($r['student_Type']??null)!=='Graduate'||($r['course_Type']??null)!=='Graduate'
                ||(int)($r['student_ID']??0)!==$sid||($r['release_Kind']??null)!=='immediate-final'
                ||!is_string($r['receipt_ID']??null)||!preg_match('/^[a-f0-9]{32}$/D',$r['receipt_ID'])
                ||!in_array($r['Grade']??null,\FacultyGrades::GRADUATE_GRADES,true)
                ||$r['Grade']!==$r['enrollment_Grade']||$r['Grade']!==$r['history_Grade']
                ||$r['course_ID']!==$r['history_Course']||$r['course_ID']!==$r['section_Course'])return false;
            foreach(['enrollment_Semester','history_Semester','section_Semester']as$k)if((int)$r[$k]!== (int)$r['semester_ID'])return false;
            $e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);$db=$pdo->query('SELECT DATABASE()')->fetchColumn();
            if(!is_array($e)||Identity::hash($e)!==$r['window_Hash'])return false;
            $a=$e['authority'][(string)$sid]??null;
            if(!is_array($a))return false;
            if(!isset($a['payload'],$a['approval'])){
                // Compatibility with the first isolated147 receipt; exact independently pinned evidence only.
                if($db!=='northbridge_ow_rebuild_2026_147'||($e['synthetic']??null)!==true)return false;
                $reg=AcademicOperations::registry();$term=(int)($e['qualification']['term']??0);
                $a+=($reg['operations'][$sid.':'.$term.':grading']??[]);
            }
            $p=$a['payload']??null;$approval=$a['approval']??null;
            if(!is_array($p)||!is_array($approval)||Identity::hash($p)!==($a['packetHash']??null)
                ||Identity::hash($approval)!==($a['approvalHash']??null)
                ||($approval['packetHash']??null)!==Identity::hash($p)||($approval['status']??null)!=='approved'
                ||($approval['revoked']??null)!==false||($approval['targetDatabase']??null)!==$db
                ||($p['version']??null)!==1||($p['kind']??null)!=='graduate-academic-operation'
                ||($p['operation']??null)!=='grading'||($p['targetDatabase']??null)!==$db
                ||($p['studentId']??null)!==$sid||($p['facultyId']??null)!==(int)$r['faculty_ID']
                ||!is_bool($approval['synthetic']??null)||($e['synthetic']??null)!==$approval['synthetic'])return false;
            $scope=$p['sections'][(string)$r['CRN']]??null;
            if(($scope['courseId']??null)!==$r['course_ID']||($scope['semesterId']??null)!==(int)$r['semester_ID']
                ||($scope['courseVersionHash']??null)!==($e['courseVersionHash']??null))return false;
            $q=$pdo->prepare('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?');$q->execute([$p['programKey']]);$program=$q->fetch(\PDO::FETCH_ASSOC);
            if(!$program)return false;
            if($approval['synthetic']&&!FixtureScope::student147($pdo,$sid,$program))return false;
            $dates=[];foreach(['submitted_At','released_At']as$k){$date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u',$r[$k],new \DateTimeZone('UTC'));if(!$date||$date->format('Y-m-d H:i:s.u')!==$r[$k])return false;$dates[$k]=$date;}
            if($dates['released_At']<$dates['submitted_At'])return false;
            if($approval['synthetic']){
                $clock=new \DateTimeImmutable($p['syntheticClock']);
                if($clock->format('U.u')!==$dates['submitted_At']->format('U.u')||$clock<$dates['released_At'])return false;
            }else{
                if(($p['syntheticClock']??null)!==null||$dates['released_At']>$instant
                    ||strtotime($approval['approvedAt'])>$dates['submitted_At']->getTimestamp()
                    ||strtotime($approval['expiresAt'])<=$dates['submitted_At']->getTimestamp())return false;
            }
            $w=$p['window'];$windowHash=$w['policyHash']??null;unset($w['policyHash']);
            if($windowHash!==Identity::hash($w)||($w['reviewed']??null)!==true||($w['gradeKind']??null)!=='final'
                ||($w['CRN']??null)!==(int)$r['CRN']||($w['course_ID']??null)!==$r['course_ID']
                ||($w['semester_ID']??null)!==(int)$r['semester_ID']||($w['synthetic']??null)!==$approval['synthetic'])return false;
            $opens=new \DateTimeImmutable($w['opensAt']);$closes=new \DateTimeImmutable($w['closesAt']);
            return $opens->format(DATE_ATOM)===$w['examEnd']&&$closes->getTimestamp()-$opens->getTimestamp()===172800
                &&$dates['submitted_At']>=$opens&&$dates['submitted_At']<$closes;
        }catch(\Throwable){return false;}
    }
}
