<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';
require_once __DIR__.'/ProjectPolicy.php';
require_once __DIR__.'/MilestoneGraph.php';

/** Pure CS source-design mechanics. This class never certifies an academic result. */
final class CsDoctoralDesign
{
    public const PROGRAM='NB-PHD-CS';
    public const SOURCE='sbu-cs-handbook-fall2025-rev20260713';
    public const SOURCE_HASH='3932ad23edda71b33b0a19f80375377b907e9bb70cb84f82923ba7e4ec4eb6f1';
    private const BREADTH=[
        'Theory'=>['CSE512','CSE526','CSE540','CSE541','CSE547','CSE548','CSE549'],
        'Systems'=>['CSE502','CSE504','CSE506','CSE508','CSE509','CSE532','CSE534','CSE535'],
        'Information and Intelligent Systems'=>['CSE505','CSE519','CSE525','CSE527','CSE528','CSE537','CSE538','CSE564'],
    ];
    private const PAGE_HASHES=[1=>'9a693a1daf6adaa6bc7fcfb1c5fe0d56f5092a82820bbab7ec22d9e479ff806e',4=>'e85343255add67d85a18dad4971cf7483c2aeb17f1964da755be0e4b77f249f8',5=>'f065fc53bfc6054bdce5442b0829bde6be12a32fc2e0d4fc91fef244aa73f796',6=>'e6a553f58f8a1da14031546c398326acc6893c7cceeae28e8625e01e33336e51',11=>'10e0b7cccfcad76cc33840778e8827b8dc773e8ffb9a0bb68c135899b317ecef',12=>'7a1468ee676ecf0ed3e7ba119036f8fa4acf392a476c88173b144377781e5260',13=>'45eef5ca863a18a10a37288d7c3115619fc3ac2f8af7cc1f885808e7a5dbdb59',14=>'2902d77072dedcd662dc480b55e5d0638b5f05314b178529d8cad4917d8646e3',15=>'4459414c56f7539b4888dce66b7466e2b38ddfe0c46d1ad6dbee3f8574bda362',16=>'d6e8d14a9068f957f1e39633ff8f906393de885d356974acd97bebec5b641b08',17=>'5fe805c8595da0e2e4574ef537b15abeea8fcd462b2f2597b42f047a6ce29d02',18=>'2fb75b3edcab36238d446fbb999b0c79ddc55f69ee16640981f59edc5eea38d7',19=>'6f06b78a0930ad7a2592bfae23ee6474fa6a937af7d2244ac0527ee3c4452f09',20=>'8cf64a13edfb690fb5b615755df48439c7970b96f18cf8a6792c724e9e27dff5',21=>'74097eb7e234f38089f31c00805f0d6fb2a77ba4f3c85b08fcbf2ed26b3b1132',22=>'3d5acf0598389f1c3cd9340222f9b72940cdb70d94d3147686627a0b23142fb5',23=>'928b37906cabee363fc3329404ff1c3802ad6c704a09d5eab7f8ebbe542ffa88',24=>'78e1fcc4bc8923f5fe82a8f301494c5a2405fac1380ab5d82e45845a90553f76'];
    private static function hash(mixed $v):bool { return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1; }
    private static function physicalId(mixed $v):bool
    {
        return is_string($v)&&trim($v)===$v&&trim($v)!==''&&preg_match('/\A[^\x00-\x1F\x7F]{1,20}\z/uD',$v)===1;
    }
    public static function sourceContract():array
    {
        return ['programCode'=>self::PROGRAM,'degreeLevel'=>'PhD','sourceId'=>self::SOURCE,'sourceHash'=>self::SOURCE_HASH,
            'sourceEdition'=>'Fall 2025 Edition; revision 2026-07-13','sourceUrl'=>'https://www.cs.stonybrook.edu/_media/academics/handbook.pdf',
            'spring2027EditionCertified'=>false,'pageHashes'=>self::PAGE_HASHES,'breadth'=>self::BREADTH,
            'qualifierCourses'=>5,'qualifierMinimumGrade'=>'A-','minimumBreadthCourses'=>3,'maximumOtherCourses'=>2,
            'courseworkSubtotalCredits'=>20,'maximumSeminarInternshipCredits'=>5,'sourceCourseworkMinimumGrade'=>'C',
            'northbridgePhDMinimumGradeOverrideApproved'=>false,'totalDegreeCredits'=>null,'residentCreditMinimum'=>null,
            'researchSeminar'=>['courseCode'=>'CSE600','distinctSemesters'=>2,'when'=>'First PhD year; reviewed timing evidence required','countsInCourseworkSubtotal'=>false],
            'milestoneDependencies'=>['rpe'=>[],'candidacy'=>['qualifier','coursework','rpe'],'thesis-proposal'=>['candidacy'],'dissertation-defense'=>['candidacy','thesis-proposal']],
            'academicActivationAllowed'=>false,'academicRequirementsCertified'=>false];
    }
    private static function area(string $code):?string
    {
        foreach(self::BREADTH as $area=>$codes)if(in_array($code,$codes,true))return $area;
        return null;
    }
    /** Numeric ranges constrain an already reviewed exact mapping; they are never an allowlist. */
    private static function otherScope(string $code):bool
    {
        if(!preg_match('/^CSE([0-9]{3})$/D',$code,$m))return false;$n=(int)$m[1];
        return $n>=601&&$n<=638||$n>=500&&$n<=599&&!in_array($n,[500,522,523,524],true)&&!($n>=580&&$n<=599);
    }
    private static function courseworkScope(array $m):bool
    {
        if(in_array($m['courseCode'],['CSE522','CSE523','CSE524','CSE593','CSE599','CSE600','CSE698','CSE699','CSE700','CSE701'],true))return false;
        if(preg_match('/^CSE(58[0-9])$/D',$m['courseCode']))return false;
        return in_array($m['kind'],['lecture','special-topic','seminar','internship'],true);
    }
    private static function state(int|float $value,int|float $minimum,bool $unknown):string
    {
        return $unknown?'review-required':($value>=$minimum?'completed':'incomplete');
    }
    /**
     * Mapping review hashes are external engineering inputs, not form-created academic approvals.
     * Real-record input remains review-required even when a numeric source subset is satisfied.
     */
    public static function evaluate(array $scope,array $facts):array
    {
        if(($scope['programCode']??null)!==self::PROGRAM||($scope['degreeLevel']??null)!=='PhD'
            ||!is_string($scope['programVersion']??null)||trim($scope['programVersion'])===''||!self::hash($scope['programVersionHash']??null)
            ||($scope['sourceId']??null)!==self::SOURCE||($scope['sourceHash']??null)!==self::SOURCE_HASH
            ||($scope['sourceEdition']??null)!=='Fall 2025 Edition; revision 2026-07-13'||($scope['spring2027EditionCertified']??null)!==false
            ||($scope['academicActivationAllowed']??null)!==false||($scope['metadataPublicationAllowed']??null)!==false
            ||($scope['pageHashes']??null)!==self::PAGE_HASHES)throw new \DomainException('Exact non-activating Computer Science PhD handbook scope is required.');
        $mode=$scope['mode']??null;if(!in_array($mode,['isolated-synthetic-source-mechanics','read-only-source-review'],true))throw new \DomainException('Explicit source-review scope is required.');
        $synthetic=$mode==='isolated-synthetic-source-mechanics'&&($facts['synthetic']??null)===true;
        if($mode==='isolated-synthetic-source-mechanics'&&!$synthetic)throw new \DomainException('Synthetic source mechanics must not accept real-record facts.');
        if(($facts['programVersion']??null)!==$scope['programVersion']||($facts['programVersionHash']??null)!==$scope['programVersionHash'])throw new \DomainException('Facts must match the exact reviewed proposed version.');
        $reviewed=$scope['reviewedMappingHashes']??null;$mappings=$scope['courseMappings']??null;
        if(!is_array($reviewed)||!array_is_list($reviewed)||!is_array($mappings)||!array_is_list($mappings))throw new \DomainException('Exact version-bound course mapping review is required.');
        foreach($reviewed as $hash)if(!self::hash($hash))throw new \DomainException('Malformed external mapping review hash.');
        $byVersion=[];$physical=[];$codeIdentity=[];
        foreach($mappings as $m){
            if(!is_array($m)||!is_string($m['courseVersionKey']??null)||trim($m['courseVersionKey'])===''||isset($byVersion[$m['courseVersionKey']])
                ||($m['programVersion']??null)!==$scope['programVersion']||($m['programVersionHash']??null)!==$scope['programVersionHash']
                ||!self::hash($m['courseVersionHash']??null)||!self::physicalId($m['physicalCourseId']??null)||!self::hash($m['physicalDefinitionHash']??null)
                ||!is_string($m['courseCode']??null)||!preg_match('/^CSE[0-9]{3}$/D',$m['courseCode'])
                ||!in_array($m['kind']??null,['lecture','special-topic','seminar','internship','research','independent-study','teaching','bridge'],true)
                ||!in_array($m['gradingBasis']??null,['letter','s-u','p-nc'],true)||!is_bool($m['otherQualifierReviewed']??null)||($m['sourceHash']??null)!==self::SOURCE_HASH
                ||!array_key_exists('credits',$m)||$m['credits']!==null&&(!is_int($m['credits'])&&!is_float($m['credits'])||!is_finite((float)$m['credits'])||$m['credits']<0)
                ||!array_key_exists('firstTerm',$m)||$m['firstTerm']!==null&&(!is_int($m['firstTerm'])||$m['firstTerm']<1)
                ||!array_key_exists('lastTerm',$m)||$m['lastTerm']!==null&&(!is_int($m['lastTerm'])||$m['firstTerm']===null||$m['lastTerm']<$m['firstTerm'])
                ||!in_array(Identity::hash($m),$reviewed,true))throw new \DomainException('Course identity, version, source, credits or external review differs.');
            $id=$m['physicalCourseId'];$code=$m['courseCode'];
            if(isset($physical[$id])&&$physical[$id]!==$code||isset($codeIdentity[$code])&&$codeIdentity[$code]!==$id)throw new \DomainException('Course codes cannot substitute or duplicate exact physical identities.');
            $physical[$id]=$code;$codeIdentity[$code]=$id;$byVersion[$m['courseVersionKey']]=$m;
        }
        $attempts=$facts['attempts']??null;if(!is_array($attempts)||!array_is_list($attempts))throw new \DomainException('Explicit recorded attempt list is required.');
        $points=ProjectPolicy::definition()['gradePoints'];$valid=[];$seen=[];$uncertain=false;$rejected=0;
        foreach($attempts as $a){
            if(!is_array($a)||!is_string($a['attemptId']??null)||trim($a['attemptId'])===''||isset($seen[$a['attemptId']]))throw new \DomainException('Distinct exact attempt receipts are required.');$seen[$a['attemptId']]=true;
            $m=is_string($a['courseVersionKey']??null)?($byVersion[$a['courseVersionKey']]??null):null;
            if(!$m||($a['physicalCourseId']??null)!==$m['physicalCourseId']||($a['physicalDefinitionHash']??null)!==$m['physicalDefinitionHash']
                ||($a['courseVersionHash']??null)!==$m['courseVersionHash']||($a['courseCode']??null)!==$m['courseCode']
                ||!is_int($a['termId']??null)||$m['firstTerm']===null||$a['termId']<$m['firstTerm']||$m['lastTerm']!==null&&$a['termId']>$m['lastTerm']
                ||$m['credits']===null||!is_int($a['credits']??null)&&!is_float($a['credits']??null)||!is_finite((float)$a['credits'])||(float)$a['credits']!==(float)$m['credits']){$uncertain=true;$rejected++;continue;}
            if(($a['academicallyCompleted']??null)!==true||($a['finalGrade']??null)!==true||!self::hash($a['registrarEvidenceHash']??null)
                ||!is_string($a['grade']??null)){$uncertain=true;continue;}
            $basis=$m['gradingBasis'];$grade=$a['grade'];
            if($basis==='letter'&&!array_key_exists($grade,$points)||$basis==='s-u'&&!in_array($grade,['S','U'],true)||$basis==='p-nc'&&!in_array($grade,['P','S','NC'],true)){$uncertain=true;continue;}
            $a['mapping']=$m;$a['points']=$basis==='letter'?$points[$grade]:null;$a['sourcePass']=$basis==='letter'?$a['points']>=2.0:in_array($grade,['P','S'],true);$valid[]=$a;
        }
        $byPhysical=[];foreach($valid as $a)$byPhysical[$a['physicalCourseId']][]=$a;
        $qualifiers=[];$areas=[];$other=[];$coursework=0.0;$restricted=0.0;$seminarTerms=[];$repeatReview=false;
        foreach($byPhysical as $id=>$rows){
            $m=$rows[0]['mapping'];$code=$m['courseCode'];
            if($code==='CSE600'){
                foreach($rows as $a)if($a['sourcePass'])$seminarTerms[$a['termId']]=true;
                continue;
            }
            if(count($rows)>1){$repeatReview=true;continue;}
            $a=$rows[0];$area=self::area($code);
            if($a['points']!==null&&$a['points']>=3.7&&$m['kind']==='lecture'){
                if($area!==null){$qualifiers[]=$id;$areas[$area]=($areas[$area]??0)+1;}
                elseif($m['otherQualifierReviewed']&&self::otherScope($code)){$other[]=$id;}
            }
            if($a['sourcePass']&&self::courseworkScope($m)){
                if(in_array($m['kind'],['seminar','internship'],true))$restricted+=(float)$a['credits'];else $coursework+=(float)$a['credits'];
            }
        }
        $eligibleQualifierCount=count($qualifiers)+min(2,count($other));$courseworkUsed=$coursework+min(5.0,$restricted);
        $unknown=$uncertain||$repeatReview||!$synthetic;
        $breadth=0;foreach(array_keys(self::BREADTH)as $area)if(($areas[$area]??0)>0)$breadth++;
        $checks=[
            'qualifier-distinct-courses'=>self::state($eligibleQualifierCount,5,$unknown),
            'qualifier-breadth'=>self::state($breadth,3,$unknown),
            'coursework-subtotal'=>self::state($courseworkUsed,20,$unknown),
            'research-seminar-occurrences'=>self::state(count($seminarTerms),2,$unknown),
            'research-seminar-first-year'=>'review-required','teaching-practicum'=>'review-required','rpe'=>'review-required','thesis-proposal'=>'review-required',
        ];
        $milestoneResult=null;
        if(isset($scope['milestoneGraph'])){
            $g=$scope['milestoneGraph'];if(!is_array($g))throw new \DomainException('Exact source milestone graph required.');MilestoneGraph::validate($g);
            if($g['programKey']!==$scope['programVersion']||$g['programVersion']!==$scope['programVersion']||$g['degreeLevel']!=='PhD'
                ||array_keys($g['sourcePins'])!==[self::SOURCE]||$g['sourcePins'][self::SOURCE]['sha256']!==self::SOURCE_HASH)throw new \DomainException('Milestones must match the exact CS source version.');
            foreach($g['sourcePins'][self::SOURCE]['pageHashes']as $page=>$hash)if((self::PAGE_HASHES[$page]??null)!==$hash)throw new \DomainException('CS milestone page evidence differs.');
            $sourceEdges=self::sourceContract()['milestoneDependencies'];
            foreach($g['nodes']as $node)if(array_key_exists($node['id'],$sourceEdges)){
                $expected=$sourceEdges[$node['id']];$actual=$node['dependsOn'];sort($expected);sort($actual);
                if($actual!==$expected)throw new \DomainException('Known CS milestones must preserve their exact source-defined dependencies.');
            }
            $ctx=$facts['milestoneContext']??[];$receipts=$facts['milestoneReceipts']??[];
            if(!is_array($ctx)||!is_array($receipts)||($ctx['programVersionHash']??null)!==$scope['programVersionHash'])throw new \DomainException('Exact milestone review context required.');
            $milestoneResult=MilestoneGraph::evaluate($g,$ctx,$receipts);
            foreach(['teaching-practicum','rpe','thesis-proposal']as $id)if(isset($milestoneResult['checks'][$id]))$checks[$id]=$synthetic?($milestoneResult['checks'][$id]['status']??'review-required'):'review-required';
        }
        return ['kind'=>'computer-science-doctoral-source-design','status'=>'review-required','sourceMechanicsOnly'=>true,'syntheticMechanics'=>$synthetic,
            'sourceEdition'=>'Fall 2025 Edition; revision 2026-07-13','spring2027EditionCertified'=>false,'sourceHash'=>self::SOURCE_HASH,
            'programCode'=>self::PROGRAM,'programVersion'=>$scope['programVersion'],'checks'=>$checks,
            'qualifier'=>['breadthCourseCount'=>count($qualifiers),'breadthAreasCovered'=>$breadth,'eligibleOtherCourseCount'=>count($other),'otherCoursesAllocated'=>min(2,count($other)),'distinctCoursesAllocated'=>$eligibleQualifierCount],
            'coursework'=>['regularCredits'=>$coursework,'seminarInternshipCreditsObserved'=>$restricted,'seminarInternshipCreditsAllocated'=>min(5.0,$restricted),'subtotalCreditsAllocated'=>$courseworkUsed,'sourceMinimumGrade'=>'C','northbridgePhDMinimumGradeOverrideApproved'=>false],
            'researchSeminarDistinctTerms'=>count($seminarTerms),'rejectedAttemptCount'=>$rejected,'repeatReviewRequired'=>$repeatReview,'milestoneResult'=>$milestoneResult,
            'totalDegreeCredits'=>null,'residentCreditMinimum'=>null,'gpa'=>null,'earnedCredits'=>null,'academicRequirementsCertified'=>false,'formalClearance'=>'review-required','graduationReady'=>false,
            'metadataPublicationAllowed'=>false,'academicActivationAllowed'=>false,'registrationAllowed'=>false,'recordsChanged'=>0,
            'reviewReasons'=>['This current departmental handbook does not certify Spring 2027 catalogue applicability.','Programme-specific grade, repeat, supervision and timing adoption remains separate from source mechanics.','A 20-credit coursework subtotal is not an overall PhD credit total.','Research, teaching, RPE, candidacy, proposal and final clearance need distinct reviewed evidence.']];
    }
}
