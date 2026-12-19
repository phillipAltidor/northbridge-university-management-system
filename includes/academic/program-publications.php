<?php
declare(strict_types=1);
namespace Northbridge\Academic;
require_once __DIR__.'/program-amendments.php';
require_once dirname(__DIR__).'/environment.php';

/** Operator-owned approval ledger; neither forms nor Admin writes can approve evidence. */
function program_publication_approval(\PDO $pdo,array $payload):?array
{
 $private=\runtime_value('NORTHBRIDGE_PROGRAM_PUBLICATION_APPROVAL_FILE');$file=$private?:dirname(__DIR__,2).'/config/program-publication-approvals.json';if($private){$real=realpath($private);$pin=\runtime_value('NORTHBRIDGE_PROGRAM_PUBLICATION_APPROVAL_SHA256');if(!$real||str_starts_with($real,realpath(dirname(__DIR__,2)).'/')||!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin)||!hash_equals($pin,hash_file('sha256',$real)))return null;}$j=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);$proof=$j['approvals'][CourseVersions::hash($payload)]??null;
 if(!is_array($proof)||($proof['revoked']??false)!==false||($proof['status']??null)!=='approved'||!is_string($proof['approvalId']??null)||$proof['approvalId']===''||!is_string($proof['approvedBy']??null)||$proof['approvedBy']===''||!is_string($proof['approvedAt']??null)||!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$proof['approvedAt'])||($proof['sourceSHA256']??null)!==($payload['source']['sha256']??null)||!is_string($payload['source']['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$payload['source']['sha256']))return null;
 if(($proof['synthetic']??false)===true){\runtime_assert_safe_environment();$target=$pdo->query('SELECT DATABASE()')->fetchColumn();$legacy=in_array($target,['northbridge_ow_rebuild_2026_85','northbridge_ow_rebuild_2026_100'],true);$isolated=\runtime_value('APP_ENV')==='test'&&($proof['targetDatabase']??null)===$target&&preg_match('/^northbridge_[a-z0-9_]+_test_[a-z0-9_]+$/D',$target);return($legacy||$isolated)&&getenv('NORTHBRIDGE_PROGRAM_FIXTURE_APPROVALS')==='1'&&str_starts_with($payload['source']['reference']??'','synthetic://')?$proof:null;}
 if(!is_string($payload['source']['reference']??null)||!preg_match('~^https://(?:www\.)?oldwestbury\.edu/~D',$payload['source']['reference']))return null;$root=realpath(dirname(__DIR__,2).'/database/staging/academic-alignment');$artifact=is_string($proof['sourceArtifact']??null)?realpath(dirname(__DIR__,2).'/'.$proof['sourceArtifact']):false;if(!$root||!$artifact||!str_starts_with($artifact,$root.'/')||!is_file($artifact)||hash_file('sha256',$artifact)!==$proof['sourceSHA256'])return null;return$proof;
}
function program_publication_package(array $base,array $p):array
{
 $base['edition']=$p['catalog'];$found=false;foreach($base['programs']as&$program)if($program['kind']===$p['kind']&&$program['program']===$p['name']){$program=$p['requirements'];$found=true;}unset($program);if(!$found)$base['programs'][]=$p['requirements'];$base['orderedProgramsJSON']=json_encode($base['programs'],JSON_THROW_ON_ERROR);foreach($p['courseRefs']as$code=>$physical){$base['courseRefs'][$code]=$physical;$base['courseRefs'][$code.'@'.$p['catalog']]=$physical;}return$base;
}
function program_package_publication(\PDO $pdo,string $key):?array
{
 try{$q=$pdo->prepare('SELECT p.*,r.payload_JSON,m.major_Name,mi.minor_Name FROM NB_UndergraduateProgramPublication p JOIN NB_ProgramDraftRevision r ON r.draft_ID=p.draft_ID AND r.revision=p.draft_Revision LEFT JOIN Major m USING(major_ID) LEFT JOIN Minor mi USING(minor_ID) WHERE p.package_Key=?');$q->execute([$key]);$rows=$q->fetchAll();}catch(\PDOException$e){if((int)($e->errorInfo[1]??0)===1146)return null;throw$e;}
 if(!$rows)return program_amendment_publication($pdo,$key);if(count($rows)!==1)throw new \DomainException('Ambiguous program package requires review.');$r=$rows[0];$p=json_decode($r['payload_JSON'],true,512,JSON_THROW_ON_ERROR);$e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);$proof=program_publication_approval($pdo,$p);$name=$r['major_Name']??$r['minor_Name'];
 if(!$proof||($e['payloadSHA256']??null)!==CourseVersions::hash($p)||($e['approval']??null)!=$proof||$p['degree']!=='Undergraduate'||$p['name']!==$name||$p['catalog']!==$r['catalog_Edition']||(int)$p['effectiveSemester']!==(int)$r['effective_Semester_ID']||($p['kind']==='major')!==($r['major_ID']!==null))throw new \DomainException('Program source approval requires review.');
 $v=new CourseVersions($pdo);$base=$v->package($v->approvals()['baselinePackage']);if(CourseVersions::hash(program_publication_package($base,$p))!==$key)throw new \DomainException('Program requirements do not match approved evidence.');return$r+['payload'=>$p];
}
