<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Repository.php';
require_once __DIR__.'/ProjectPolicy.php';
require_once __DIR__.'/Registrar.php';
/** Read-only projection. No permission, status, grade or assignment writer. */
final class Progression  {
    private \DateTimeImmutable $now;
    private ?array $reviewedCalculation=null;
    public function __construct(private \PDO $pdo,?\DateTimeImmutable $now=null)  {
        $this->now=($now??new \DateTimeImmutable('now'))->setTimezone(new \DateTimeZone('America/New_York'));
    }
    private function empty(string $reason,array $facts=[]):array  {
        return ['status'=>'review-required','reviewReasons'=>[$reason],'recordedFacts'=>$facts,'careerTotals'=>null,'degreeTotals'=>null,'audit'=>null,'standing'=>['status'=>'review-required','automaticDismissal'=>false,'automaticDrop'=>false],'progression'=>['status'=>'review-required'],'academicRequirementsComplete'=>false,'formalClearance'=>'review-required','graduationReady'=>false,'permissions'=>['admission'=>false,'registration'=>false,'grading'=>false,'assignment'=>false,'graduation'=>false],'mutations'=>[],'policyAuthority'=>'northbridge-project','policyRevision'=>ProjectPolicy::VERSION];
    }
    public function forStudent(int $student,int $term):array  {
        $facts=[];
        $owned=false;
        try  {
            if(!$this->pdo->inTransaction())  {
                $this->pdo->exec('SET TRANSACTION READ ONLY');
                $this->pdo->beginTransaction();
                $owned=true;
            }
            if($student<1||$term<1)throw new \DomainException('Exact Student and term identities require review.');
            $q=$this->pdo->prepare("SELECT s.*,g.Program,g.dept_ID,g.graduate_Student_Type FROM Student s JOIN Graduate_Student g USING(student_ID) JOIN User u ON u.user_ID=s.student_ID WHERE s.student_ID=? AND s.student_Type='Graduate' AND u.user_Type='Student'");
            $q->execute([$student]);
            $facts['student']=$q->fetch();
            if(!$facts['student'])return$this->empty('This evaluator requires an exact graduate identity.');
            $q=$this->pdo->prepare('SELECT h.CRN,h.course_ID,h.semester_ID,h.Grade,c.course_Credits FROM Student_History h JOIN Course c ON c.course_ID=h.course_ID WHERE h.student_ID=? ORDER BY h.semester_ID,h.CRN');
            $q->execute([$student]);
            $facts['history']=CreditRecording::attempts($this->pdo,$q->fetchAll(),$student);
            $q=$this->pdo->prepare('SELECT e.CRN,e.semester_ID,e.Grade,cs.course_ID,c.course_Credits FROM Enrollment e JOIN Course_Section cs ON cs.CRN=e.CRN JOIN Course c ON c.course_ID=cs.course_ID WHERE e.student_ID=? ORDER BY e.semester_ID,e.CRN');
            $q->execute([$student]);
            $facts['enrollments']=CreditRecording::enrollments($this->pdo,$q->fetchAll(),$student);
            $context=(new Repository($this->pdo))->context($student,$term);
            if($context['status']!=='configured')return$this->empty($context['reason'],$facts);
            if(is_array($context['operationPermissions']??null)&&!$context['operationPermissions']['progression'])return$this->empty('Separate graduate progression permission is required.',$facts);
            // A source-bound context receipt supplies mappings, career scope and exact term evidence.
            // It is never manufactured by reading legacy Major labels or by enabling a project policy.
            $registry=$this->approvalRegistry();
            $active=$registry['activeContexts'][(int)$context['assignment']['assignment_ID'].':'.$term]??null;
            if(!is_string($active)||!preg_match('/^[a-f0-9]{64}$/D',$active))return$this->empty('An exact active progression review packet is required.',$facts);
            $q=$this->pdo->prepare("SELECT * FROM NB_GraduateMilestoneEvidence WHERE assignment_ID=? AND milestone_Code='progression-context-v1' AND approval_Status='approved' AND JSON_UNQUOTE(JSON_EXTRACT(evidence_JSON,'$.contextHash'))=?");
            $q->execute([$context['assignment']['assignment_ID'],$active]);
            $rows=$q->fetchAll();
            if(count($rows)!==1)return$this->empty('Approved progression context and career/term evidence require review.',$facts);
            $e=json_decode($rows[0]['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
            $c=$e['context']??null;
            $liveInputs=is_array($c)&&($c['contextVersion']??1)===2&&($context['requirements']['progressionContextVersion']??null)===2;
            require_once __DIR__.'/../academic/grade-corrections.php';
            $validationFacts=$facts;
            if(($e['historyHash']??null)!==Identity::hash($facts['history'])){$validationFacts=\grade_correction_base_facts($this->pdo,$student,$facts);if(($e['historyHash']??null)!==Identity::hash($validationFacts['history'])){require_once __DIR__.'/../final-grade-policy.php';$validationFacts=\final_grade_base_facts($this->pdo,$student,$validationFacts);}}
            $factsValid=$liveInputs?($e['academicFactsHash']??null)===Identity::hash(['student'=>$validationFacts['student'],'history'=>$validationFacts['history']]):($e['factsHash']??null)===Identity::hash($validationFacts);
            if(!is_array($c)||!Evidence::approved($rows[0],$e,$context['program']['program_Key'],$this->now)||($e['studentId']??null)!==$student||($e['assignmentId']??null)!==(int)$context['assignment']['assignment_ID']||($e['policyHash']??null)!==Identity::hash($context['policy'])||($e['historyHash']??null)!==Identity::hash($validationFacts['history'])||!$factsValid||($e['contextHash']??null)!==Identity::hash($c)||($e['revoked']??null)!==false)return$this->empty('Progression receipt is stale, contradictory or outside its approved scope.',$facts);
            if(($c['studentId']??null)!==$student||($c['assignmentId']??null)!==(int)$context['assignment']['assignment_ID']||($c['programKey']??null)!==$context['program']['program_Key']||($c['degreeLevel']??null)!==$context['program']['degree_Level']||($c['policyHash']??null)!==Identity::hash($context['policy'])||($c['asOfTerm']??null)!==$term||($c['projectPolicyRevision']??null)!==ProjectPolicy::VERSION)throw new \DomainException('The exact programme, policy, assignment and term must agree.');
            if(($c['programVersionHash']??null)!==Identity::hash($context['program'])||Identity::hash($c['requirements']??null)!==Identity::hash($context['requirements']))throw new \DomainException('Published programme requirements differ from the approved context.');
            foreach($c['attempts']as$a) {
                $key=$a['degreeCourseKey']??null;
                if(is_string($key)) {
                    $published=$context['courses'][$key]??null;
                    $definition=$c['courses'][$key]??null;
                    if(!$published||!$definition||$definition['physicalCourseId']!==$published['relational_Course_ID']||Policy::creditUnits($definition['credits'])!==Policy::creditUnits($published['credits']))throw new \DomainException('Published physical degree-course identity differs.');
                }
            }
            $expectedPolicy=ProjectPolicy::calculation($c['degreeLevel'],isset($c['minimumCoursePoints'])?(float)$c['minimumCoursePoints']:null);
            $repeatRules=array_filter(Policy::courseCreditRules($context['requirements']['courseCreditRules']??[]),static fn($rule)=>$rule['repeatable']);
            if($repeatRules||array_key_exists('repeatableCourses',$context['policy']))$expectedPolicy['repeatableCourses']=$repeatRules;
            if($context['policy']!=$expectedPolicy)throw new \DomainException('Programme policy differs from this approved project evaluator.');
            if(($c['contextVersion']??1)!==($context['requirements']['progressionContextVersion']??1))throw new \DomainException('Progression context version differs.');
            if($liveInputs)foreach($context['courses']as$key=>$published){if(($c['courses'][$key]['versionHash']??null)!==Identity::hash($published))throw new \DomainException('Published graduate course version/rules differ.');}
            $this->validateApprovalRegistry($c,$rows[0]);
            if($liveInputs)$c=$this->recordedOperationalInputs($c,$facts);
            $this->validateRecordedContext($c,$validationFacts);
            $states=\grade_correction_states($this->pdo,$student);foreach($c['attempts']as&$attempt){$state=$states[$attempt['crn']]??null;if($state){if($state['state']!=='corrected')throw new \DomainException('Correction evidence requires review.');$attempt['grade']=$state['grade'];}}unset($attempt);
            $engineeringScope=FixtureScope::journey135($this->pdo,$student,$context['program']);
            if($engineeringScope!==null)$engineeringScope['validatedContextHash']=Identity::hash($c);
            $doctoralAuthority=false;
            if(is_array($context['operationPermissions']??null)&&$context['program']['degree_Level']==='PhD'){
                $permit=AcademicOperations::resolve($this->pdo,$student,$term,'progression');
                $doctoralAuthority=($permit['payload']['doctoralProgression']??null)===true&&($permit['payload']['doctoralRequirementsHash']??null)===Identity::hash($context['requirements']);
            }
            $out=$this->calculate($c,false,$engineeringScope,$doctoralAuthority);
            $this->reviewedCalculation=compact('c','engineeringScope','doctoralAuthority');
            if(is_array($context['operationPermissions']??null)){
                $permit=AcademicOperations::resolve($this->pdo,$student,$term,'progression');
                $out['operationPermissions']=$context['operationPermissions'];
                if($permit['approval']['synthetic']){$out['syntheticOperationalPreview']=true;$out['realProgressionEligible']=false;}
            }
            if($this->pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_1401'&&$engineeringScope!==null){$out['syntheticOperationalPreview']=true;$out['academicActivationAllowed']=false;$out['realProgressionEligible']=false;$out['audit']['graduationReady']=false;}
            $out['recordedFacts']=$facts;
            return$out;
        }
        catch(\Throwable $e)  {
            return$this->empty('Graduate progression evidence is missing or contradictory; registrar review is required.',$facts);
        }
        finally  {
            if($owned&&$this->pdo->inTransaction())$this->pdo->rollBack();
        }
    }
    /** Reuse a fully verified context; never creates term completion or changes attempt finality. */
    public function correctionProjection(int $student,int $term,int $crn,string $grade,bool $requireCompleted=false):array
    {
        $this->reviewedCalculation=null;$before=$this->forStudent($student,$term);
        if(($before['status']??null)!=='calculated'||!$this->reviewedCalculation||!array_key_exists($grade,ProjectPolicy::definition()['gradePoints']))throw new \DomainException('Approved graduate progression context is required before correction.');
        $v=$this->reviewedCalculation;$c=$v['c'];$matches=0;
        foreach($c['attempts']as&$a)if(($a['crn']??null)===$crn){$matches++;if($requireCompleted&&($a['status']!=='completed'||in_array($a['attemptId'],$before['maskedAttemptIds']??[],true)))throw new \DomainException('Approved registrar term-completion evidence is required.');if(($a['final']??null)!==true||!in_array($a['status'],['completed','released-current'],true))throw new \DomainException('Only a recorded final graduate letter grade may be corrected.');$a['grade']=$grade;}unset($a);
        if($matches!==1)throw new \DomainException('The exact graduate attempt requires review.');
        return$this->calculate($c,false,$v['engineeringScope'],$v['doctoralAuthority']);
    }
    public function synthetic(array $c):array  {
        if(getenv('NORTHBRIDGE_PROGRESSION_TEST_FIXTURES')!=='1'||$this->pdo->query('SELECT DATABASE()')->fetchColumn()!=='northbridge_ow_rebuild_2026_116'||!str_starts_with($c['programKey']??'','synthetic116:'))throw new \DomainException('Synthetic progression is restricted to the explicit isolated116 test gate.');
        try  {
            $r=$this->calculate($c,true);
            $r['syntheticPolicyExample']=true;
            return$r;
        }
        catch(\Throwable $e)  {
            return$this->empty('Synthetic evidence rejected: '.$e->getMessage(),['attempts'=>$c['attempts']??[]]);
        }
    }
    private function proof(mixed $p,string $type,array $c,array $extra=[]):bool  {
        if(!is_array($p))return false;
        $e=$p['evidence']??[];
        if(!Evidence::approved($p,$e,$c['programKey'],$this->now)||($e['studentId']??null)!==$c['studentId']||($e['assignmentId']??null)!==$c['assignmentId']||($e['policyHash']??null)!==$c['policyHash']||($e['type']??null)!==$type||($e['revoked']??null)!==false||!preg_match('/^[a-f0-9]{64}$/D',$e['sourceHash']??'')||trim($e['sourceId']??'')==='')return false;
        try  {
            if(new \DateTimeImmutable($e['approvedAt'])>$this->now)return false;
        }
        catch(\Throwable)  {
            return false;
        }
        $source=$c['sources'][$e['sourceId']]??null;
        if(!is_array($source)||($source['reviewed']??null)!==true||($source['revoked']??null)!==false||($source['sha256']??null)!==$e['sourceHash'])return false;
        foreach($extra as$k=>$v)if(($e[$k]??null)!==$v)return false;
        return true;
    }
    private function calculate(array $c,bool $synthetic,?array $engineeringScope=null,bool $doctoralAuthority=false):array  {
        foreach(['studentId','assignmentId','asOfTerm']as$k)if(!is_int($c[$k]??null)||$c[$k]<1)throw new \DomainException('Exact numeric identities required.');
        if(!is_string($c['programKey']??null)||!is_string($c['policyHash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$c['policyHash'])||($c['projectPolicyRevision']??null)!==ProjectPolicy::VERSION)throw new \DomainException('Exact policy/version identity required.');
        if(($c['projectPolicyHash']??null)!==Identity::hash(ProjectPolicy::definition()))throw new \DomainException('Project policy revision is stale.');
        $degree=$c['degreeLevel']??'';
        $override=$c['minimumCoursePoints']??null;if($override!==null&&!$this->proof($c['approvals']['programMinimum']??null,'program-grade-minimum',$c,['minimumPoints'=>$override]))throw new \DomainException('Programme minimum grade override requires review.');
        $policy=ProjectPolicy::calculation($degree,$override===null?null:(float)$override);
        $r=$this->empty('Academic evidence requires review.',['attempts'=>$c['attempts']??[]]);
        $review=[];
        $masked=[];
        foreach(['catalog','assignment','policy','career']as$type)if(!$this->proof($c['approvals'][$type]??null,$type,$c))return$this->empty('Approved '.$type.' evidence requires review.',$r['recordedFacts']);
        $requirements=$c['requirements']??null;
        if(!is_array($requirements)||!isset($requirements['credits'],$requirements['required'],$requirements['electives'])||!is_array($c['courses']??null)||!is_array($c['terms']??null)||!is_array($c['attempts']??null))throw new \DomainException('Reviewed programme, course and term definitions required.');
        $creditRules=Policy::courseCreditRules($requirements['courseCreditRules']??[]);
        if(array_diff(array_keys($creditRules),array_keys($c['courses'])))throw new \DomainException('Credit rules need exact approved programme course identities.');
        $policy['repeatableCourses']=array_filter($creditRules,static fn($rule)=>$rule['repeatable']);
        $residentOnly=array_merge($requirements['clinicalCourseKeys']??[],$requirements['residentOnlyCourseKeys']??[],isset($requirements['capstone']['courseKey'])?[$requirements['capstone']['courseKey']]:[]);
        $requiredUnits=Policy::creditUnits($requirements['credits']);
        if($requiredUnits<1)throw new \DomainException('A degree requires positive credits.');
        $courseKeys=array_keys($c['courses']);
        $needed=$requirements['required'];
        foreach($requirements['electives']as$pool)$needed=array_merge($needed,$pool['courses']??[]);
        foreach($requirements['researchRequirements']??[]as$group)$needed=array_merge($needed,$group['courses']??[]);
        if(array_diff($needed,$courseKeys))throw new \DomainException('Requirement/course identities differ.');
        $terms=[];
        $termIdentities=[];
        foreach($c['terms']as$id=>$t)  {
            if(!ctype_digit((string)$id)||(int)$id<1||!is_array($t)||!is_int($t['graduateTerm']??null)||Repository::term($t['name']??'')!==($t['graduateTerm']??null))throw new \DomainException('Exact physical semester and graduate term must agree.');
            $end=\DateTimeImmutable::createFromFormat('!Y-m-d',$t['endDate']??'',new \DateTimeZone('America/New_York'));
            if(!$end||$end->format('Y-m-d')!==$t['endDate'])throw new \DomainException('Approved term end date missing.');
            $complete=false;
            if(isset($termIdentities[$t['graduateTerm']]))throw new \DomainException('Ambiguous physical semester applicability.');
            $termIdentities[$t['graduateTerm']]=(int)$id;
            if($t['graduateTerm']<=$c['asOfTerm']&&$this->now>$end->setTime(23,59,59))  {
                $proof=$t['completion']??null;
                $complete=$this->proof($proof,'term-completion',$c,['semesterId'=>(int)$id,'graduateTerm'=>$t['graduateTerm'],'endDate'=>$t['endDate']]);
                if($complete)  {
                    try  {
                        $completed=new \DateTimeImmutable($proof['evidence']['completedAt']??'invalid');
                        $complete=$completed>$end->setTime(23,59,59)&&$completed<=$this->now;
                    }
                    catch(\Throwable)  {
                        $complete=false;
                    }
                }
                if(!$complete)$review[]='Term '.$id.' lacks approved registrar completion evidence.';
            }
            $terms[$id]=array_replace($t,['complete'=>$complete]);
        }
        $final=[];
        $degreeFinal=[];
        $all=[];
        $degreeAll=[];
        $seen=[];
        $transferred=0;
        $degreeOwners=[];
        $attemptCounts=[];
        $failedCounts=[];
        foreach($c['attempts']as$a)  {
            if(!is_string($a['attemptId']??null)||isset($seen[$a['attemptId']])||($a['studentId']??null)!==$c['studentId'])throw new \DomainException('Duplicate or cross-Student attempt identity.');
            $seen[$a['attemptId']]=true;
            $key=$a['courseKey']??null;
            $def=$c['courses'][$key]??null;
            if(!$def||($a['originalCourseId']??null)!==($def['physicalCourseId']??null)||($def['reviewed']??null)!==true||($def['degreeLevel']??null)!==$degree)throw new \DomainException('Physical course and approved graduate-career scope differ.');
            if(!is_int($a['order']??null)||!is_int($a['semesterId']??null)||!isset($terms[$a['semesterId']])||!is_bool($a['resident']??null)||!is_bool($a['final']??null))throw new \DomainException('Exact attempt order/term/residency/finality required.');
            if(!is_string($a['status']??null)||!in_array($a['status'],['completed','released-current','in-progress','future'],true))throw new \DomainException('Attempt completion state requires review.');
            $t=$terms[$a['semesterId']];
            if($t['complete']&&$a['status']!=='completed')$review[]='Completed-term attempt finality requires review.';
            if(!$t['complete']||$a['status']!=='completed')  {
                $masked[]=$a['attemptId'];
                continue;
            }
            $units=Policy::creditUnits($a['credits']??null);
            $creditRule=$creditRules[$key]??null;
            if($creditRule!==null&&($units<Policy::creditUnits($creditRule['minimum'])||$units>Policy::creditUnits($creditRule['maximum'])))throw new \DomainException('Original attempt credits exceed exact programme range.');
            if($units===0&&Policy::creditUnits($def['credits']??null)!==0&&($creditRule===null||Policy::creditUnits($creditRule['minimum'])!==0))throw new \DomainException('Zero-credit completion requires an exact approved course definition.');
            $grade=$a['grade']??null;
            if(!isset($policy['grades'][$grade]))  {
                $review[]='Unknown graduate grade requires review.';
                continue;
            }
            $rule=$policy['grades'][$grade];
            $min=$def['minimumPoints']??$policy['minimumCoursePoints'];
            if(!is_numeric($min)||$min<=0||$min>4)throw new \DomainException('Programme minimum requires review.');
            $a['minimumPoints']=(float)$min;
            if(isset($def['minimumPoints'])&&!$this->proof($def['minimumApproval']??null,'minimum-grade',$c,['courseKey'=>$key,'minimumPoints'=>$def['minimumPoints']]))throw new \DomainException('Programme grade override lacks exact approval.');
            if(!$a['final']&&!in_array($grade,['I','NR','W'],true))  {
                $review[]='Unfinalized completed-term grade requires review.';
                continue;
            }
            if($grade!=='TC'&&!$a['resident'])  {
                $review[]='Nonresident credit requires exact transfer approval.';
                continue;
            }
            if(in_array($grade,['CR','NC'],true)&&(!in_array($grade,$def['allowedSpecialGrades']??[],true)||!$this->proof($a['specialApproval']??null,'special-grade',$c,['attemptId'=>$a['attemptId'],'grade'=>$grade,'courseKey'=>$key])))  {
                $review[]='CR/NC course designation and source approval require review.';
                continue;
            }
            if($grade==='CR')  {
                $code=$def['requiredMilestone']??null;
                $matches=array_filter($c['milestones']??[],fn($m)=>($m['code']??null)===$code&&$this->milestone($m,$c));
                if(!is_string($code)||$code===''||count($matches)!==1)  {
                    $review[]='CR completion milestone requires review.';
                    continue;
                }
            }
            if($grade==='TC')  {
                $p=$a['transferApproval']??null;
                $e=$p['evidence']??[];
                $valid=$this->proof($p,'transfer',$c,['attemptId'=>$a['attemptId'],'courseKey'=>$key,'sourceCourseId'=>$a['originalCourseId'],'originalCredits'=>$a['credits']]);
                $pts=ProjectPolicy::definition()['gradePoints'][$e['sourceGrade']??'']??null;
                try  {
                    $admission=\DateTimeImmutable::createFromFormat('!Y-m-d',$e['admissionDate']??'');
                    $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$e['sourceCompletionDate']??'');
                    $valid=$valid&&$admission&&$date&&$admission->format('Y-m-d')===$e['admissionDate']&&$date->format('Y-m-d')===$e['sourceCompletionDate']&&$date<=$admission&&$date>=$admission->modify('-5 years');
                }
                catch(\Throwable)  {
                    $valid=false;
                }
                if(!$valid||$pts===null||$pts<3||$a['resident']||in_array($key,$residentOnly,true))  {
                    $review[]='Transfer grade, age, equivalency or resident-only requirement needs review.';
                    continue;
                }
            }
            if(in_array($grade,['I','NR'],true))$review[]='Unresolved '.$grade.' requires review.';
            $all[]=$a;
            $mapped=$a['degreeCourseKey']??null;
            if($mapped===null)$review[]='Degree applicability of a career attempt requires review.';
            if($mapped===false)  {
                if(!$this->proof($a['mappingApproval']??null,'degree-exclusion',$c,['attemptId'=>$a['attemptId'],'sourceCourseId'=>$a['originalCourseId']]))$review[]='Degree exclusion requires review.';
                $mapped=null;
            }
            if($mapped!==null&&$grade==='TC'&&in_array($mapped,$residentOnly,true)){$review[]='Resident-only degree coursework cannot accept transfer credit.';$mapped=null;}
            if($mapped!==null)  {
                if(!isset($c['courses'][$mapped])||!$this->proof($a['mappingApproval']??null,'degree-mapping',$c,['attemptId'=>$a['attemptId'],'sourceCourseId'=>$a['originalCourseId'],'targetCourseKey'=>$mapped]))  {
                    $review[]='Exact degree-course mapping requires review.';
                    $mapped=null;
                }
                else  {
                    $other=$degreeOwners[$mapped]??$key;
                    if($other!==$key)throw new \DomainException('Ambiguous physical-course degree allocation.');
                    $degreeOwners[$mapped]=$key;
                    $a['degreeCourseKey']=$mapped;
                    $a['appliedCredits']=min((float)$a['credits'],(float)($creditRules[$mapped]['maximum']??$c['courses'][$mapped]['credits']));
                    $degreeAll[]=$a;
                }
            }
            if(!$a['final']||in_array($grade,['I','W','NR'],true))continue;
            $final[]=$a;
            if($mapped!==null)$degreeFinal[]=$a;
            if(isset(ProjectPolicy::definition()['gradePoints'][$grade]))  {
                if(!isset($policy['repeatableCourses'][$key]))$attemptCounts[$key]=($attemptCounts[$key]??0)+1;
                if(ProjectPolicy::definition()['gradePoints'][$grade]<$a['minimumPoints'])$failedCounts[$key]=($failedCounts[$key]??0)+1;
            }
        }
        // Order must be unambiguous even where special grades do not supply quality points.
        foreach($all as$i=>$a)foreach(array_slice($all,0,$i)as$b)if($a['courseKey']===$b['courseKey']&&$a['order']===$b['order'])throw new \DomainException('Ambiguous repeat order.');
        else if($a['courseKey']===$b['courseKey']&&(($a['order']<=>$b['order'])!==($terms[$a['semesterId']]['graduateTerm']<=>$terms[$b['semesterId']]['graduateTerm'])))throw new \DomainException('Repeat order contradicts exact term chronology.');
        $career=$this->totals($all,$final,$policy);
        $degreeRows=array_map(function($a)  {
            $a['courseKey']=$a['degreeCourseKey']; return$a;
        }
        ,$degreeFinal);
        $degreeAllRows=array_map(function($a)  {
            $a['courseKey']=$a['degreeCourseKey']; return$a;
        }
        ,$degreeAll);
        $degreeTotals=$this->totals($degreeAllRows,$degreeRows,$policy);
        foreach($degreeTotals['retainedPasses']as$a)if($a['grade']==='TC')$transferred+=Policy::creditUnits($a['appliedCredits']??$a['credits']);
        if($transferred>$this->transferCreditMaximum($requirements,$degree))$review[]='Approved transfer-credit maximum exceeded.';
        $latest=[];$researchAllocation=[];
        foreach($degreeRows as$a){if(isset($policy['repeatableCourses'][$a['courseKey']])){$researchAllocation[]=$a;continue;}if(!isset($latest[$a['courseKey']])||$latest[$a['courseKey']]['order']<$a['order'])$latest[$a['courseKey']]=$a;}
        $requirements['residentCredits']=$degree==='Masters'?max(0,($requiredUnits-600)/100):($requirements['residentCredits']??0);
        $clinicalCodes=$requirements['clinicalMilestoneCodes']??[];
        if(!empty($requirements['clinicalCourseKeys'])&&!$clinicalCodes)$review[]='Clinical milestone/supervisor scope requires review.';
        $milestones=[];
        $milestoneCodes=[];
        foreach($c['milestones']??[]as$m)  {
            $code=$m['code']??'';
            if(isset($milestoneCodes[$code]))throw new \DomainException('Ambiguous milestone evidence.');
            $milestoneCodes[$code]=true;
            if(in_array($code,$clinicalCodes,true)&&($m['kind']??null)!=='clinical') {
                $review[]='Clinical supervisory evidence requires review.';
                continue;
            }
            if($this->milestone($m,$c))$milestones[$code]='approved';
            else$review[]='Milestone '.$code.' requires source-bound supervisory and Admin review.';
        }
        $allocationMilestones=$milestones;
        foreach($requirements['constraints']??[]as$constraint)if(($constraint['type']??null)==='reviewed-course-selection'){
            $code=$constraint['evidence']??null;
            if(!is_string($code)||!isset($milestones[$code]))continue;
            $matches=array_values(array_filter($c['milestones']??[],static fn($m)=>($m['code']??null)===$code));
            $m=$matches[0]??[];$keys=$m['approval']['evidence']['courseKeys']??null;
            $valid=is_array($keys)&&array_is_list($keys)&&count($keys)===count(array_unique($keys))
                &&count(array_filter($keys,static fn($key)=>is_string($key)&&trim($key)!==''))===count($keys);
            foreach(['supervisorApproval','recommendation']as$role)if(($m[$role]['evidence']['courseKeys']??null)!==$keys)$valid=false;
            $allocationMilestones[$code]=$valid?['status'=>'approved','courseKeys'=>$keys]:'review-required';
        }
        $allocationRows=array_values(array_filter(array_merge(array_values($latest),$researchAllocation),fn($a)=>$this->qualifies($a,$policy)));
        $allocationPolicy=$policy;
        $allocationPolicy['minimumCoursePoints']=0;
        foreach($allocationPolicy['grades']as$g=>&$rule)if($rule['points']!==null)$rule['earned']=$g!=='F';
        unset($rule);
        $audit=Audit::evaluate($requirements,$allocationRows,$allocationPolicy,$allocationMilestones,true);
        $audit['totals']=$degreeTotals;
        $audit['checks']['career-gpa']=$career['gpa']===null?'review-required':($career['meetsMinimumGpa']?'completed':'incomplete');
        $audit['checks']['gpa']=$degreeTotals['gpa']===null?'review-required':($degreeTotals['meetsMinimumGpa']?'completed':'incomplete');
        foreach($residentOnly as$key)  {
            if(isset($latest[$key])&&!$latest[$key]['resident'])  {
                $audit['checks']['resident-only:'.$key]='review-required';
                $review[]='Resident-only completion evidence requires review.';
            }
        }
        $doctoralDesign=$degree==='PhD'&&($engineeringScope['doctoralDesignEvaluation']??null)===true
            &&($engineeringScope['reviewed']??null)===true&&($engineeringScope['academicActivationAllowed']??null)===false
            &&($engineeringScope['scope']??null)==='disposable-engineering-only'
            &&($engineeringScope['programKey']??null)===$c['programKey']&&preg_match('/^synthetic(?:135|136):/D',$c['programKey'])===1
            &&is_string($engineeringScope['programVersionHash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$engineeringScope['programVersionHash'])
            &&($engineeringScope['validatedContextHash']??null)===Identity::hash($c);
        if($degree==='PhD'&&!$doctoralDesign&&!$doctoralAuthority)  {
            $review[]='Doctoral curricula, residency and research activation remain deferred.';
            $audit['checks']['doctoral-activation']='review-required';
            $audit['checks']['residency']='review-required';
        }
        $prerequisites=$this->prerequisites($c,$final,$policy,$milestones);
        foreach($prerequisites as$states)if(in_array('review-required',$states,true))$review[]='Exact prerequisite/corequisite evidence requires review.';
        $snapshots=[];
        $termKeys=array_keys($terms);
        usort($termKeys,fn($a,$b)=>$terms[$a]['graduateTerm']<=>$terms[$b]['graduateTerm']);
        foreach($termKeys as$id)  {
            if(!$terms[$id]['complete'])continue;
            $upto=array_values(array_filter($final,fn($a)=>$terms[$a['semesterId']]['graduateTerm']<=$terms[$id]['graduateTerm']));
            $termFinal=array_values(array_filter($final,fn($a)=>$a['semesterId']===$id||$a['semesterId']===(int)$id));
            $cum=$this->totals($upto,$upto,$policy);
            $tm=$this->totals($termFinal,$termFinal,$policy);
            if($tm['gpa']!==null)$snapshots[]=['semesterId'=>(int)$id,'cumulativeGpa'=>$cum['gpa'],'cumulativeMeetsMinimum'=>$cum['meetsMinimumGpa'],'termGpa'=>$tm['gpa']];
        }
        $standing='review-required';
        $reasons=[];
        if($snapshots)  {
            $last=end($snapshots);
            $standing=$last['cumulativeMeetsMinimum']?'good-standing':'probation-review';
            if(!$last['cumulativeMeetsMinimum'])$reasons[]='Cumulative GPA below 3.0.';
            if(count($snapshots)>=2&&!$last['cumulativeMeetsMinimum']&&!$snapshots[count($snapshots)-2]['cumulativeMeetsMinimum'])  {
                $standing='dismissal-review';
                $reasons[]='Two consecutive completed-term cumulative snapshots below 3.0.';
            }
            foreach($snapshots as$s)if($s['termGpa']<2)  {
                $standing='dismissal-review';
                $reasons[]='A completed graded semester GPA is below 2.0.';
            }
        }
        foreach($attemptCounts as$key=>$n)if($n>=3)$reasons[]='Third final attempt requires review; no automatic deletion or drop.';
        foreach($failedCounts as$key=>$n)if($n>=3)  {
            $standing='dismissal-review';
            $reasons[]='Third failed attempt requires dismissal review.';
        }
        $standingEvidence=$review?'review-required':'reviewed';
        $load=$c['currentLoad']??null;
        $mode=$c['enrollmentType']??null;
        $loadState='review-required';
        $loadMessages=[];
        if(in_array($mode,['Full-Time','Part-Time'],true)&&is_numeric($load)&&is_finite((float)$load)&&$load>=0)  {
            $lim=ProjectPolicy::definition()['load'][$mode];
            $loadState=$load>$lim['maximum']?'maximum-exceeded':'within-maximum';
            if($load<$lim['advisoryMinimum'])$loadMessages[]='Below advisory minimum; this is not a registration blocker.';
        }
        if($loadState==='review-required')$review[]='Enrollment type or current load requires review.';
        $review=array_values(array_unique($review));
        $audit['academicRequirementsComplete']=!$review&&!array_diff($audit['checks'],['completed']);
        $audit['status']=$audit['academicRequirementsComplete']?'completed':($review||in_array('review-required',$audit['checks'],true)?'review-required':'incomplete');
        $audit['reviewReasons']=array_values(array_unique(array_merge($audit['reviewReasons'],$review)));
        $audit['graduationReady']=false;
        $audit['formalClearance']='review-required';
        $r['status']=$review?'review-required':'calculated';
        $r['reviewReasons']=$review;
        $r['careerTotals']=$career;
        $r['degreeTotals']=$degreeTotals;
        $r['audit']=$audit;
        $r['academicRequirementsComplete']=$audit['academicRequirementsComplete'];
        $r['courseDefinitions']=$c['courses'];
        $r['passingRepeatProhibitedCourseKeys']=array_values(array_unique(array_column(array_filter($career['retainedPasses'],static fn($a)=>!isset($policy['repeatableCourses'][$a['courseKey']])),'courseKey')));
        $r['completedSemesterIds']=array_map('intval',array_keys(array_filter($terms,fn($t)=>$t['complete'])));$r['approvedMilestones']=$milestones;$r['evaluatedAt']=$this->now->format(DATE_ATOM);
        $r['maskedAttemptIds']=$masked;
        $r['prerequisites']=$prerequisites;
        $r['degreeApplicableCredits']=$audit['degreeApplicableCredits'];
        $r['standing']=['status'=>$standing,'evidenceStatus'=>$standingEvidence,'reviewReasons'=>array_values(array_unique($reasons)),'snapshots'=>$snapshots,'automaticDismissal'=>false,'automaticDrop'=>false];
        $r['progression']=['status'=>$review?'review-required':'evaluated','loadStatus'=>$loadState,'loadAdvisories'=>$loadMessages,'minimumLoadBlocksRegistration'=>false,'timeLimit'=>'deferred','recordedYearsUnchanged'=>true,'doctoralMilestones'=>'deferred','repeatReviewCourses'=>array_keys(array_filter($attemptCounts,fn($n)=>$n>=3))];
        if($doctoralDesign){$r['syntheticAcademicDesignOnly']=true;$r['academicActivationAllowed']=false;$r['progression']['doctoralMilestones']='isolated-design-evaluation-only';}
        return$r;
    }
    private function totals(array $all,array $final,array $policy):array  {
        $t=Policy::totals($final,$policy);
        $attempted=0;
        foreach($all as$a)if($policy['grades'][$a['grade']]['attempted'])$attempted+=Policy::creditUnits($a['credits']);
        $t['attemptedCredits']=$attempted/100;
        $t['completed']=[];
        $latest=[];
        $passes=[];
        $independent=[];$occurrences=[];
        foreach($final as$a)  {
            $key=$a['courseKey'];
            if(isset($policy['repeatableCourses'][$key])){
                $independent[]=$a;
                if($this->qualifies($a,$policy)){$passes[$key.'#'.$a['attemptId']]=$a;$occurrences[$key][]=$a;$t['completed'][$key]=$a;}
                continue;
            }
            if($a['grade']!=='TC'&&(!isset($latest[$key])||$a['order']>$latest[$key]['order']))$latest[$key]=$a;
            $rule=$policy['grades'][$a['grade']];
            $qual=$this->qualifies($a,$policy);
            if($qual)  {
                $old=$passes[$key]??null;
                if(!$old||[$a['resident'],Policy::creditUnits($a['credits'])]>[$old['resident'],Policy::creditUnits($old['credits'])])$passes[$key]=$a;
            }
        }
        foreach($latest as$key=>$a)if($this->qualifies($a,$policy))$t['completed'][$key]=$a;
        $t['completedOccurrences']=$occurrences;
        $earned=0;
        $resident=0;
        foreach($passes as$a)  {
            $u=Policy::creditUnits($a['credits']);
            $earned+=$u;
            if($a['resident'])$resident+=$u;
        }
        $t['earnedCredits']=$earned/100;
        $t['residentCredits']=$resident/100;
        $t['retainedPasses']=$passes;
        $num=0;
        $den=0;
        foreach(array_merge(array_values($latest),$independent)as$a)  {
            $points=$policy['grades'][$a['grade']]['points'];
            if($points===null||!$a['resident'])continue;
            $u=Policy::creditUnits($a['credits']);
            $num+=(int)round($points*10)*$u;
            $den+=10*$u;
        }
        $t['gpa']=$den?(float)$num/$den:null;
        $t['gpaNumerator']=$num;
        $t['gpaDenominator']=$den;
        $t['meetsMinimumGpa']=$den>0&&$num>=3*$den;
        return$t;
    }
    /** Numeric published residency margin, never a prose-derived policy or a student mutation. */
    private function transferCreditMaximum(array $requirements,string $degree):int
    {
        if(!in_array($degree,['Masters','PhD'],true))throw new \DomainException('Graduate transfer policy degree requires review.');
        $maximum=$degree==='Masters'?600:1800;
        if(!array_key_exists('northbridgeDesignVersion',$requirements))return$maximum;
        $version=$requirements['northbridgeDesignVersion'];
        if(!is_string($version)||!preg_match('/^nb(?:135|136):[a-z0-9-]+:r[1-9][0-9]*$/D',$version))throw new \DomainException('Exact Northbridge graduate design version requires transfer-policy review.');
        $credits=Policy::creditUnits($requirements['credits']??null);$resident=Policy::creditUnits($requirements['residentCredits']??null);
        if($credits<1||$resident<1||$resident>$credits)throw new \DomainException('Published graduate degree and residency credit margins require review.');
        return min($maximum,$credits-$resident);
    }
    private function approvalRegistry():array
    {
        $path=realpath(getenv('NORTHBRIDGE_GRADUATE_PROGRESSION_APPROVAL_FILE')?:__DIR__.'/../../config/graduate-progression-approvals.json');
        if(!$path||!is_readable($path))throw new \DomainException('Progression approval registry requires review.');
        $raw=file_get_contents($path);static $registries=[];$registry=$registries[hash('sha256',$raw)]??=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if(($registry['version']??null)!==1||!is_array($registry['contexts']??null)||!is_array($registry['activeContexts']??null)||(!empty($registry['contexts'])&&str_starts_with($path,realpath(__DIR__.'/../..').'/')))throw new \DomainException('Private reviewed progression registry requires review.');
        return$registry;
    }
    /** Match the immutable DB receipt to a separately operator-reviewed, private packet. */
    private function validateApprovalRegistry(array $c,array $row):void  {
        $registry=$this->approvalRegistry();
        $hash=Identity::hash($c);
        $entry=$registry['contexts'][$hash]??null;
        if(($registry['version']??null)!==1||!is_array($entry)||($registry['activeContexts'][$c['assignmentId'].':'.$c['asOfTerm']]??null)!==$hash||($entry['status']??null)!=='approved'||($entry['revoked']??null)!==false||($entry['receiptHash']??null)!==Identity::hash($row)||($entry['contextHash']??null)!==$hash)throw new \DomainException('Exact operator-reviewed progression packet requires review.');
        foreach($c['sources']as$id=>$source)  {
            $e=$entry['sources'][$id]??null;
            $artifact=is_array($e)?\evidence_artifact_path($e['artifact']??null,$source['sha256']??null):false;
            if(!$artifact||!is_readable($artifact)||str_starts_with($artifact,realpath(__DIR__.'/../..').'/')||hash_file('sha256',$artifact)!==$source['sha256'])throw new \DomainException('Progression source artifact differs.');
        }
    }
    /** V2 keeps immutable academic evidence pinned and derives mutable operations under the caller's lock. */
    private function recordedOperationalInputs(array $c,array $facts):array
    {
        $recordedHistory=array_column($facts['history'],null,'CRN');foreach($facts['enrollments']as$e){$h=$recordedHistory[$e['CRN']]??null;if($h&&($e['Grade']!==null&&$e['Grade']!==$h['Grade']||Policy::creditUnits($e['course_Credits'])!==Policy::creditUnits($h['course_Credits'])))throw new \DomainException('Recorded enrollment and history grades or credits differ.');}
        $c['currentLoad']=0;$c['currentCourseKeys']=[];$terms=[];foreach($c['terms']as$id=>$t)$terms[$id]=$t;
        $attempts=array_column($c['attempts'],null,'crn');
        // New owner-approved first-entry receipts supply finality, never term completion or equivalency.
        require_once __DIR__.'/../final-grade-policy.php';require_once __DIR__.'/../student-grade-release.php';
        $releaseRows=\grade_release_rows($this->pdo,$c['studentId']);$releaseStates=\student_grade_releases($this->pdo,$c['studentId']);
        foreach($releaseRows as$r){$e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);if(($e['kind']??null)!=='northbridge-final-grade-entry')continue;
            $crn=(int)$r['CRN'];$h=$recordedHistory[$crn]??null;$t=$terms[(int)$r['semester_ID']]??null;$scope=$e['graduateCourses'][(string)$c['studentId']]??null;
            if(!$h||!$t||!is_array($scope)||!in_array($releaseStates[$crn]['state']??null,['released','corrected'],true))throw new \DomainException('Recorded final-grade receipt requires review.');
            $key=$scope['courseKey']??null;$def=$c['courses'][$key]??null;
            // Context versionHash includes source/category projections; release proof hashes the immutable base row.
            // Both were independently checked above; their hashes intentionally cover different representations.
            if(!$def||!is_string($def['versionHash']??null)||$def['physicalCourseId']!==$h['course_ID'])throw new \DomainException('Final grade cannot establish an unreviewed course mapping.');
            $existing=$attempts[$crn]??[];$attempts[$crn]=array_replace($existing,['attemptId'=>$existing['attemptId']??('faculty-final:'.$r['receipt_ID']),'studentId'=>$c['studentId'],'crn'=>$crn,'courseKey'=>$key,'degreeCourseKey'=>$key,'originalCourseId'=>$h['course_ID'],'semesterId'=>(int)$h['semester_ID'],'grade'=>$h['Grade'],'credits'=>$h['course_Credits'],'resident'=>true,'final'=>true,'order'=>$existing['order']??((int)$t['graduateTerm']*100000+$crn%100000),'status'=>isset($t['completion'])?'completed':($t['graduateTerm']>$c['asOfTerm']?'future':'released-current')]);
        }
        $c['attempts']=array_values($attempts);
        foreach($facts['enrollments']as$e){$id=(int)$e['semester_ID'];$t=$terms[$id]??null;if(!$t)throw new \DomainException('Operational semester mapping requires review.');
            $matches=array_keys(array_filter($c['courses'],fn($course)=>$course['physicalCourseId']===$e['course_ID']));if(count($matches)!==1)throw new \DomainException('Operational course mapping requires review.');
            if($t['graduateTerm']===$c['asOfTerm']){$c['currentLoad']+=(float)$e['course_Credits'];$c['currentCourseKeys'][]=$matches[0];}
            if(isset($t['completion'])&&!isset($attempts[(int)$e['CRN']])&&$e['Grade']!==null)throw new \DomainException('Completed enrollment attempt evidence requires review.');
        }
        return$c;
    }
    /** A reviewed receipt cannot invent attempts, hide history or override current load. */
    private function validateRecordedContext(array $c,array $facts):void  {
        $mapped=[];
        foreach($c['attempts']as$a)  {
            $crn=$a['crn']??null;
            if(!is_int($crn)||isset($mapped[$crn]))throw new \DomainException('Exact recorded section attempt requires review.');
            $mapped[$crn]=$a;
        }
        foreach($facts['history']as$h)  {
            $a=$mapped[(int)$h['CRN']]??null;
            if(!$a||$a['originalCourseId']!==$h['course_ID']||$a['semesterId']!==(int)$h['semester_ID']||$a['grade']!==$h['Grade']||Policy::creditUnits($a['credits'])!==Policy::creditUnits($h['course_Credits']))throw new \DomainException('Recorded history differs from reviewed projection.');
        }
        foreach($mapped as$crn=>$a)  {
            $rows=array_filter(array_merge($facts['history'],$facts['enrollments']),fn($h)=>(int)$h['CRN']===$crn&&$h['course_ID']===$a['originalCourseId']&&(int)$h['semester_ID']===$a['semesterId']&&$a['grade']===$h['Grade']&&Policy::creditUnits($a['credits'])===Policy::creditUnits($h['course_Credits']));
            if(count($rows)<1)throw new \DomainException('Unrecorded attempt cannot enter progression.');
        }
        $q=$this->pdo->query('SELECT semester_ID,semester_Name FROM Semester');
        $terms=$q->fetchAll(\PDO::FETCH_KEY_PAIR);
        foreach($c['terms']as$id=>$term)if(($terms[$id]??null)!==$term['name'])throw new \DomainException('Physical semester evidence differs.');
        $expected=$facts['student']['graduate_Student_Type'];
        if(($c['enrollmentType']??null)!==$expected)throw new \DomainException('Graduate FT/PT identity differs.');
        foreach(['Full_Time_Graduate','Part_Time_Graduate']as$table)  {
            $q=$this->pdo->prepare('SELECT COUNT(*) FROM `'.$table.'` WHERE student_ID=?');
            $q->execute([$c['studentId']]);
            if((int)$q->fetchColumn()!==($table===($expected==='Full-Time'?'Full_Time_Graduate':'Part_Time_Graduate')?1:0))throw new \DomainException('Graduate subtype requires review.');
        }
        $load=0;
        $actualCurrent=[];
        foreach($facts['enrollments']as$e)  {
            $name=$terms[$e['semester_ID']]??'';
            if(Repository::term($name)===$c['asOfTerm']) {
                $load+=Policy::creditUnits($e['course_Credits']);
                $matches=array_keys(array_filter($c['courses'],fn($course)=>$course['physicalCourseId']===$e['course_ID']));
                if(count($matches)!==1)throw new \DomainException('Current course mapping requires review.');
                $actualCurrent[]=$matches[0];
            }
        }
        $expectedCurrent=$c['currentCourseKeys']??[];
        sort($actualCurrent);
        sort($expectedCurrent);
        if($actualCurrent!==$expectedCurrent)throw new \DomainException('Current corequisite evidence is stale.');
        if(Policy::creditUnits($c['currentLoad'])!==$load)throw new \DomainException('Current load evidence is stale.');
    }
    private function qualifies(array $a,array $policy):bool  {
        $rule=$policy['grades'][$a['grade']];
        return $rule['points']===null?$rule['earned']:($a['grade']!=='F'&&$rule['points']>=$a['minimumPoints']);
    }
    private function prerequisites(array $c,array $final,array $policy,array $milestones):array  {
        $defaults=function($rule)use(&$defaults,$policy)  {
            if(!is_array($rule))return null;
            if(($rule['type']??null)==='course'&&!array_key_exists('minimumPoints',$rule))$rule['minimumPoints']=$policy['minimumCoursePoints'];
            if(in_array($rule['type']??null,['all','any'],true))  {
                if(!is_array($rule['items']??null))return null;
                $rule['items']=array_map($defaults,$rule['items']);
            }
            return$rule;
        }
        ;
        $current=[];
        foreach($c['currentCourseKeys']??[]as$key)  {
            if(!isset($c['courses'][$key]))throw new \DomainException('Unknown current course identity.');
            $current[$key]=true;
        }
        $out=[];
        foreach($c['courses']as$key=>$course)  {
            $valid=$this->proof($course['rulesApproval']??null,'course-rules',$c,['courseKey'=>$key,'rulesHash'=>Identity::hash([$course['prerequisites']??null,$course['corequisites']??null])]);
            $out[$key]=[];
            foreach(['prerequisites','corequisites']as$type)  {
                $rule=$valid?$defaults($course[$type]??null):null;
                $prerequisitePolicy=$policy;
                $prerequisitePolicy['minimumCoursePoints']=0;
                foreach($prerequisitePolicy['grades']as$g=>&$gradeRule)if($gradeRule['points']!==null)$gradeRule['earned']=$g!=='F';
                unset($gradeRule);
                $ctx=['courses'=>$c['courses'],'attempts'=>$final,'policy'=>$prerequisitePolicy,'milestones'=>$milestones,'requirements'=>$c['requirements']];
                $out[$key][$type]=Registrar::rule($rule,$ctx,$current,$type==='corequisites');
            }
        }
        return$out;
    }
    private function milestone(array $m,array $c):bool  {
        $code=$m['code']??null;
        $artifact=$m['artifactHash']??null;
        $artifactId=$m['artifactId']??null;
        if(!is_string($artifact)||!preg_match('/^[a-f0-9]{64}$/D',$artifact)||!is_string($artifactId)||trim($artifactId)==='')return false;
        foreach(['supervisorApproval','recommendation','approval']as$key)if(($m[$key]['evidence']['artifactHash']??null)!==$artifact||($m[$key]['evidence']['artifactId']??null)!==$artifactId)return false;
        if(($m['supervisorApproval']['evidence']['assigned']??null)!==true)return false;
        if(($m['kind']??null)==='clinical'&&!$this->proof($m['clinicalApproval']??null,'clinical-supervisor',$c,['milestoneCode'=>$code,'facultyId'=>$m['facultyId']??null,'artifactHash'=>$artifact,'artifactId'=>$artifactId]))return false;
        if(!is_string($code)||$code===''||!$this->proof($m['supervisorApproval']??null,'supervisor-eligibility',$c,['milestoneCode'=>$code])||!$this->proof($m['recommendation']??null,'faculty-recommendation',$c,['milestoneCode'=>$code])||!$this->proof($m['approval']??null,'admin-milestone',$c,['milestoneCode'=>$code]))return false;
        $fac=$m['facultyId']??null;
        $admin=$m['adminId']??null;
        if(!is_int($fac)||!is_int($admin))return false;
        $q=$this->pdo->prepare("SELECT COUNT(*) FROM Full_Time_Faculty f JOIN Faculty fa USING(faculty_ID) JOIN User u ON u.user_ID=f.faculty_ID WHERE f.faculty_ID=? AND fa.faculty_Type='Full-Time' AND u.user_Type='Faculty'");
        $q->execute([$fac]);
        if((int)$q->fetchColumn()!==1)return false;
        $q=$this->pdo->prepare("SELECT COUNT(*) FROM Admin a JOIN User u ON u.user_ID=a.admin_ID WHERE a.admin_ID=? AND a.security_Level='Write' AND u.user_Type='Admin'");
        $q->execute([$admin]);
        return(int)$q->fetchColumn()===1&&($m['supervisorApproval']['evidence']['facultyId']??null)===$fac&&($m['recommendation']['evidence']['facultyId']??null)===$fac&&($m['approval']['evidence']['adminId']??null)===$admin;
    }
}
