<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';require_once __DIR__.'/ProjectPolicy.php';
/** Validates a non-executable proposal. A successful review never publishes a programme. */
final class PilotPacket
{
    public static function review(array $p,array $reference):array
    {
        if(($p['status']??null)!=='proposal'||($p['activationAllowed']??null)!==false||($p['department']['approval']??null)!=='owner-decision-required'||($p['department']['proposedId']??null)!==2||($p['program']['effectiveTermProposed']??null)!==4054||!empty($p['studentAssignments'])||!empty($p['admissionPackets'])||!empty($p['createdPhysicalCourses']))throw new \DomainException('Unapproved department/programme authority cannot be fabricated.');
        if(($p['program']['name']??null)!=='Forensic Accounting, M.S.'||($p['program']['award']??null)!=='MS'||($p['program']['degreeLevel']??null)!=='Masters'||($p['program']['code']??null)!=='OW-FA-MS'||($p['program']['track']??null)!=='standard'||($p['program']['proposedVersion']??null)!=='nb-fa-ms:2026-2027:project-r1'||($p['program']['effectiveTerm']??null)!==null)throw new \DomainException('Exact proposed degree identity differs.');
        if(($p['program']['credits']??null)!==30||count($p['courses']??[])!==13||count($p['required']??[])!==9||count($p['electives']['courses']??[])!==4||($p['electives']['count']??null)!==1)throw new \DomainException('Exact nine-plus-one/30-credit membership requires review.');
        $supported=['BU7561'=>['type'=>'course','code'=>'BU7560','minimumGrade'=>'C'],'BU7562'=>['type'=>'course','code'=>'BU7560','minimumGrade'=>'C'],'BU7563'=>['type'=>'course','code'=>'BU7560','minimumGrade'=>'C'],'BU7567'=>['type'=>'all','items'=>[['type'=>'course','code'=>'BU7555','minimumGrade'=>'C'],['type'=>'course','code'=>'BU7560','minimumGrade'=>'C']]]];
        $ref=[];foreach($reference['courses']as$c)$ref[$c['code']]=$c;$seen=[];$required=[];$elective=[];
        foreach($p['courses']as$c){$r=$ref[$c['code']??'']??null;if(!$r||isset($seen[$c['code']])||($c['proposedPhysicalId']??null)!==$c['code']||($c['credits']??null)!==3||($c['level']??null)!=='Graduate'||($c['physicalAction']??null)!=='new-only-after-approval'||($c['legacyEquivalencies']??null)!==[]||($c['proposedDepartmentId']??null)!==2||($c['proposedVersionKey']??null)!=='nb-fa-ms:'.$c['code'].':2026-2027:project-r1')throw new \DomainException('Physical course identity, credits or equivalency proposal differs.');
            if(($c['title']??null)!==$r['title']||($c['category']??null)!==$r['category'])throw new \DomainException('Reviewed course membership/title differs.');$seen[$c['code']]=true;if($r['category']==='Required')$required[]=$c['code'];else$elective[]=$c['code'];
            if(($c['prerequisites']??null)!==($supported[$c['code']]??null)||($c['prerequisiteStatus']??null)!==(isset($supported[$c['code']])?'section-specific-supporting-evidence':'unresolved'))throw new \DomainException('Unsupported prerequisite evidence must remain unresolved.');
            if(($c['corequisites']??null)!==null||($c['corequisiteStatus']??null)!=='unresolved')throw new \DomainException('Missing corequisite evidence is not an approved none.');
        }
        if($required!==$p['required']||$elective!==$p['electives']['courses']||($p['capstone']['course']??null)!=='BU7591'||($p['policies']['revision']??null)!==ProjectPolicy::VERSION||($p['sourceEdition']['verified']??null)!==false)throw new \DomainException('Programme/version/source applicability differs.');
        $identity=['code'=>'OW-FA-MS','degree'=>'Masters','track'=>'standard','department'=>2];
        return ['status'=>'review-required','structureValidated'=>true,'activationAllowed'=>false,'proposalHash'=>Identity::hash($p),'proposedIdentityKey'=>Identity::key($identity),'requiredCredits'=>27,'electiveCredits'=>3,'courseCount'=>13,'pendingApprovals'=>$p['pendingApprovals'],'missingCorequisiteGraphs'=>13];
    }
    public static function collisions(\PDO $pdo,array $p):array
    {
        $ids=array_column($p['courses'],'proposedPhysicalId');$q=$pdo->prepare('SELECT course_ID,course_Name,course_Credits,course_Type,dept_ID FROM Course WHERE course_ID IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY course_ID');$q->execute($ids);return$q->fetchAll();
    }
}
