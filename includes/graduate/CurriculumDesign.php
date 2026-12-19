<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/ProjectPolicy.php';
require_once __DIR__.'/Identity.php';
require_once __DIR__.'/Audit.php';
require_once __DIR__.'/Catalog.php';
require_once __DIR__.'/CoursePublication.php';

/** Offline curriculum design validation. No PDO, publisher, binding or authority. */
final class CurriculumDesign
{
    public static function validate(array $p,array $physical):array
    {
        if(($p['packetVersion']??null)!==1||($p['kind']??null)!=='northbridge-curriculum-design-review'||($p['status']??null)!=='proposed-owner-review'||($p['executable']??null)!==false||($p['academicActivationAllowed']??null)!==false||($p['studentBindings']??null)!==[])throw new \DomainException('Only a non-activating design packet is supported.');
        if(($p['policyRevision']??null)!==ProjectPolicy::VERSION||!in_array($p['degreeLevel']??null,['Masters','PhD'],true))throw new \DomainException('Exact approved graduate project policy required.');
        $i=$p['programIdentity']??null;
        if(!is_array($i)||!array_key_exists('programKey',$i)||$i['programKey']!==null||($i['graduateParentId']??null)!==null||($i['identityApproval']??null)!==null||($i['hostApproval']??null)!==null||!is_int($i['hostDepartmentProposal']??null))throw new \DomainException('Drafts cannot create approved parent/program identities.');
        $term=$p['term']??null;if(!is_array($term)||!is_int($term['proposedFirstTerm']??null)||$term['proposedFirstTerm']<1||($term['effectiveTermApproved']??null)!==null||($term['bindingTerm']??null)!==null||($term['historicalApplicabilityApproved']??null)!==false)throw new \DomainException('Prospective term proposal is not historical binding authority.');
        if(($p['finalClearanceAuthority']??null)!==null)throw new \DomainException('Formal final-clearance authority is still pending.');
        $plan=$p['approvalPacketPlan']??null;
        if(!is_array($plan)||($plan['registryActivation']??null)!==false||($plan['legacyMajor1ReusedAsGraduateParent']??null)!==false)throw new \DomainException('A review cannot activate a registry or repurpose the legacy parent.');
        foreach(['sourceApprovalPacket','sourceArtifactHash','identityPacket','mappingPacket','curriculumPacket','studentAdmissionOrTransitionPacket','progressionContext']as$f)if(!array_key_exists($f,$plan)||$plan[$f]!==null)throw new \DomainException('Operational approval packets must remain pending.');
        $degree=$p['degreeLevel'];$policy=ProjectPolicy::calculation($degree);$units=Policy::creditUnits($p['credits']??null);
        if($units<1||($p['minimumCoursePoints']??null)!==$policy['minimumCoursePoints']||($p['minimumCareerGpa']??null)!==3.0||($p['minimumDegreeGpa']??null)!==3.0)throw new \DomainException('Draft may not change settled minimum-grade/GPA rules.');
        $courses=$p['courses']??null;if(!is_array($courses)||!$courses)throw new \DomainException('Explicit course grid required.');$physicalSeen=[];$review=[];
        foreach($courses as$key=>$c){
            if(!is_string($key)||($c['key']??null)!==$key||!is_string($c['title']??null)||trim($c['title'])===''||Policy::creditUnits($c['credits']??null)<1||Policy::creditUnits($c['credits'])>800)throw new \DomainException('Each proposed course must preserve an exact identity and fit PT8 without an exception.');
            foreach(['courseVersionKey','courseVersionApproval','firstTermApproval','graphApproval','prerequisites','corequisites','supervisorAuthority']as$f)if(!array_key_exists($f,$c)||$c[$f]!==null)throw new \DomainException('Unapproved version, graph or supervision cannot become operational.');
            $id=$c['physicalCourseId']??null;
            if($id!==null){$row=$physical[$id]??null;if(!$row||isset($physicalSeen[$id])||$row['course_Type']!=='Graduate'||$row['course_Name']!==$c['title']||Policy::creditUnits($row['course_Credits'])!==Policy::creditUnits($c['credits'])||(int)$row['dept_ID']!==($c['recordedDepartment']??null)||Identity::hash($row)!==($c['physicalDefinitionHash']??null))throw new \DomainException('Existing course definition differs; no title/code equivalence is inferred.');$physicalSeen[$id]=true;}
            elseif(!is_string($c['proposedSymbol']??null)||$c['proposedSymbol']!==$key||($c['physicalDefinitionHash']??null)!==null)throw new \DomainException('New physical course ID must remain pending.');
            if(!empty($c['specialGrades'])&&($degree!=='PhD'||$c['specialGrades']!==['CR','NC']||($c['specialGradeApproval']??null)!==null))throw new \DomainException('Research CR/NC is a proposal, not an approved designation.');
            $review[]='Course version and prerequisite/corequisite approval: '.$key;
        }
        $r=$p['requirements']??null;$required=$r['required']??null;$pools=$r['electives']??null;
        if(!is_array($required)||!array_is_list($required)||count(array_unique($required))!==count($required)||!is_array($pools)||!array_is_list($pools))throw new \DomainException('Distinct explicit requirement lists required.');$seen=[];$total=0;
        foreach($required as$key){if(!is_string($key)||!isset($courses[$key]))throw new \DomainException('Unknown required identity.');$seen[$key]=true;$total+=Policy::creditUnits($courses[$key]['credits']);}
        foreach($pools as$pool){$keys=$pool['courses']??null;$count=$pool['count']??null;if(!is_array($keys)||!array_is_list($keys)||!is_int($count)||$count<1||$count>count($keys)||count(array_unique($keys))!==count($keys))throw new \DomainException('Distinct bounded elective choices required.');$credits=[];
            foreach($keys as$key){if(!is_string($key)||!isset($courses[$key])||isset($seen[$key]))throw new \DomainException('No required/elective or cross-pool double allocation.');$seen[$key]=true;$credits[]=Policy::creditUnits($courses[$key]['credits']);}
            if(count(array_unique($credits))!==1||$count*$credits[0]!==Policy::creditUnits($pool['creditTarget']??null))throw new \DomainException('Every elective combination must preserve the published credit target.');$total+=$count*$credits[0];
        }
        if(count($seen)!==count($courses)||$total!==$units)throw new \DomainException('Grid and selected-course degree credit totals differ.');
        $residentOnly=$p['residency']['residentOnlyCourses']??null;if(!is_array($residentOnly)||array_diff($residentOnly,$required)||count(array_unique($residentOnly))!==count($residentOnly))throw new \DomainException('Resident-only work must be required and distinct.');
        $minimum=Policy::creditUnits($p['residency']['minimum']??null);if($minimum>$units||$degree==='Masters'&&$minimum!==max(0,$units-600))throw new \DomainException('Residency differs from the approved Master\'s formula or degree bounds.');
        if($degree==='PhD'){
            $work=$r['courseworkCourses']??[];$research=$r['researchCourses']??[];
            if(!is_array($work)||!is_array($research)||count(array_unique([...$work,...$research]))!==count($courses)||array_diff([...$work,...$research],$required)||array_diff($required,[...$work,...$research]))throw new \DomainException('Distinct coursework/research partition required.');
            $sum=static fn($keys)=>array_sum(array_map(static fn($key)=>Policy::creditUnits($courses[$key]['credits']),$keys));
            if($sum($work)!==3600||$sum($research)!==3600||$units!==7200||array_diff($research,$residentOnly))throw new \DomainException('Doctoral36+36 partition and resident research must remain explicit.');
            foreach($research as$key)if(($courses[$key]['specialGrades']??null)!==['CR','NC'])throw new \DomainException('Research grading proposal must be explicit.');
        }
        $milestones=$p['milestones']??null;if(!is_array($milestones)||!array_is_list($milestones))throw new \DomainException('Explicit milestone design required.');$nodes=[];
        foreach($milestones as$m){$code=$m['code']??null;if(!is_string($code)||isset($nodes[$code])||($m['approved']??null)!==false||!is_array($m['dependsOn']??null)||!array_is_list($m['dependsOn'])||!is_array($m['requiredCourses']??null)||array_diff($m['requiredCourses'],$required))throw new \DomainException('Distinct non-approved milestone identities required.');$nodes[$code]=$m;}
        if(array_diff($r['milestones']??[] ,array_keys($nodes))||array_diff(array_keys($nodes),$r['milestones']??[]))throw new \DomainException('Audit and milestone graph must agree.');
        $visiting=[];$done=[];$visit=function(string$key)use(&$visit,&$visiting,&$done,$nodes){if(isset($done[$key]))return;if(!isset($nodes[$key])||isset($visiting[$key]))throw new \DomainException('Milestone graph is cyclic or references an unknown approval.');$visiting[$key]=true;foreach($nodes[$key]['dependsOn']as$prior)$visit($prior);unset($visiting[$key]);$done[$key]=true;};foreach(array_keys($nodes)as$key)$visit($key);
        $research=$r['researchCourses']??[];
        foreach($nodes as$m)if(isset($m['relatedCourseKey'])){if(!in_array($m['relatedCourseKey'],$research,true)||($m['progressArtifactApprovalPrecedesCR']??null)!==true||in_array($m['relatedCourseKey'],$m['requiredCourses'],true))throw new \DomainException('Progress approval precedes CR; do not create a grade/milestone cycle.');}
        $review[]='Program, department, effective version, individual transition, supervision and final authority remain unapproved.';
        return ['status'=>'structurally-valid-proposal','designId'=>$p['designId'],'degreeLevel'=>$degree,'credits'=>$units/100,'requiredCourses'=>count($required),'electivePools'=>count($pools),'physicalDefinitionsPinned'=>count($physicalSeen),'newCourseIdentitiesPending'=>count($courses)-count($physicalSeen),'milestones'=>count($nodes),'milestoneOrder'=>array_keys($done),'reviewReasons'=>$review,'academicActivationAllowed'=>false,'recordsChanged'=>0];
    }

    /** Generic source-backed preparation. This method never resolves an operator registry or publishes rows. */
    public static function compile(array $plan,array $sourceLedger):array
    {
        $identity=$plan['program']??$plan;if(!is_array($identity))throw new \DomainException('Exact program identity required.');
        $degree=$identity['degreeLevel']??null;$name=$identity['name']??null;$code=$identity['code']??null;
        if(!in_array($degree,['Masters','PhD'],true)||!is_string($name)||trim($name)===''||!is_string($code)||trim($code)===''
            ||($plan['programmeKind']??'standalone-degree')!=='standalone-degree'||preg_match('/certificate|micro.?credential|combined|accelerated|bachelor|B\.[AS]\.?\s*\/\s*M\./i',$name))throw new \DomainException('Only explicitly selected standalone graduate degrees are supported.');
        if(!in_array($identity['award']??null,$degree==='PhD'?['PhD']:['MA','MS','MAT'],true))throw new \DomainException('Exact graduate award and degree level required.');
        if(($plan['academicActivationAllowed']??false)!==false||($plan['executable']??false)!==false||!empty($plan['studentBindings'])||!empty($plan['studentAssignments'])||!empty($plan['legacyEquivalencies']))throw new \DomainException('Source proposals cannot activate academic operations or bind students.');
        $ledger=[];foreach($sourceLedger as$key=>$row){if(!is_array($row))throw new \DomainException('Exact source ledger required.');$id=$row['id']??(is_string($key)?$key:null);if(!is_string($id)||isset($ledger[$id]))throw new \DomainException('Distinct source IDs required.');$ledger[$id]=$row;}
        $blockers=[];$refs=$plan['sourceRefs']??[];if(!is_array($refs)||!array_is_list($refs))throw new \DomainException('Source references must be a list.');
        if(!$refs)$blockers[]='Exact applicable program source document is missing.';
        $checkRefs=static function(array $items)use($ledger):void{
            foreach($items as$ref){if(!is_array($ref)||!is_string($ref['sourceId']??null))throw new \DomainException('Typed exact source reference required.');$source=$ledger[$ref['sourceId']]??null;$pp=$ref['pages']??null;
                if(!$source||!is_string($ref['sha256']??null)||($source['sha256']??null)!==$ref['sha256']||!preg_match('/^[a-f0-9]{64}$/D',$ref['sha256'])||!is_array($pp)||!array_is_list($pp)||!$pp||count(array_unique($pp))!==count($pp))throw new \DomainException('Source identity, hash or page references differ.');
                $maximum=$source['pages']??null;if(!is_int($maximum)||$maximum<1||count(array_filter($pp,static fn($p)=>is_int($p)&&$p>0&&$p<=$maximum))!==count($pp))throw new \DomainException('Referenced source page does not exist.');
            }
        };$checkRefs($refs);
        $courses=$plan['courses']??[];if(!is_array($courses)||!array_is_list($courses))throw new \DomainException('Course proposals must be a list.');$byCode=[];
        foreach($courses as$c){if(!is_array($c)||!is_string($c['code']??null)||trim($c['code'])===''||isset($byCode[$c['code']])||!array_key_exists('title',$c)||$c['title']!==null&&(!is_string($c['title'])||trim($c['title'])===''))throw new \DomainException('Distinct exact course codes and recorded titles required.');
            if($c['title']===null)$blockers[]='Exact course title evidence: '.$c['code'];
            if(($c['identityCollisionRequiresReview']??false)!==false)$blockers[]='Exact physical identity/version compatibility approval: '.$c['code'];
            if(isset($c['sourceRefs'])){if(!is_array($c['sourceRefs'])||!array_is_list($c['sourceRefs']))throw new \DomainException('Exact course source references required.');$checkRefs($c['sourceRefs']);}
            if(($c['credits']??null)===null)$blockers[]='Individual credit evidence: '.$c['code'];else{Policy::creditUnits($c['credits']);}
            foreach(['physicalCourseId','courseVersion']as$f)if(!is_string($c[$f]??null)||trim($c[$f])==='')$blockers[]=$f.' approval: '.$c['code'];
            foreach(['prerequisites','corequisites']as$f){$display=Catalog::rule($c[$f]??null,[]);if(str_contains($display,'Advisor review required:')||str_contains($display,'Unverified course'))$blockers[]=$f.' evidence: '.$c['code'];}
            $byCode[$c['code']]=$c;
        }
        if(!$courses)$blockers[]='Exact program course inventory is unavailable.';
        $r=$plan['requirements']??[];if(!is_array($r))throw new \DomainException('Typed curriculum requirements required.');$total=$r['totalCredits']??null;
        if($total===null)$blockers[]='Exact total degree credits are unresolved.';elseif(Policy::creditUnits($total)<1)throw new \DomainException('Positive degree total required.');
        $validateRequirements=static function(array $r)use($byCode,&$blockers):void{
            foreach(['required','electives']as$f)if(!is_array($r[$f]??[])||!array_is_list($r[$f]??[]))throw new \DomainException('Required/elective definitions must be lists.');
            $required=$r['required']??[];if(count(array_filter($required,static fn($k)=>is_string($k)&&isset($byCode[$k])))!==count($required)||count(array_unique($required))!==count($required))throw new \DomainException('Required course references must be exact and distinct.');
            foreach($r['electives']??[]as$pool){$keys=$pool['courses']??null;$count=$pool['count']??null;if(!is_array($pool)||!is_array($keys)||!array_is_list($keys)||count(array_filter($keys,static fn($k)=>is_string($k)&&isset($byCode[$k])))!==count($keys)||count(array_unique($keys))!==count($keys))throw new \DomainException('Elective course references must be exact and distinct.');if(isset($pool['catalogueOnly'])&&!is_bool($pool['catalogueOnly']))throw new \DomainException('Explicit catalogue inventory marker required.');if(($pool['catalogueOnly']??false)===true){if($count!==null)throw new \DomainException('Catalogue inventory cannot hide an explicit required selection count.');continue;}if($count===null)$blockers[]='Elective selection count is unresolved: '.($pool['id']??'unnamed');elseif(!is_int($count)||$count<1)throw new \DomainException('Positive elective count required.');elseif(str_contains($pool['membershipStatus']??'','unresolved'))$blockers[]='Exact elective membership is unresolved: '.($pool['id']??'unnamed');elseif($count>count($keys))throw new \DomainException('Elective count exceeds its explicit pool.');}
        };
        $validateRequirements($r);$alternatives=$r['alternatives']??[];if(!is_array($alternatives)||!array_is_list($alternatives))throw new \DomainException('Alternative curricula must be a list.');$ids=[];
        foreach($alternatives as$a){if(!is_array($a)||!is_string($a['id']??null)||trim($a['id'])===''||isset($ids[$a['id']]))throw new \DomainException('Distinct curriculum alternative IDs required.');$ids[$a['id']]=true;$validateRequirements($a);}
        $constraints=$r['constraints']??[];if(!is_array($constraints)||!array_is_list($constraints))throw new \DomainException('Typed constraints must be a list.');$ids=[];
        foreach($constraints as$c){if(!is_array($c)||!is_string($c['id']??null)||trim($c['id'])===''||isset($ids[$c['id']]))throw new \DomainException('Distinct constraint IDs required.');$ids[$c['id']]=true;
            $fields=match($c['type']??null){'hours'=>['evidence','minimum','courses'],'milestone'=>['evidence','requiredCourses'],'sequence'=>['courses'],'category-count'=>['attribute','courses','minimumDistinct','maximumPerCategory','allocationRole'],'minimum-tag'=>['attribute','value','minimum','courses','allocationRole'],'milestone-sequence'=>['items'],default=>null};
            if($fields===null||array_diff(array_keys($c),array_merge(['id','type','sourceBasis','sourceRefs','dependsOn'],$fields)))throw new \DomainException('Unsupported academic constraint; do not simplify it.');
            if(isset($c['sourceRefs'])){if(!is_array($c['sourceRefs'])||!array_is_list($c['sourceRefs']))throw new \DomainException('Exact constraint source references required.');$checkRefs($c['sourceRefs']);}
            if(($c['sourceBasis']??'requirement')!=='requirement')$blockers[]='Advisory/sample statement cannot become a mandatory rule: '.$c['id'];
            if(in_array($c['type'],['hours','milestone'],true)&&(!is_string($c['evidence']??null)||trim($c['evidence'])===''))throw new \DomainException('Exact milestone/hour evidence code required.');
            if($c['type']==='hours'&&(!is_numeric($c['minimum']??null)||!is_finite((float)$c['minimum'])||$c['minimum']<0))throw new \DomainException('Finite nonnegative required hours needed.');
            foreach(['courses','requiredCourses']as$f)if(isset($c[$f])&&(!is_array($c[$f])||!array_is_list($c[$f])||count(array_unique($c[$f]))!==count($c[$f])||count(array_filter($c[$f],static fn($k)=>is_string($k)&&isset($byCode[$k])))!==count($c[$f])))throw new \DomainException('Constraint course references differ.');
            if($c['type']==='sequence'&&count($c['courses']??[])<2)throw new \DomainException('Exact multi-course sequence required.');
            if(in_array($c['type'],['category-count','minimum-tag'],true)&&(!is_string($c['attribute']??null)||trim($c['attribute'])===''))throw new \DomainException('Exact course category attribute required.');
            if(in_array($c['type'],['category-count','minimum-tag'],true)&&!in_array($c['allocationRole']??'all',['all','elective','required'],true))throw new \DomainException('Exact allocation role required for course category constraints.');
            if($c['type']==='category-count'&&(!is_int($c['minimumDistinct']??null)||$c['minimumDistinct']<1||!is_int($c['maximumPerCategory']??null)||$c['maximumPerCategory']<1))throw new \DomainException('Explicit positive category limits required.');
            if($c['type']==='minimum-tag'&&(!is_string($c['value']??null)||trim($c['value'])===''||!is_int($c['minimum']??null)||$c['minimum']<1))throw new \DomainException('Explicit thematic course minimum required.');
            if($c['type']==='milestone-sequence'&&(!is_array($c['items']??null)||!array_is_list($c['items'])||count($c['items'])<2||count(array_unique($c['items']))!==count($c['items'])||count(array_filter($c['items'],static fn($v)=>is_string($v)&&trim($v)!==''))!==count($c['items'])))throw new \DomainException('Exact ordered milestone sequence required.');
            if(isset($c['dependsOn'])&&(!is_array($c['dependsOn'])||!array_is_list($c['dependsOn'])||count(array_filter($c['dependsOn'],static fn($v)=>is_string($v)&&trim($v)!==''))!==count($c['dependsOn'])))throw new \DomainException('Exact milestone dependencies required.');
        }
        $first=$plan['firstTerm']??null;$last=$plan['lastTerm']??null;if($first===null)$blockers[]='First effective term requires explicit approval.';elseif(!is_int($first)||$first<1)throw new \DomainException('Exact effective term required.');if($last!==null&&(!is_int($last)||$first===null||$last<$first))throw new \DomainException('Invalid explicit end term; no placeholder expiration is permitted.');
        $dept=$plan['departmentId']??null;if($dept===null)$blockers[]='Northbridge department mapping requires approval.';elseif(!is_int($dept)||$dept<1)throw new \DomainException('Exact Northbridge department required.');
        $approvals=$plan['approvals']??[];foreach(['department','effectiveTerm']as$f)if(!is_array($approvals[$f]??null)||($approvals[$f]['status']??null)!=='approved')$blockers[]='Operator-reviewed '.$f.' approval packet required.';
        $metadata=$approvals['metadata']??null;if(!is_array($metadata)||($metadata['status']??null)!=='approved'||($metadata['scope']??null)!=='metadata-only'||!is_string($metadata['targetDatabase']??null)||!preg_match('/^northbridge_ow_rebuild_2026_[0-9]+$/D',$metadata['targetDatabase'])||!is_string($metadata['packetHash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$metadata['packetHash']))$blockers[]='Exact target-bound metadata-only operator approval packet required.';
        if(isset($plan['unresolvedRules'])){if(!is_array($plan['unresolvedRules'])||!array_is_list($plan['unresolvedRules'])||count(array_filter($plan['unresolvedRules'],static fn($x)=>is_string($x)&&trim($x)!==''))!==count($plan['unresolvedRules']))throw new \DomainException('Explicit unresolved source-rule list required.');$plan['unresolved']=array_merge($plan['unresolved']??[],$plan['unresolvedRules']);}
        if(!is_array($plan['unresolved']??[])||!array_is_list($plan['unresolved']??[])||count(array_filter($plan['unresolved']??[],static fn($x)=>is_string($x)&&trim($x)!==''))!==count($plan['unresolved']??[]))throw new \DomainException('Explicit unresolved source list required.');
        $blockers=array_values(array_unique(array_merge($blockers,array_map(static fn($x)=>'Unresolved source requirement: '.$x,$plan['unresolved']??[]))));
        return ['kind'=>'graduate-source-curriculum-preparation','code'=>$code,'name'=>$name,'degreeLevel'=>$degree,'award'=>$identity['award'],'sourceReferences'=>$refs,'plan'=>$plan,'courses'=>$byCode,'totalCredits'=>$total,'firstTerm'=>$first,'lastTerm'=>$last,'blockers'=>$blockers,'technicalStructureValid'=>true,'status'=>$blockers?'review-required':'prepared-for-operator-validation','stagedPublicationPlan'=>$blockers?null:['executable'=>false,'targetDatabase'=>$metadata['targetDatabase'],'packetHash'=>$metadata['packetHash'],'programCode'=>$code,'sourceRefs'=>$refs,'registryValidated'=>false],'metadataPublicationAllowed'=>false,'academicActivationAllowed'=>false,'recordsChanged'=>0];
    }

    /** Synthetic/read-only mechanics only. No displayed status grants academic authority. */
    public static function evaluate(array $compiled,array $facts):array
    {
        if(($compiled['kind']??null)!=='graduate-source-curriculum-preparation'||($compiled['academicActivationAllowed']??null)!==false||($compiled['metadataPublicationAllowed']??null)!==false)throw new \DomainException('Nonactivating compiled proposal required.');
        $plan=$compiled['plan'];$r=$plan['requirements']??[];$checks=[];$alternatives=$r['alternatives']??[];$selected=$facts['selectedAlternative']??null;
        if($alternatives){$matches=array_values(array_filter($alternatives,static fn($a)=>$a['id']===$selected));if(count($matches)!==1)$checks['alternative']='review-required';else{$a=$matches[0];$r['required']=array_merge($r['required']??[],$a['required']??[]);$r['electives']=array_merge($r['electives']??[],$a['electives']??[]);}}
        $r['electives']=array_values(array_filter($r['electives']??[],static fn($pool)=>($pool['catalogueOnly']??false)!==true));
        $policy=$facts['policy']??null;$attempts=$facts['attempts']??[];$audit=null;$totals=null;$eligible=[];$allocated=[];
        $knownCredits=$compiled['totalCredits']!==null;foreach($compiled['courses']as$c)if(($c['credits']??null)===null)$knownCredits=false;
        foreach($r['electives']??[]as$pool)if(($pool['count']??null)===null||str_contains($pool['membershipStatus']??'','unresolved'))$knownCredits=false;
        if(!is_array($attempts)||!array_is_list($attempts))throw new \DomainException('Exact attempt list required.');
        if(is_array($policy)&&$knownCredits&&!isset($checks['alternative'])){
            Policy::validate($policy);if(($policy['degreeLevel']??null)!==$compiled['degreeLevel'])throw new \DomainException('Master and doctoral calculation policies must remain distinct.');foreach($attempts as$a){if(!is_array($a)||!is_string($a['courseKey']??null)||!isset($compiled['courses'][$a['courseKey']])||Policy::creditUnits($a['credits']??null)!==Policy::creditUnits($compiled['courses'][$a['courseKey']]['credits']))throw new \DomainException('Exact proposed course credits and attempt identity required.');}
            $requirements=['credits'=>$compiled['totalCredits'],'required'=>$r['required']??[],'electives'=>$r['electives']??[]];
            foreach(['residentCredits','residentOnlyCourseKeys','capstone','milestones']as$f)if(array_key_exists($f,$r))$requirements[$f]=$r[$f];
            $audit=Audit::evaluate($requirements,$attempts,$policy,$facts['milestones']??[],true);$totals=Policy::totals($attempts,$policy);foreach($totals['completed']as$key=>$a)if($a['rule']['points']===null||$a['rule']['points']>=$policy['minimumCoursePoints'])$eligible[$key]=$a;$allocated=$audit['allocatedCourses'];foreach($audit['checks']as$key=>$value)$checks['audit:'.$key]=$value;
            $checks['course-and-credit-requirements']=$audit['academicRequirementsComplete']?'completed':($audit['status']==='review-required'?'review-required':'incomplete');
        }else $checks['course-and-credit-requirements']='review-required';
        $evidence=$facts['evidence']??[];if(!is_array($evidence))throw new \DomainException('Typed milestone evidence required.');
        $approved=static fn($key)=>is_array($evidence[$key]??null)&&($evidence[$key]['status']??null)==='approved';
        foreach($r['constraints']??[]as$c){$state='review-required';$type=$c['type'];
            if(($c['sourceBasis']??'requirement')!=='requirement'){$checks[$c['id']]='review-required';continue;}
            $dependencies=true;foreach($c['dependsOn']??[]as$key)if(!$approved($key))$dependencies=false;
            if($dependencies&&$type==='milestone'){$state=$approved($c['evidence'])?'completed':'review-required';foreach($c['requiredCourses']??[]as$key)if(!isset($eligible[$key]))$state=$totals===null?'review-required':'incomplete';}
            if($dependencies&&$type==='hours'&&$approved($c['evidence'])){$value=$evidence[$c['evidence']]['value']??null;if(is_numeric($value)&&is_finite((float)$value)&&$value>=0)$state=$value>=$c['minimum']?'completed':'incomplete';}
            if($dependencies&&$type==='sequence'&&$totals!==null){$orders=[];$all=true;foreach($c['courses']as$key){if(!isset($eligible[$key])){$all=false;break;}$orders[]=$eligible[$key]['order'];}$state=$all?'completed':'incomplete';for($i=1;$i<count($orders);$i++)if($orders[$i]<=$orders[$i-1])$state='incomplete';}
            if($dependencies&&in_array($type,['category-count','minimum-tag'],true)&&$audit!==null){$counts=[];$missing=false;$tagged=0;$scope=$c['courses']??$allocated;foreach($allocated as$key){$isRequired=in_array($key,$r['required']??[],true);if(($c['allocationRole']??'all')==='elective'&&$isRequired||($c['allocationRole']??'all')==='required'&&!$isRequired)continue;if(!in_array($key,$scope,true))continue;$value=$facts['courseAttributes'][$key][$c['attribute']]??null;if(!is_string($value)||trim($value)===''){$missing=true;continue;}$counts[$value]=($counts[$value]??0)+1;if($type==='minimum-tag'&&$value===$c['value'])$tagged++;}$state=$missing?'review-required':($type==='category-count'?(count($counts)>=$c['minimumDistinct']&&(!$counts||max($counts)<=$c['maximumPerCategory'])?'completed':'incomplete'):($tagged>=$c['minimum']?'completed':'incomplete'));}
            if($dependencies&&$type==='milestone-sequence'){$last=null;$state='completed';foreach($c['items']as$key){$raw=$evidence[$key]['approvedAt']??null;$time=is_string($raw)?strtotime($raw):false;if(!$approved($key)||$time===false||$time>time()){$state='review-required';break;}if($last!==null&&$time<=$last){$state='incomplete';break;}$last=$time;}}
            $checks[$c['id']]=$state;
        }
        $mechanics=in_array('review-required',$checks,true)?'review-required':(in_array('incomplete',$checks,true)?'incomplete':'completed');
        return ['status'=>'review-required','mechanicsStatus'=>$mechanics,'checks'=>$checks,'academicResults'=>$audit===null?null:['mappedAttemptGpa'=>$totals['gpa'],'degreeApplicableCredits'=>$audit['degreeApplicableCredits'],'residentCredits'=>$audit['degreeResidentCredits'],'allocatedCourses'=>$allocated],'sourceAndAuthorityBlockers'=>$compiled['blockers'],'academicRequirementsCertified'=>false,'formalClearance'=>'review-required','graduationReady'=>false,'metadataPublicationAllowed'=>false,'academicActivationAllowed'=>false,'recordsChanged'=>0];
    }

    /** Owner135's complete Northbridge designs, not a publication or admission registry. */
    public static function northbridgeBook(string $edition='135'):array
    {
        if(!in_array($edition,['135','136'],true))throw new \DomainException('Select an exact accepted Northbridge design inventory.');
        $programs=[];$files=[];$seen=[];
        foreach(['northbridge-masters135.json','northbridge-education135.json','northbridge-doctoral'.$edition.'.json']as$name){
            $path=__DIR__.'/../../database/graduate/'.$name;
            if(!is_readable($path))throw new \DomainException('The complete Northbridge design inventory is unavailable.');
            $raw=file_get_contents($path);$book=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
            $expectedKind='northbridge-curricula'.(str_contains($name,'doctoral')?$edition:'135');
            if(($book['version']??null)!==1||($book['kind']??null)!==$expectedKind||!is_array($book['programs']??null)||!array_is_list($book['programs']))throw new \DomainException('Exact Northbridge design data required.');
            foreach($book['programs']as$p){$key=$p['code']??null;if(!is_string($key)||isset($seen[$key]))throw new \DomainException('Distinct selected graduate programme identities required.');$seen[$key]=true;$programs[]=$p;}
            $files[]=['path'=>'database/graduate/'.$name,'sha256'=>hash('sha256',$raw)];
        }
        $masters=count(array_filter($programs,static fn($p)=>($p['degreeLevel']??null)==='Masters'));
        $doctoral=count(array_filter($programs,static fn($p)=>($p['degreeLevel']??null)==='PhD'));
        if(count($programs)!==22||$masters!==16||$doctoral!==6)throw new \DomainException('The selected16Master and6doctoral designs must all be present.');
        return ['version'=>1,'kind'=>'northbridge-curricula'.$edition,'programs'=>$programs,'masters'=>$masters,'doctoral'=>$doctoral,
            'files'=>$files,'metadataPublicationAuthorized'=>false,'academicActivationAllowed'=>false,'recordsChanged'=>0];
    }

    /** Complete engineering definition validation; approval and operation remain separate. */
    public static function validateNorthbridge(array$p):array
    {
        $errors=[];$warnings=[];$full=[];$part=[];$selected=null;$courses=[];$requirements=[];$allocation=[];
        try{
            if(!in_array($p['degreeLevel']??null,['Masters','PhD'],true)||!in_array($p['award']??null,($p['degreeLevel']??null)==='PhD'?['PhD']:['MA','MS','MAT'],true)
                ||!is_string($p['code']??null)||trim($p['code'])===''||!is_string($p['name']??null)||trim($p['name'])===''||preg_match('/certificate|micro.?credential|combined|accelerated|bachelor/i',$p['name']))throw new \DomainException('Only exact standalone Master or PhD programme identities are allowed.');
            foreach(['programKey','catalogVersion']as$f)if(!is_string($p[$f]??null)||trim($p[$f])==='')throw new \DomainException('Exact immutable proposed programme/catalogue keys required.');
            if(($p['designStatus']??null)!=='complete-northbridge-design'||($p['publicationStatus']??null)!=='unpublished'||($p['academicActivationAllowed']??null)!==false||!empty($p['studentBindings'])||!empty($p['studentAssignments']))throw new \DomainException('Definition completeness never grants publication, original binding or activation.');
            if(!is_int($p['departmentId']??null)||$p['departmentId']<1||!is_int($p['firstTerm']??null)||$p['firstTerm']<1||($p['lastTerm']??null)!==null&&(!is_int($p['lastTerm'])||$p['lastTerm']<$p['firstTerm']))throw new \DomainException('Exact prospective department and effective boundaries required.');
            $total=Policy::creditUnits($p['credits']??null);if($total<1)throw new \DomainException('A positive explicit degree total is required.');
            if(!is_array($p['courses']??null)||!array_is_list($p['courses'])||!$p['courses'])throw new \DomainException('An explicit course inventory is required.');
            $physical=[];foreach(json_decode(file_get_contents(__DIR__.'/../../database/graduate/forensic-accounting-publication120.json'),true,512,JSON_THROW_ON_ERROR)['courses']as$c)$physical[$c['physical']['course_ID']]=$c['physical'];
            foreach($p['courses']as$c){
                $code=$c['code']??null;if(!is_string($code)||trim($code)===''||isset($courses[$code])||!is_string($c['title']??null)||trim($c['title'])===''||!is_string($c['description']??null)||strlen(trim($c['description']))<35)throw new \DomainException('Distinct exact course identities, titles and substantive descriptions required.');
                $units=Policy::creditUnits($c['credits']??null);$rule=self::nbCreditRule($c);
                if($units>800||$units!==Policy::creditUnits($rule['default']))throw new \DomainException('Each designed default course load must fit PT8 and match its explicit credit rule.');
                if(isset($c['sourceCreditRange'])&&(!is_array($c['sourceCreditRange'])||Policy::creditUnits($c['sourceCreditRange']['minimum']??null)!==Policy::creditUnits($rule['minimum'])||Policy::creditUnits($c['sourceCreditRange']['maximum']??null)!==Policy::creditUnits($rule['maximum'])))throw new \DomainException('Documented source credit ranges cannot be changed or relabelled as fixed-zero evidence.');
                if($units===0){
                    $fixedZero=isset($c['sourceCredits'])&&is_numeric($c['sourceCredits'])&&Policy::creditUnits($c['sourceCredits'])===0;
                    $participation=($c['participationOnlyForDegree']??null)===true&&Policy::creditUnits($rule['minimum'])===0&&Policy::creditUnits($rule['default'])===0&&Policy::creditUnits($rule['maximumProgramCredits'])===0;
                    $range=$c['sourceCreditRange']??null;$rangeZero=false;
                    if(is_array($range)&&$participation&&Policy::creditUnits($range['minimum']??null)===0&&Policy::creditUnits($range['maximum']??null)===Policy::creditUnits($rule['maximum'])){
                        foreach($c['sourceRefs']??[]as$ref)if(($ref['sourceId']??null)===($range['sourceId']??null)&&preg_match('/^[a-f0-9]{64}$/D',$ref['sha256']??'')&&!empty($range['pages'])&&!array_diff($range['pages'],$ref['pages']??[]))$rangeZero=true;
                    }
                    $proposal=$c['zeroCreditParticipationDesign']??null;$designedZero=str_starts_with($p['programKey'],'nb136:')&&$participation&&Policy::creditUnits($rule['maximum'])===0&&is_array($proposal)&&($proposal['status']??null)==='proposed-owner-adoption'&&($proposal['reference']??null)==='graduate136-doctoral-amendments'&&($proposal['sourceCreditsVerifiedZero']??null)===false&&($proposal['degreeApplicableCredits']??null)===0;
                    if(!$fixedZero&&!$rangeZero&&!$designedZero)throw new \DomainException('Zero default requires exact source-zero/range evidence or an explicit non-credit Northbridge136 participation amendment; unknown credits remain blocked.');
                }
                if(isset($c['sourceCredits'])&&is_numeric($c['sourceCredits'])&&Policy::creditUnits($c['sourceCredits'])!==$units)throw new \DomainException('A documented fixed source credit cannot be altered by the new-course default.');
                if(isset($physical[$code])){if($c['title']!==$physical[$code]['course_Name']||$units!==Policy::creditUnits($physical[$code]['course_Credits']))throw new \DomainException('The approved physical Forensic course title and credits must remain exact.');}
                $courses[$code]=$c;
            }
            $nodes=self::nbMilestones($p,$courses);
            foreach($courses as$c)foreach(['prerequisites','corequisites']as$f){if(!array_key_exists($f,$c)||!is_array($c[$f]))throw new \DomainException('Unknown graphs cannot become no-requirement rules.');self::nbGraph($c[$f],$courses,$nodes);}
            $visit=[];$done=[];$walk=function(string$key)use(&$walk,&$visit,&$done,$courses):void{
                if(isset($done[$key]))return;if(isset($visit[$key]))throw new \DomainException('Course prerequisite graph has a cycle.');$visit[$key]=true;
                foreach(self::nbGraphCourses($courses[$key]['prerequisites'])as$prior)$walk($prior);
                unset($visit[$key]);$done[$key]=true;
            };foreach(array_keys($courses)as$key)$walk($key);
            foreach($courses as$key=>$c){foreach(array_merge(self::nbGraphPermissions($c['prerequisites']),self::nbGraphPermissions($c['corequisites']))as$permission){if(in_array($key,self::nbMilestoneCourses($permission,$nodes),true))throw new \DomainException('A registration permission cannot depend on completing the course it authorizes.');}}
            [$requirements,$selected,$full]=self::nbRoute($p);
            $default=$p['defaultAlternative']??$p['requirements']['defaultAlternative']??null;
            if(($selected===null||$selected===$default)&&Policy::creditUnits($requirements['credits']??null)!==$total)throw new \DomainException('Programme and default route totals disagree.');
            $alternativeCourses=[];foreach($p['alternatives']??$p['requirements']['alternatives']??[]as$a){$ar=$a['requirements']??$a;$alternativeCourses=array_merge($alternativeCourses,$ar['required']??[]);foreach(array_merge($ar['electives']??[],$ar['researchRequirements']??[])as$q)$alternativeCourses=array_merge($alternativeCourses,$q['courses']??[]);}
            self::nbRequirementStructure($requirements,$courses,$nodes,$alternativeCourses);
            $allocation=self::nbCheckPath($full,$courses,$requirements,$nodes,16);
            $part=self::nbPartTime($full,$courses,$nodes);
            self::nbCheckPath($part,$courses,$requirements,$nodes,8);
            foreach($p['alternatives']??$p['requirements']['alternatives']??[]as$a){[$ar,,$ap]=self::nbRoute($p,$a['id']);self::nbRequirementStructure($ar,$courses,$nodes,$alternativeCourses);self::nbCheckPath($ap,$courses,$ar,$nodes,16);self::nbCheckPath(self::nbPartTime($ap,$courses,$nodes),$courses,$ar,$nodes,8);}
            $policy=$p['academicPolicies']??null;if(!is_array($policy)||($policy['framework']??null)!=='G01-G18-revised'||(float)($policy['minimumCareerGpa']??0)!==3.0||(float)($policy['minimumDegreeGpa']??0)!==3.0||($policy['fullTimeMaximum']??null)!==16||($policy['partTimeMaximum']??null)!==8||(float)($policy['minimumCoursePoints']??0)!==($p['degreeLevel']==='Masters'?2.0:3.0))throw new \DomainException('Settled G01-G18 career/degree GPA, degree separation and FT16/PT8 limits must remain exact.');
            $admission=self::nbAdmission($p,$selected);if(!is_array($admission)||!is_string($admission['previousDegree']??null)||!is_numeric($admission['minimumEntryGpa']??null)||$admission['minimumEntryGpa']<0||$admission['minimumEntryGpa']>4||!is_array($admission['requirements']??null)||!$admission['requirements']||($admission['noAutomaticWaiver']??null)!==true||($admission['personSpecificApprovalRequired']??null)!==true)throw new \DomainException('A complete explicit admission evidence contract is required.');
            foreach(['requirements','foundationRequirements','testRequirements']as$f){if(!is_array($admission[$f]??null)||!array_is_list($admission[$f]))throw new \DomainException('Typed admission and foundation/test requirements required.');foreach($admission[$f]as$a)if(!is_array($a)||!is_string($a['id']??null)||!is_bool($a['required']??null))throw new \DomainException('Admission requirements need exact identities and explicit required/optional states.');}
            if(($p['graduation']['automaticAward']??null)!==false||($p['graduation']['finalClearanceAuthority']??null)!=='separate-owner-approval-required'||!is_array($p['graduation']['requirements']??null)||!$p['graduation']['requirements'])throw new \DomainException('Degree requirement completion must remain separate from final clearance and award.');
            if(!is_array($p['northbridgeDecisions']??null)||!$p['northbridgeDecisions']||!is_array($p['sourceDepartures']??null)||!is_array($p['sourceRefs']??null))throw new \DomainException('Reference facts and Northbridge design provenance must remain explicit.');
            foreach($p['sourceRefs']as$ref){
                if(!is_array($ref)||!is_string($ref['sourceId']??$ref['id']??null)||!preg_match('/^[a-f0-9]{64}$/D',$ref['sha256']??''))throw new \DomainException('External source references require exact identities and artifact hashes.');
                if(isset($ref['pages'])){if(!is_array($ref['pages'])||!$ref['pages']||count(array_filter($ref['pages'],static fn($v)=>is_int($v)&&$v>0))!==count($ref['pages']))throw new \DomainException('PDF source references require exact page numbers.');}
                elseif(!is_string($ref['url']??null)||!str_starts_with($ref['url'],'https://')||!is_string($ref['section']??null)||trim($ref['section'])==='')throw new \DomainException('Web source references require their exact URL and reviewed section, not inferred catalogue pages.');
            }
            $warnings[]='Complete Northbridge design is not official external institutional certification or target-bound publication authority.';
        }catch(\DomainException|\TypeError|\ValueError $e){$errors[]=$e->getMessage();}
        return ['valid'=>!$errors,'designComplete'=>!$errors,'errors'=>$errors,'warnings'=>$warnings,'code'=>$p['code']??null,
            'credits'=>$requirements['credits']??$p['credits']??null,'courseCount'=>count($courses),'selectedAlternative'=>$selected,
            'fullTimePath'=>$full,'partTimePath'=>$part,'allocation'=>$allocation,
            'metadataPublicationAuthorized'=>false,'academicActivationAllowed'=>false,'recordsChanged'=>0];
    }

    /** Native immutable row definitions only: no PDO, registry, approval or writer. */
    public static function northbridgeNative(array$p,?array$identityMap=null):array
    {
        $map=$identityMap??[];if(isset($map['alternative']))$p['selectedAlternative']=$map['alternative'];
        $validation=self::validateNorthbridge($p);if(!$validation['valid'])throw new \DomainException(implode(' ',$validation['errors']));
        [$r,$alternative,$path]=self::nbRoute($p);$default=$p['defaultAlternative']??$p['requirements']['defaultAlternative']??null;
        $programKey=$map['programKey']??($p['programKey'].($alternative!==null&&$alternative!==$default?':route-'.$alternative:''));$source=$map['sourceId']??($programKey.':northbridge-design');
        $code=$map['programCode']??$p['code'];$policy=$map['policyKey']??($programKey.':g01-g18');$first=$map['firstTerm']??$p['firstTerm'];$last=array_key_exists('lastTerm',$map)?$map['lastTerm']:$p['lastTerm'];
        foreach([$programKey,$source,$code,$policy]as$key)if(!is_string($key)||trim($key)==='')throw new \DomainException('Exact native identity map required.');
        if(!is_int($first)||$first<1||$last!==null&&(!is_int($last)||$last<$first))throw new \DomainException('Native proposed effective bounds are invalid.');
        $references=$map['courseReferences']??[];if(!is_array($references)||array_diff(array_keys($references),array_column($p['courses'],'code')))throw new \DomainException('Existing-version references must identify exact local programme courses.');
        $keys=[];$ids=[];foreach($p['courses']as$c){$local=$c['code'];$reference=$references[$local]??null;
            if($reference!==null){if(!is_array($reference))throw new \DomainException('An exact existing-version reference is required.');$keys[$local]=$map['courseKeys'][$local]??($reference['version']['course_Key']??null);$ids[$local]=$map['physicalIds'][$local]??($reference['version']['relational_Course_ID']??null);}
            else{$keys[$local]=$map['courseKeys'][$local]??($programKey.':'.strtolower($local));$ids[$local]=$map['physicalIds'][$local]??($c['existingPhysicalCourseId']??$c['existingPhysicalId']??$local);}
        }
        if(count(array_unique($keys))!==count($keys)||count(array_unique($ids))!==count($ids))throw new \DomainException('Distinct course versions and physical identities required.');
        foreach(array_merge(array_values($keys),array_values($ids))as$key)if(!is_string($key)||trim($key)==='')throw new \DomainException('Exact physical and version identity map required.');
        $mk=static fn(string$key):string=>$map['milestoneKeys'][$key]??$key;
        $graph=function(array$g)use(&$graph,$keys,$mk):array{return match($g['type']){
            'none'=>['type'=>'none'],'course'=>['type'=>'course','courseKey'=>$keys[$g['courseKey']],'minimumPoints'=>(float)$g['minimumPoints']],
            'permission'=>['type'=>'permission','code'=>$mk($g['code'])],
            'all','any'=>['type'=>$g['type'],'items'=>array_map($graph,$g['items'])],
            default=>throw new \DomainException('Unsupported native academic graph.')};};
        $courses=[];$rules=[];$attributes=[];$minimums=[];$rawDesign=[];$versionReferences=[];$versionActions=[];
        foreach($p['courses']as$c){$local=$c['code'];$key=$keys[$local];$expected=['course_Key'=>$key,'relational_Course_ID'=>$ids[$local],'course_Code'=>$ids[$local],'title'=>$c['title'],'credits'=>$c['credits'],'degree_Level'=>$p['degreeLevel'],'catalog_Version'=>$p['catalogVersion'],'first_Term'=>$first,'last_Term'=>$last,'review_Status'=>'provisional','source_ID'=>$source,'prerequisites_JSON'=>$graph($c['prerequisites']),'corequisites_JSON'=>$graph($c['corequisites'])];
            if(isset($references[$local])){$ref=$references[$local];if(CoursePublication::versionAction($ref)!=='reference-existing')throw new \DomainException('The compiler cannot convert a proposed new version into an existing reference.');$view=CoursePublication::versionView($ref);$nativeCourses=array_column($p['courses'],null,'code');$nodes=self::nbMilestones($p,$nativeCourses);$known=array_fill_keys(array_values($keys),true);
                if(($view['course_Key']??null)!==$key||($view['relational_Course_ID']??null)!==$ids[$local]||($view['course_Code']??null)!==$ids[$local]||($view['degree_Level']??null)!==$p['degreeLevel']||Policy::creditUnits($view['credits']??null)!==Policy::creditUnits($c['credits'])||($view['title']??null)!==($map['referenceTitles'][$local]??$c['title'])||!CourseVersion::applies($view,$first))throw new \DomainException('The exact existing version differs in physical identity, credits, title, degree or effective applicability.');
                $canonical=static function(array$rule)use(&$canonical):array{$fields=match($rule['type']??null){'none'=>['type'],'course'=>['type','courseKey','minimumPoints'],'permission'=>['type','code'],'all','any'=>['type','items'],default=>[]};if(!$fields||array_diff(array_keys($rule),$fields)||array_diff($fields,array_keys($rule)))throw new \DomainException('Referenced graph has unsupported fields.');if(($rule['type']??null)==='course'){if(!is_string($rule['courseKey'])||!is_numeric($rule['minimumPoints']))throw new \DomainException('Referenced graph identity is invalid.');$rule['minimumPoints']=(float)$rule['minimumPoints'];}foreach($rule['items']??[]as$i=>$q)$rule['items'][$i]=$canonical($q);return$rule;};
                foreach(['prerequisites_JSON','corequisites_JSON']as$f)if(!is_array($view[$f]??null)||Identity::hash($canonical($view[$f]))!==Identity::hash($canonical($expected[$f])))throw new \DomainException('An existing shared version cannot silently replace the programme-specific entry graph.');
                $courses[]=$ref['version'];$versionReferences[$key]=$ref;$versionActions[$key]='reference-existing';
            }else{$courses[]=$expected;$versionActions[$key]='create-new';}
            $rules[$key]=self::nbCreditRule($c);$rawDesign[$key]=$c;
            if(isset($c['discipline']))$attributes[$key]['discipline']=$c['discipline'];
            if(isset($c['attributes'])&&is_array($c['attributes']))$attributes[$key]=array_merge($attributes[$key]??[],$c['attributes']);
            if(isset($c['minimumPoints']))$minimums[$key]=(float)$c['minimumPoints'];
        }
        $mapped=$r;$mapped['required']=array_map(static fn($k)=>$keys[$k],$r['required']);
        $mapped['electives']=array_map(static function($pool)use($keys){$pool['courses']=array_map(static fn($k)=>$keys[$k],$pool['courses']);return$pool;},$r['electives']);
        $mapped['residentOnlyCourseKeys']=array_map(static fn($k)=>$keys[$k],$r['residentOnlyCourseKeys']??[]);
        if(isset($r['capstone'])){$mapped['capstone']=$r['capstone'];$mapped['capstone']['courseKey']=$keys[$r['capstone']['courseKey']];$mapped['capstone']['evidence']=$mk($r['capstone']['evidence']);}
        $mapped['milestones']=array_map($mk,$r['milestones']??[]);$mapped['firstTerm']=$first;$mapped['academicActivationAllowed']=false;
        $mapped['courseCreditRules']=$rules;$mapped['courseAttributes']=$attributes;
        foreach($r['courseMinimumPoints']??[]as$key=>$value)$minimums[$keys[$key]]=(float)$value;
        foreach($p['academicPolicies']['programOverrides']??[]as$override)if(isset($override['courseKey'],$override['minimumPoints'])&&isset($keys[$override['courseKey']]))$minimums[$keys[$override['courseKey']]]=(float)$override['minimumPoints'];
        $mapped['courseMinimumPoints']=$minimums;
        $mapped['researchRequirements']=array_map(static function($q)use($keys){$q['courses']=array_map(static fn($k)=>$keys[$k],$q['courses']);return$q;},$r['researchRequirements']??[]);
        $mapped['constraints']=array_map(static function($q)use($keys,$mk){foreach(['courses','requiredCourses']as$f)if(isset($q[$f]))$q[$f]=array_map(static fn($k)=>$keys[$k],$q[$f]);if(isset($q['evidence']))$q['evidence']=$mk($q['evidence']);return$q;},$r['constraints']??[]);
        $allocated=$r['required'];foreach(array_merge($r['electives']??[],$r['researchRequirements']??[])as$q)$allocated=array_merge($allocated,$q['courses']);
        $mapped['catalogueOnlyCourseKeys']=array_values(array_map(static fn($k)=>$keys[$k],array_diff(array_keys($keys),$allocated)));
        unset($mapped['alternatives'],$mapped['defaultAlternative'],$mapped['conditionalMilestones'],$mapped['routeScopedMilestones']);
        $mapped['northbridgeDesignVersion']=$p['programKey'];$mapped['selectedAlternative']=$alternative;
        $milestones=[];foreach(self::nbMilestones($p,array_column($p['courses'],null,'code'))as$m){$m['code']=$mk($m['code']);$m['dependsOn']=array_map($mk,$m['dependsOn']);$m['requiredCourses']=array_map(static fn($k)=>$keys[$k],$m['requiredCourses']);if(isset($m['appliesWhenSelectedCourses']))$m['appliesWhenSelectedCourses']=array_map(static fn($k)=>$keys[$k],$m['appliesWhenSelectedCourses']);$milestones[]=$m;}
        $mapped['permissionDefinitions']=$milestones;
        $mapped['designSequence']=array_map(static fn($t)=>array_map(static fn($k)=>$keys[$k],$t),$path);
        $admission=self::nbAdmission($p,$alternative);$mapped['admissionRequirements']=$admission;if(isset($admission['entrySeason'])&&is_string($admission['entrySeason'])&&str_starts_with(strtolower(trim($admission['entrySeason'])),'fall'))$mapped['admissionRequirements']['allowedEntrySeasons']=['Fall'];$mapped['academicPolicies']=$p['academicPolicies'];
        $program=['program_Key'=>$programKey,'program_Code'=>$code,'program_Name'=>$p['name'],'award'=>$p['award'],'degree_Level'=>$p['degreeLevel'],'catalog_Version'=>$p['catalogVersion'],'track'=>$map['track']??$alternative??'standard','review_Status'=>'provisional','source_ID'=>$source,'policy_Key'=>$policy,'requirements_JSON'=>$mapped];
        $calculation=ProjectPolicy::calculation($p['degreeLevel']);$calculation['repeatableCourses']=array_filter($rules,static fn($rule)=>$rule['repeatable']);Policy::validate($calculation);
        return ['program'=>$program,'courses'=>$courses,'requirements'=>$mapped,'policy'=>$calculation,
            'metadata'=>['authority'=>'northbridge-design','sourceId'=>$source,'sourceRefs'=>$p['sourceRefs'],'northbridgeDecisions'=>$p['northbridgeDecisions'],'sourceDepartures'=>$p['sourceDepartures'],
                'courseDesigns'=>$rawDesign,'milestoneDefinitions'=>$milestones,'admissionPermissions'=>array_values(array_filter($milestones,static fn($m)=>($m['admissionPermission']??false)===true)),
                'admission'=>$admission,'graduation'=>$p['graduation'],'departmentId'=>$p['departmentId'],'sourceProgramCode'=>$p['code'],'sourceProgramKey'=>$p['programKey'],'selectedAlternative'=>$alternative,
                'courseKeys'=>$keys,'physicalIds'=>$ids,'versionReferences'=>$versionReferences,'versionActions'=>$versionActions,'fullTimePath'=>array_map(static fn($t)=>array_map(static fn($k)=>$keys[$k],$t),$path),
                'partTimePath'=>array_map(static fn($t)=>array_map(static fn($k)=>$keys[$k],$t),$validation['partTimePath']),
                'syntheticIdentityMapSupplied'=>$identityMap!==null,'metadataPublicationAuthorized'=>false,'academicActivationAllowed'=>false],
            'validation'=>$validation,'metadataPublicationAuthorized'=>false,'academicActivationAllowed'=>false,'recordsChanged'=>0];
    }

    private static function nbCreditRule(array$c):array
    {
        $r=$c['creditRule']??['minimum'=>$c['credits']??null,'maximum'=>$c['credits']??null,'default'=>$c['credits']??null,'repeatable'=>false,'maximumOccurrences'=>1,'maximumProgramCredits'=>$c['credits']??null];
        foreach(['minimum','maximum','default','maximumProgramCredits']as$f)if(!array_key_exists($f,$r)||Policy::creditUnits($r[$f])<0)throw new \DomainException('Complete nonnegative credit bounds are required.');
        if(!is_bool($r['repeatable']??null)||!is_int($r['maximumOccurrences']??null)||$r['maximumOccurrences']<1||Policy::creditUnits($r['minimum'])>Policy::creditUnits($r['default'])||Policy::creditUnits($r['default'])>Policy::creditUnits($r['maximum'])||Policy::creditUnits($r['maximumProgramCredits'])<Policy::creditUnits($r['default'])||!$r['repeatable']&&$r['maximumOccurrences']!==1)throw new \DomainException('Credit defaults, variable bounds and repeat limits disagree.');
        return$r;
    }
    private static function nbMilestones(array$p,array$courses):array
    {
        $nodes=[];if(!is_array($p['milestoneDefinitions']??null)||!array_is_list($p['milestoneDefinitions']))throw new \DomainException('Explicit programme milestone definitions required.');
        $definitions=$p['milestoneDefinitions'];
        foreach($p['admissionPermissions']??[]as$m){if(($m['academicActivationAllowed']??null)!==false)throw new \DomainException('Admission permission definitions cannot activate academic authority.');$m['approverRole']='Authorized Write Admin after exact person-specific admission/preparation review';$m['supervisionRequired']=false;$m['minimumHours']=null;$m['admissionPermission']=true;$definitions[]=$m;}
        foreach($definitions as$m){$key=$m['code']??null;if(!is_string($key)||trim($key)===''||isset($nodes[$key])||!is_array($m['dependsOn']??null)||!is_array($m['requiredCourses']??null)||array_diff($m['requiredCourses'],array_keys($courses))||!is_array($m['evidenceRequirements']??null)||!$m['evidenceRequirements']||!is_string($m['approverRole']??null)||trim($m['approverRole'])===''||!is_bool($m['supervisionRequired']??null)||($m['minimumHours']??null)!==null&&(!is_numeric($m['minimumHours'])||!is_finite((float)$m['minimumHours'])||$m['minimumHours']<0))throw new \DomainException('Complete exact milestone courses, evidence, supervision and authority design required.');$nodes[$key]=$m;}
        foreach(array_keys($nodes)as$key)self::nbMilestoneCourses($key,$nodes);
        return$nodes;
    }
    private static function nbMilestoneCourses(string$key,array$nodes,array$visiting=[]):array
    {
        if(!isset($nodes[$key])||isset($visiting[$key]))throw new \DomainException('Milestone references are unknown or cyclic.');$visiting[$key]=true;$courses=$nodes[$key]['requiredCourses'];foreach($nodes[$key]['dependsOn']as$prior)$courses=array_merge($courses,self::nbMilestoneCourses($prior,$nodes,$visiting));return array_values(array_unique($courses));
    }
    private static function nbGraph(array$g,array$courses,array$nodes,int$depth=0):void
    {
        if($depth>64)throw new \DomainException('Academic graph is too deep.');
        $fields=match($g['type']??null){'none'=>['type'],'course'=>['type','courseKey','minimumPoints'],'permission'=>['type','code'],'all','any'=>['type','items'],default=>[]};
        if(!$fields||array_diff(array_keys($g),array_merge($fields,['provenance','meaning']))||array_diff($fields,array_keys($g)))throw new \DomainException('Unsupported prerequisite/corequisite fields cannot be silently discarded.');
        switch($g['type']??null){case'none':return;case'course':if(!is_string($g['courseKey']??null)||!isset($courses[$g['courseKey']])||!is_numeric($g['minimumPoints']??null)||!is_finite((float)$g['minimumPoints'])||$g['minimumPoints']<0||$g['minimumPoints']>4)throw new \DomainException('Prerequisite/corequisite course or minimum grade is invalid.');return;
            case'permission':if(!is_string($g['code']??null)||!isset($nodes[$g['code']]))throw new \DomainException('A permission needs an exact designed evidence milestone.');return;
            case'all':case'any':if(!is_array($g['items']??null)||!array_is_list($g['items'])||!$g['items'])throw new \DomainException('Nonempty explicit AND/OR graph required.');foreach($g['items']as$q){if(!is_array($q))throw new \DomainException('Typed graph required.');self::nbGraph($q,$courses,$nodes,$depth+1);}return;
            default:throw new \DomainException('Unknown graph is not evidence of no requirements.');}
    }
    private static function nbGraphCourses(array$g):array
    {
        if(($g['type']??null)==='course')return[$g['courseKey']];$r=[];foreach($g['items']??[]as$q)$r=array_merge($r,self::nbGraphCourses($q));return array_values(array_unique($r));
    }
    private static function nbGraphPermissions(array$g):array
    {
        if(($g['type']??null)==='permission')return[$g['code']];$r=[];foreach($g['items']??[]as$q)$r=array_merge($r,self::nbGraphPermissions($q));return array_values(array_unique($r));
    }
    private static function nbSatisfied(array$g,array$done,array$concurrent,array$nodes):bool
    {
        return match($g['type']){'none'=>true,'course'=>isset($done[$g['courseKey']])||isset($concurrent[$g['courseKey']]),
            'permission'=>!array_diff(self::nbMilestoneCourses($g['code'],$nodes),array_keys($done)),
            'all'=>!in_array(false,array_map(static fn($q)=>self::nbSatisfied($q,$done,$concurrent,$nodes),$g['items']),true),
            'any'=>in_array(true,array_map(static fn($q)=>self::nbSatisfied($q,$done,$concurrent,$nodes),$g['items']),true),default=>false};
    }
    private static function nbRoute(array$p,?string$alternative=null):array
    {
        $r=$p['requirements']??[];$selected=$alternative??$p['selectedAlternative']??$p['defaultAlternative']??$r['defaultAlternative']??null;$path=$p['sequence']??[];$alternatives=$p['alternatives']??$r['alternatives']??[];
        if($alternatives){$found=array_values(array_filter($alternatives,static fn($a)=>($a['id']??null)===$selected));if(count($found)!==1)throw new \DomainException('Select one exact curriculum alternative.');$a=$found[0];$ar=$a['requirements']??$a;foreach(['credits','required','electives','residentCredits','residentOnlyCourseKeys','capstone','milestones','researchRequirements','constraints']as$f)if(array_key_exists($f,$ar))$r[$f]=$ar[$f];$path=$a['sequence']??$path;}
        $selectedCourses=[];foreach($path as$term)if(is_array($term))$selectedCourses=array_merge($selectedCourses,$term);
        $allowed=[];foreach($p['milestoneDefinitions']??[]as$m){if(isset($m['appliesToAlternatives'])&&!in_array($selected,$m['appliesToAlternatives'],true))continue;if(isset($m['appliesWhenSelectedCourses'])&&!array_intersect($m['appliesWhenSelectedCourses'],$selectedCourses))continue;$allowed[]=$m['code'];}
        $r['milestones']=array_values(array_intersect($r['milestones']??[],$allowed));return[$r,$selected,$path];
    }
    private static function nbAdmission(array$p,?string$alternative):array
    {
        foreach($p['alternatives']??$p['requirements']['alternatives']??[]as$a)if(($a['id']??null)===$alternative&&array_key_exists('admission',$a))return$a['admission'];
        return$p['admission']??[];
    }
    private static function nbRequirementStructure(array$r,array$courses,array$nodes,array$alternativeCourses=[]):void
    {
        foreach(['required','electives','researchRequirements']as$f)if(!is_array($r[$f]??[])||!array_is_list($r[$f]??[]))throw new \DomainException('Typed course/research requirements required.');
        $required=$r['required']??[];if(count(array_unique($required))!==count($required)||array_diff($required,array_keys($courses)))throw new \DomainException('Exact distinct required courses needed.');
        foreach($r['electives']??[]as$pool)if(!is_string($pool['id']??null)||!is_int($pool['count']??null)||$pool['count']<1||!is_array($pool['courses']??null)||$pool['count']>count($pool['courses'])||count(array_unique($pool['courses']))!==count($pool['courses'])||array_diff($pool['courses'],array_keys($courses))||array_intersect($pool['courses'],$required))throw new \DomainException('Exact elective pools cannot reuse required courses or unknown identities.');
        foreach($r['researchRequirements']??[]as$q){if(!is_string($q['id']??null)||!is_array($q['courses']??null)||!$q['courses']||array_diff($q['courses'],array_keys($courses))||!is_int($q['minimumOccurrences']??null)||$q['minimumOccurrences']<1||Policy::creditUnits($q['minimumCredits']??null)<0||Policy::creditUnits($q['maximumCredits']??null)<Policy::creditUnits($q['minimumCredits']))throw new \DomainException('Exact research credit and occurrence bounds required.');if($q['minimumOccurrences']>count($q['courses'])){foreach($q['courses']as$key)if(!self::nbCreditRule($courses[$key])['repeatable'])throw new \DomainException('Repeated research must use an explicit repeatable course rule.');}}
        if(array_diff($r['milestones']??[],array_keys($nodes))||array_diff($r['residentOnlyCourseKeys']??[],array_keys($courses))||Policy::creditUnits($r['residentCredits']??null)>Policy::creditUnits($r['credits']??null))throw new \DomainException('Residency and milestone references disagree.');
        if(isset($r['capstone'])&&(!in_array($r['capstone']['courseKey']??null,$required,true)||!isset($nodes[$r['capstone']['evidence']??''])))throw new \DomainException('Capstone must be exact required course and completion evidence.');
        foreach($r['courseMinimumPoints']??[]as$key=>$v)if(!isset($courses[$key])||!is_numeric($v)||$v<0||$v>4)throw new \DomainException('Invalid course-specific minimum grade.');
        $used=$required;foreach($r['electives']??[]as$q)$used=array_merge($used,$q['courses']);foreach($r['researchRequirements']??[]as$q)$used=array_merge($used,$q['courses']);
        foreach($courses as$key=>$c)if(!in_array($key,$used,true)&&!in_array($key,$alternativeCourses,true)&&empty($c['catalogueOnly'])&&empty($c['alternativeOnly']))throw new \DomainException('Unallocated course inventory needs an explicit catalogue-only or alternative-only explanation.');
    }
    private static function nbCheckPath(array$path,array$courses,array$r,array$nodes,int$maximum):array
    {
        if(!array_is_list($path)||!$path)throw new \DomainException('An explicit feasible sequence is required.');$done=[];$counts=[];$total=0;$flat=[];
        foreach($path as$term){if(!is_array($term)||!array_is_list($term)||!$term||count(array_unique($term))!==count($term)||array_diff($term,array_keys($courses)))throw new \DomainException('Each term needs distinct exact course identities.');$load=0;$concurrent=array_fill_keys($term,true);
            foreach($term as$key){$c=$courses[$key];$rule=self::nbCreditRule($c);$counts[$key]=($counts[$key]??0)+1;if($counts[$key]>$rule['maximumOccurrences']||!$rule['repeatable']&&$counts[$key]>1)throw new \DomainException('Course occurrence exceeds its credit/repeat rule.');if(!self::nbSatisfied($c['prerequisites'],$done,[],$nodes)||!self::nbSatisfied($c['corequisites'],$done,$concurrent,$nodes))throw new \DomainException('Sequence violates a prerequisite, corequisite or evidence-before-course boundary: '.$key);$load+=Policy::creditUnits($c['credits']);$flat[]=$key;}
            if($load>$maximum*100)throw new \DomainException('Sequence exceeds FT16/PT8 maximum.');$total+=$load;foreach($term as$key)$done[$key]=true;
        }
        if($total!==Policy::creditUnits($r['credits']))throw new \DomainException('Sequence credits differ from the exact degree total.');
        foreach($counts as$key=>$count)if(Policy::creditUnits($courses[$key]['credits'])*$count>Policy::creditUnits(self::nbCreditRule($courses[$key])['maximumProgramCredits']))throw new \DomainException('Research/course programme-credit maximum exceeded.');
        if(array_diff($r['required'],array_keys($done)))throw new \DomainException('Sequence omits a required course.');
        $available=array_values(array_diff(array_keys($done),$r['required']));$slots=[];foreach($r['electives']as$q)for($i=0;$i<$q['count'];$i++)$slots[]=$q['courses'];$matched=[];
        $match=function(int$slot,array&$visited)use(&$match,&$matched,$slots,$available):bool{foreach($slots[$slot]as$key){if(!in_array($key,$available,true)||isset($visited[$key]))continue;$visited[$key]=true;if(!isset($matched[$key])||$match($matched[$key],$visited)){$matched[$key]=$slot;return true;}}return false;};foreach(array_keys($slots)as$slot){$visited=[];if(!$match($slot,$visited))throw new \DomainException('Elective pools have no distinct allocation in the chosen sequence.');}
        foreach($r['researchRequirements']??[]as$q){$units=0;$occurrences=0;foreach($q['courses']as$key){$occurrences+=$counts[$key]??0;$units+=($counts[$key]??0)*Policy::creditUnits($courses[$key]['credits']);}if($units<Policy::creditUnits($q['minimumCredits'])||$units>Policy::creditUnits($q['maximumCredits'])||$occurrences<$q['minimumOccurrences'])throw new \DomainException('Research sequence fails exact credit/occurrence bounds.');}
        foreach($r['constraints']??[]as$q){$scope=($q['allocationRole']??'all')==='elective'?array_keys($matched):array_keys($done);if($q['type']==='category-count'){$categories=[];foreach($scope as$key){$value=$courses[$key][$q['attribute']]??$courses[$key]['attributes'][$q['attribute']]??null;if(!is_string($value)||$value==='')throw new \DomainException('Curriculum breadth needs explicit course categories.');$categories[$value]=($categories[$value]??0)+1;}if(count($categories)<$q['minimumDistinct']||max($categories)>$q['maximumPerCategory'])throw new \DomainException('Chosen path fails exact breadth constraints.');}
            elseif($q['type']==='reviewed-course-selection'){if(count($scope)<($q['minimumCourses']??PHP_INT_MAX)||!isset($nodes[$q['evidence']??'']))throw new \DomainException('Thematic requirement needs exact reviewed course selection evidence.');}
            else throw new \DomainException('Unsupported Northbridge curriculum constraint cannot be silently ignored.');}
        return['credits'=>$total/100,'courses'=>array_keys($done),'occurrences'=>$counts,'electiveAllocation'=>array_keys($matched),'terms'=>count($path)];
    }
    private static function nbPartTime(array$full,array$courses,array$nodes):array
    {
        $pending=[];foreach($full as$term)foreach($term as$key)$pending[]=$key;$done=[];$path=[];$guard=0;
        while($pending){if(++$guard>500)throw new \DomainException('Part-time sequence is unreachable.');$term=[];$indexes=[];$load=0;
            foreach($pending as$i=>$key){if(isset($indexes[$i]))continue;$bundle=[$key];$changed=true;while($changed){$changed=false;foreach($bundle as$member)foreach(self::nbGraphCourses($courses[$member]['corequisites'])as$co)if(!isset($done[$co])&&!in_array($co,$bundle,true)){$bundle[]=$co;$changed=true;}}
                $bundleIndexes=[];$bundleLoad=0;$valid=true;foreach($bundle as$member){$matches=array_keys($pending,$member,true);$pick=null;foreach($matches as$j)if(!isset($indexes[$j])&&!isset($bundleIndexes[$j])){$pick=$j;break;}if($pick===null||in_array($member,$term,true)){$valid=false;break;}$bundleIndexes[$pick]=true;$bundleLoad+=Policy::creditUnits($courses[$member]['credits']);}
                if(!$valid||$load+$bundleLoad>800)continue;$concurrent=array_fill_keys(array_merge($term,$bundle),true);
                foreach($bundle as$member)if(!self::nbSatisfied($courses[$member]['prerequisites'],$done,[],$nodes)||!self::nbSatisfied($courses[$member]['corequisites'],$done,$concurrent,$nodes)){$valid=false;break;}
                if(!$valid)continue;$term=array_merge($term,$bundle);$indexes+=$bundleIndexes;$load+=$bundleLoad;
            }
            if(!$term)throw new \DomainException('No feasible PT8 path exists under the explicit prerequisite/corequisite rules.');$path[]=$term;foreach($term as$key)$done[$key]=true;$pending=array_values(array_filter($pending,static fn($v,$i)=>!isset($indexes[$i]),ARRAY_FILTER_USE_BOTH));
        }return$path;
    }

    /** Test-only abstract requirements: draft keys cannot be actual published identities. */
    public static function abstractRequirements(array$p):array
    {
        $key=static fn($k)=>'draft126:'.$p['designId'].':'.$k;
        return ['credits'=>$p['credits'],'required'=>array_map($key,$p['requirements']['required']),'electives'=>array_map(static fn($pool)=>['count'=>$pool['count'],'courses'=>array_map($key,$pool['courses'])],$p['requirements']['electives']),'residentCredits'=>$p['residency']['minimum'],'residentOnlyCourseKeys'=>array_map($key,$p['residency']['residentOnlyCourses']),'milestones'=>$p['requirements']['milestones']];
    }
}
