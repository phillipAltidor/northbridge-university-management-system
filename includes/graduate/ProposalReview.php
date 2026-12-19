<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Policy.php';
/** Offline draft validation only. No database, approval writer, or runtime activation path. */
final class ProposalReview
{
 public static function assess(array $p):array
 {
  if(($p['format']??null)!=='northbridge-graduate-review115-v1'||($p['approvalStatus']??null)!=='proposal'||($p['activationAllowed']??null)!==false||($p['certificatesIncluded']??null)!==false)throw new \DomainException('Only non-activating degree-only review proposals are supported.');
  foreach(['admissionPackets','studentAssignments','sourceApprovals']as$k)if(($p[$k]??null)!==[])throw new \DomainException('Draft review cannot contain academic approvals, admissions or assignments.');
  if(!is_array($p['masters']??null)||count($p['masters'])!==16||!is_array($p['doctorates']??null)||count($p['doctorates'])<1)throw new \DomainException('The review must include sixteen Masters and explicit doctoral alternatives.');
  $ids=[];$missing=[];$departments=[];
  foreach(['masters'=>'Masters','doctorates'=>'PhD']as$group=>$level)foreach($p[$group]as$r){
   if(($r['degreeLevel']??null)!==$level||!in_array($r['award']??null,$level==='Masters'?['MS','MA','MAT']:['PhD'],true)||($r['approvalStatus']??null)!=='proposal'||($r['academicActivationAllowed']??null)!==false)throw new \DomainException('Degree, award and draft authority must remain explicit.');
   $key=$r['programCode']??null;if(!is_string($key)||!preg_match('/^[A-Z][A-Z0-9-]{1,79}$/D',$key)||isset($ids[$key]))throw new \DomainException('Unique exact programme identifiers are required.');$ids[$key]=true;
   if(!is_int($r['departmentProposal']??null)||$r['departmentProposal']<1||$r['departmentProposal']>10)throw new \DomainException('Select an existing reviewed Northbridge department identifier.');$departments[$r['departmentProposal']]=true;
   if(!is_int($r['proposedCredits']??null)||$r['proposedCredits']<1)throw new \DomainException('Exact proposed credits are required.');
   $blocks=$r['proposedRequirementBlocks']??null;if(!is_array($blocks)||!$blocks)throw new \DomainException('Requirement blocks must be explicit.');$sum=0;foreach($blocks as$v){if(!is_int($v)||$v<0)throw new \DomainException('Credit blocks must use nonnegative integers.');$sum+=$v;}if($sum!==$r['proposedCredits'])throw new \DomainException('Proposed credit blocks must equal the exact proposed total.');
   if(($r['graduateParentId']??null)!==null||($r['coursePhysicalMappings']??[])!==[]||($r['assignmentApproved']??false)!==false)throw new \DomainException('Draft cannot establish real academic identities or mappings.');
   if($level==='Masters'&&($r['sourceEditionVerified']??null)!==false)throw new \DomainException('These draft definitions cannot certify catalog-edition evidence.');
   foreach(['requiredCourses','electiveCourses']as$kind){if(!array_key_exists($kind,$r))throw new \DomainException('Missing curriculum membership must be explicit.');if($r[$kind]===null){$missing[$key]=true;continue;}if(!is_array($r[$kind]))throw new \DomainException('Course membership must be a list or explicit unresolved null.');$seen=[];foreach($r[$kind]as$c){if(!is_string($c['code']??null)||isset($seen[$c['code']])||!is_string($c['title']??null)||trim($c['title'])===''||!is_numeric($c['credits']??null))throw new \DomainException('Exact nonduplicate course members are required.');Policy::creditUnits($c['credits']);$seen[$c['code']]=true;}}
  }
  if(!is_array($p['policyDecisions']??null)||count($p['policyDecisions'])!==18)throw new \DomainException('Eighteen numbered policy decisions are required.');$dec=[];foreach($p['policyDecisions']as$r){if(!preg_match('/^G(0[1-9]|1[0-8])$/D',$r['id']??'')||isset($dec[$r['id']])||($r['approvalStatus']??null)!=='proposal')throw new \DomainException('Policy decisions must be unique, numbered and unapproved.');foreach(['proposedValue','scope','existingApproved','officialEvidence','effect','neededApproval','remainsDisabled']as$k)if(!array_key_exists($k,$r)||$r[$k]===null||$r[$k]==='')throw new \DomainException('Each decision needs its value, authority, scope and effects.');$dec[$r['id']]=$r;}
  if(($dec['G08']['proposedValue']['FTMaximumCredits']??null)!==16||($dec['G08']['proposedValue']['PTMaximumCredits']??null)!==8)throw new \DomainException('Accepted sixteen/eight maxima must remain intact.');
  if(array_keys($p['calculationPolicyProposals']??[])!==['Masters','PhD'])throw new \DomainException('Separate Masters and PhD policy proposals are required.');foreach($p['calculationPolicyProposals']as$level=>$policy){if(($policy['degreeLevel']??null)!==$level)throw new \DomainException('Policy scope differs from degree level.');Policy::validate($policy);if(($policy['grades']['F']['earned']??null)!==false||($policy['grades']['F']['points']??null)!==0.0&&($policy['grades']['F']['points']??null)!==0)throw new \DomainException('Failure must not award credit or positive grade points.');}
  return ['status'=>'review-required','activationAllowed'=>false,'masters'=>count($p['masters']),'doctoralAlternatives'=>count($p['doctorates']),'policyDecisions'=>count($dec),'missingCourseMembershipProgrammes'=>array_keys($missing),'note'=>'Proposal structure validated only; no source, admission, assignment, registration or clearance authority conferred.'];
 }
}
