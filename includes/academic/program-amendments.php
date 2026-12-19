<?php
declare(strict_types=1);
namespace Northbridge\Academic;
require_once __DIR__.'/program-requirement-validation.php';
/** Exact version metadata, never a replacement for the physical Major/Minor identity. */
function program_amendment_package(array $base,array $p):array
{
 $prior=null;foreach($base['programs']as$program)if($program['kind']===$p['kind']&&$program['program']===$p['name'])$prior=$program;$comparison=$p['requirements'];$previous=$prior;unset($comparison['catalogEdition'],$previous['catalogEdition']);$inherit=$prior!==null&&$previous==$comparison;foreach($p['courseRefs']as$code=>$id)if(($base['courseRefs'][$code]??null)!==$id)$inherit=false;$scope=$inherit?($base['programAmendmentCourseRefs']??$base['courseRefs']):$p['courseRefs'];$refs=$base['courseRefs'];$base=program_publication_package($base,$p);$base['courseRefs']=$refs;foreach($p['courseRefs']as$code=>$physical){$base['courseRefs'][$code]=$physical;if(!str_contains($code,'@'))$base['courseRefs'][$code.'@'.$p['catalog']]=$physical;}$base['programAmendment']=$p;$base['programAmendmentCourseRefs']=$scope;return$base;
}
function program_amendment_publication(\PDO $pdo,string $key):?array
{
 static$active=[];if(isset($active[$key])||count($active)>32)throw new \DomainException('Program revision lineage requires review.');
 $q=$pdo->prepare("SELECT * FROM NB_ProgramAmendment WHERE package_Key=? AND action='Published'");$q->execute([$key]);$rows=$q->fetchAll();if(!$rows)return null;if(count($rows)!==1)throw new \DomainException('Ambiguous program revision evidence.');$active[$key]=true;
 try{$r=$rows[0];$p=json_decode($r['payload_JSON'],true,512,JSON_THROW_ON_ERROR);$e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);$proof=program_publication_approval($pdo,$p);$kind=$r['major_ID']!==null?'major':'minor';$column=$kind.'_ID';$table=$kind==='major'?'Major':'Minor';$q=$pdo->prepare("SELECT * FROM `$table` WHERE `$column`=?");$q->execute([$r[$column]]);$identity=$q->fetch();
 if(!$identity||!$proof||($p['kind']??null)!==$kind||($p['baseID']??null)!==(int)$r[$column]||($p['degree']??null)!=='Undergraduate'||$p['name']!==$identity[$kind.'_Name']||$p['catalog']!==$r['catalog_Edition']||(int)$p['department']!==(int)$r['department_ID']||(int)$p['effectiveSemester']!==(int)$r['effective_Semester_ID']||($e['payloadSHA256']??null)!==CourseVersions::hash($p)||($e['approval']??null)!=$proof||($e['identity']??null)!=$identity)throw new \DomainException('Program revision identity or source approval requires review.');
 $q=$pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$r['effective_Semester_ID']]);$name=$q->fetchColumn();if(!$name||!preg_match('/^(Fall|Spring) (20[0-9]{2})$/D',$name,$m)||(int)$r['effective_Term']!==(int)($m[2].($m[1]==='Fall'?'09':'02')))throw new \DomainException('Program revision effective-term evidence differs.');
 $cursor=$r;$seen=[];while($cursor['predecessor_event_ID']!==null){if(isset($seen[$cursor['event_ID']]))throw new \DomainException('Cyclic draft evidence.');$seen[$cursor['event_ID']]=true;$q=$pdo->prepare('SELECT * FROM NB_ProgramAmendment WHERE event_ID=?');$q->execute([$cursor['predecessor_event_ID']]);$prev=$q->fetch();if(!$prev||$prev['amendment_ID']!==$r['amendment_ID']||(int)$prev['revision']!==(int)$cursor['revision']-1||$prev['major_ID']!==$r['major_ID']||$prev['minor_ID']!==$r['minor_ID']||$prev['action']!=='Draft')throw new \DomainException('Draft revision lineage requires review.');$cursor=$prev;}if((int)$cursor['revision']!==1||(int)$r['revision']<2||($r['publication_predecessor_ID']!==null&&$r['legacy_publication_ID']!==null))throw new \DomainException('Published revision evidence requires review.');$q=$pdo->prepare('SELECT dept_ID FROM Department WHERE dept_ID=?');$q->execute([$p['department']]);if(!$q->fetchColumn())throw new \DomainException('Version department requires review.');
 $versions=new CourseVersions($pdo);foreach($p['courseRefs']as$id){$course=$versions->byID($id);if(!$course)throw new \DomainException('Program course identity requires review.');ProgramRequirementValidation::courseEvidence($pdo,$course);}$baseKey=$versions->approvals()['baselinePackage'];$priorID=null;
 if($r['publication_predecessor_ID']!==null){$q=$pdo->prepare("SELECT * FROM NB_ProgramAmendment WHERE event_ID=? AND action='Published' AND `$column`=?");$q->execute([$r['publication_predecessor_ID'],$r[$column]]);$prior=$q->fetch();if(!$prior||(int)$prior['effective_Term']>=(int)$r['effective_Term']||$prior['catalog_Edition']>$r['catalog_Edition'])throw new \DomainException('Program revision chronology requires review.');$baseKey=$prior['package_Key'];$priorID=$prior['event_ID'];}
 elseif($r['legacy_publication_ID']!==null){$q=$pdo->prepare("SELECT * FROM NB_UndergraduateProgramPublication WHERE publication_ID=? AND `$column`=?");$q->execute([$r['legacy_publication_ID'],$r[$column]]);$prior=$q->fetch();if(!$prior||(int)$prior['effective_Term']>=(int)$r['effective_Term'])throw new \DomainException('Legacy program lineage requires review.');$baseKey=$prior['package_Key'];$priorID=$prior['publication_ID'];}
 if(($p['predecessor']??null)!==$priorID||($e['basePackage']??null)!==$baseKey)throw new \DomainException('Program predecessor evidence differs.');$base=$versions->package($baseKey);if(CourseVersions::hash(program_amendment_package($base,$p))!==$key)throw new \DomainException('Program revision requirements differ from approved evidence.');
 return$r+['publication_ID'=>$r['event_ID'],'published_By'=>$r['actor_ID'],'payload'=>$p,'metadata'=>$p['metadata']??['displayName'=>$p['name']],'amendment'=>true];
 }finally{unset($active[$key]);}
}
function program_amendment_latest(\PDO $pdo,string $kind,int $id):?array
{
 if(!in_array($kind,['major','minor'],true))throw new \DomainException('Invalid program kind.');$column=$kind.'_ID';$q=$pdo->prepare("SELECT * FROM NB_ProgramAmendment WHERE `$column`=? AND action='Published' ORDER BY effective_Term DESC,recorded_At DESC,event_ID");$q->execute([$id]);$rows=$q->fetchAll();if(!$rows)return null;
 $heads=array_filter($rows,static fn($r)=>$r['effective_Term']===$rows[0]['effective_Term']);if(count($heads)!==1)throw new \DomainException('Ambiguous effective program revisions.');return program_amendment_publication($pdo,$rows[0]['package_Key']);
}


/** New declarations/provisioning cannot silently choose baseline rights after an amendment becomes effective. */
function program_amendment_declaration_review(\PDO$pdo,string$kind,int$id,int$term):bool
{
 if(!in_array($kind,['major','minor'],true))throw new \DomainException('Invalid program scope.');$column=$kind.'_ID';$q=$pdo->prepare("SELECT package_Key FROM NB_ProgramAmendment WHERE `$column`=? AND action='Published' AND effective_Term<=? ORDER BY effective_Term DESC");$q->execute([$id,$term]);$keys=$q->fetchAll(\PDO::FETCH_COLUMN);if(!$keys)return false;program_amendment_publication($pdo,$keys[0]);return true;
}
function program_amendment_current_term():int
{
 $timeline=require __DIR__.'/../../config/academic-timeline.php';if(!preg_match('/^(Spring|Fall) (20[0-9]{2})$/D',$timeline['current_semester'],$m))throw new \DomainException('Academic term requires review.');return(int)($m[2].($m[1]==='Fall'?'09':'02'));
}
