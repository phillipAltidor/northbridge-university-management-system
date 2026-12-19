<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';
require_once __DIR__.'/CoursePublication.php';

/** Immutable same-edition revisions; never changes a predecessor or grants academic activation. */
final class MetadataRevision
{
    private const COLUMNS=[
        'program'=>['program_Key','program_Code','program_Name','award','degree_Level','catalog_Version','track','review_Status','source_ID','policy_Key','requirements_JSON'],
        'course'=>['course_Key','relational_Course_ID','course_Code','title','credits','degree_Level','catalog_Version','first_Term','last_Term','review_Status','source_ID','prerequisites_JSON','corequisites_JSON'],
    ];
    private static function hash(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    private static function definition(string $type,array $row):array
    {
        $columns=self::COLUMNS[$type]??null;if(!$columns||array_diff($columns,array_keys($row)))throw new \DomainException('A full exact graduate version definition is required.');
        return array_intersect_key($row,array_fill_keys($columns,true));
    }
    private static function key(string $type,array $row):string{return (string)$row[$type==='program'?'program_Key':'course_Key'];}
    private static function group(string $type,array $row):array
    {
        if(!isset(self::COLUMNS[$type]))throw new \DomainException('Unknown graduate revision type.');
        $cols=$type==='program'?['program_Code','catalog_Version','track']:['relational_Course_ID','degree_Level','catalog_Version'];$g=[];
        foreach($cols as$c){if(!is_string($row[$c]??null)||$c!=='track'&&trim($row[$c])==='')throw new \DomainException('Exact immutable edition group required.');$g[$c]=$row[$c];}
        return $g;
    }
    public static function groupHash(string $type,array $row):string{return Identity::hash(['objectType'=>$type,'group'=>self::group($type,$row)]);}
    private static function terms(string $type,array $row):array
    {
        if($type==='course')return ['firstTerm'=>$row['first_Term']??null,'lastTerm'=>$row['last_Term']??null];
        $r=$row['requirements_JSON']??null;if(is_string($r))$r=json_decode($r,true,512,JSON_THROW_ON_ERROR);
        return ['firstTerm'=>$r['firstTerm']??null,'lastTerm'=>$r['lastTerm']??null];
    }
    private static function objects(array $p):array
    {
        $objects=[['type'=>'program','row'=>$p['program']??[]]];foreach($p['courses']??[]as$c)if(CoursePublication::versionAction($c)!=='reference-existing')$objects[]=['type'=>'course','row'=>$c['version']??[]];return $objects;
    }
    /** Exact payload hashes differ intentionally from later database-normalized row hashes. */
    public static function validateStructure(array $p):array
    {
        $proofs=$p['metadataRevisions']??[];if(!is_array($proofs)||!array_is_list($proofs))throw new \DomainException('Exact graduate revision proof list required.');$objects=[];
        foreach(self::objects($p)as$o){$row=self::definition($o['type'],$o['row']);$objects[$o['type'].':'.self::key($o['type'],$row)]=$row;}
        $seen=[];$out=[];
        foreach($proofs as$r){
            if(!is_array($r)||($r['version']??null)!==1||($r['kind']??null)!=='graduate-metadata-revision'||!in_array($r['objectType']??null,['program','course'],true)
                ||!is_string($r['objectKey']??null)||!is_string($r['predecessorKey']??null)||trim($r['predecessorKey'])===''||$r['predecessorKey']===$r['objectKey']
                ||!self::hash($r['predecessorHash']??null)||!self::hash($r['definitionHash']??null)||!self::hash($r['groupHash']??null)
                ||!is_int($r['ordinal']??null)||$r['ordinal']<2||($r['scope']??null)!=='metadata-version-only'||($r['academicActivationAllowed']??null)!==false
                ||!is_int($r['firstTerm']??null)||$r['firstTerm']<1||!array_key_exists('lastTerm',$r)||$r['lastTerm']!==null&&(!is_int($r['lastTerm'])||$r['lastTerm']<$r['firstTerm'])
                ||($r['sourceId']??null)!==($p['source']['source_ID']??null)||!is_array($r['sourceEvidence']??null))throw new \DomainException('Exact prospective graduate revision and source proof required.');
            $id=$r['objectType'].':'.$r['objectKey'];$row=$objects[$id]??null;
            if(!$row||isset($seen[$id])||$r['definitionHash']!==Identity::hash($row)||$r['groupHash']!==self::groupHash($r['objectType'],$row)||self::terms($r['objectType'],$row)!==['firstTerm'=>$r['firstTerm'],'lastTerm'=>$r['lastTerm']])throw new \DomainException('Revision does not pin its exact payload, edition and effective terms.');
            CoursePublication::sourceEvidence($r['sourceEvidence'],$p['source']);$seen[$id]=true;$out[$id]=$r;
        }
        return $out;
    }
    private static function rows(\PDO $pdo,string $type,array $row):array
    {
        $group=self::group($type,$row);$table=$type==='program'?'NB_GraduateProgramVersion':'NB_GraduateCourseVersion';
        $q=$pdo->prepare('SELECT * FROM '.$table.' WHERE '.implode(' AND ',array_map(static fn($c)=>'`'.$c.'`=?',array_keys($group))));$q->execute(array_values($group));return $q->fetchAll(\PDO::FETCH_ASSOC);
    }
    /** Validates the whole group so adding an unreceipted duplicate also fails old readers closed. */
    public static function assertReadable(\PDO $pdo,string $type,array $row):void
    {
        $definition=self::definition($type,$row);
        // An unmapped provisional course is not a shared physical identity. Preserve
        // its exact factual row without grouping unrelated NULL physical references.
        if($type==='course'&&$definition['relational_Course_ID']===null){$q=$pdo->prepare('SELECT * FROM NB_GraduateCourseVersion WHERE course_Key=?');$q->execute([$definition['course_Key']]);$actual=$q->fetch(\PDO::FETCH_ASSOC);if(!$actual||Identity::hash($actual)!==Identity::hash($definition))throw new \DomainException('The unmapped graduate version differs.');return;}
        $rows=self::rows($pdo,$type,$definition);$byKey=[];foreach($rows as$v)$byKey[self::key($type,$v)]=$v;
        $key=self::key($type,$definition);if(!isset($byKey[$key])||Identity::hash($byKey[$key])!==Identity::hash($definition))throw new \DomainException('The graduate version differs from its exact recorded definition.');
        if(count($rows)===1)return;
        try{$q=$pdo->prepare('SELECT * FROM NB_GraduateMetadataRevision WHERE object_Type=? AND group_Hash=? ORDER BY revision_Ordinal');$q->execute([$type,self::groupHash($type,$definition)]);$receipts=$q->fetchAll(\PDO::FETCH_ASSOC);}catch(\PDOException $e){throw new \DomainException('Same-edition graduate versions require reviewed immutable revision evidence.',0,$e);}
        if(count($receipts)!==count($rows)-1)throw new \DomainException('A same-edition graduate version lacks its immutable revision receipt.');
        $targetField=$type==='program'?'program_Key':'course_Key';$predecessorField=$type==='program'?'predecessor_Program_Key':'predecessor_Course_Key';
        $remaining=$byKey;foreach($receipts as$r)unset($remaining[$r[$targetField]]);if(count($remaining)!==1)throw new \DomainException('The graduate revision baseline is ambiguous.');$prior=reset($remaining);$ordinal=2;
        foreach($receipts as$r){$target=$byKey[$r[$targetField]]??null;$terms=$target?self::terms($type,$target):[];$e=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);$proof=$e['revision']??null;$payload=$e['definitionPayload']??null;
            if(!$target||(int)$r['revision_Ordinal']!==$ordinal||$r[$predecessorField]!==self::key($type,$prior)||$r['predecessor_Hash']!==Identity::hash($prior)||$r['definition_Hash']!==Identity::hash($target)
                ||$r['source_ID']!==$target['source_ID']||!is_array($proof)||!is_array($payload)||($proof['definitionHash']??null)!==Identity::hash($payload)
                ||($proof['predecessorHash']??null)!==$r['predecessor_Hash']||($proof['objectKey']??null)!==self::key($type,$target)||($proof['predecessorKey']??null)!==self::key($type,$prior)
                ||($proof['objectType']??null)!==$type||($proof['sourceId']??null)!==$target['source_ID']||($proof['firstTerm']??null)!==($terms['firstTerm']??null)||!array_key_exists('lastTerm',$proof)||$proof['lastTerm']!==($terms['lastTerm']??null)
                ||!is_array($e['approval']??null)||($e['approval']['status']??null)!=='approved'||($e['approval']['revoked']??null)!==false||($e['academicActivationAllowed']??null)!==false
                ||($proof['groupHash']??null)!==$r['group_Hash']||($proof['ordinal']??null)!==$ordinal||($e['publicationHash']??null)!==$r['publication_Hash']
                ||($proof['scope']??null)!=='metadata-version-only'||($proof['academicActivationAllowed']??null)!==false
                ||!is_int($terms['firstTerm']??null)||(int)$r['effective_First_Term']!==$terms['firstTerm']||($r['effective_Last_Term']===null?null:(int)$r['effective_Last_Term'])!==$terms['lastTerm'])throw new \DomainException('Graduate revision chain or immutable definition evidence differs.');
            if($type==='program'&&($prior['degree_Level']!==$target['degree_Level']||$prior['award']!==$target['award'])||$type==='course'&&$prior['course_Code']!==$target['course_Code']||$terms['firstTerm']<self::terms($type,$prior)['firstTerm'])throw new \DomainException('A revision cannot redefine its degree, course code or earlier effective boundary.');
            $q=$pdo->prepare('SELECT * FROM NB_GraduateSource WHERE source_ID=?');$q->execute([$target['source_ID']]);$source=$q->fetch(\PDO::FETCH_ASSOC);if(!$source)throw new \DomainException('Revision source evidence is missing.');$source['evidence_JSON']=json_decode($source['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);CoursePublication::sourceEvidence($proof['sourceEvidence'],$source);
            $prior=$target;$ordinal++;
        }
    }
    private static function requirePublicationLock(\PDO $pdo):void
    {
        if(!$pdo->inTransaction())throw new \LogicException('An atomic publication transaction is required.');
        $q=$pdo->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');$q->execute(['nb-program:'.$pdo->query('SELECT DATABASE()')->fetchColumn()]);if((int)$q->fetchColumn()!==1)throw new \LogicException('The accepted graduate publication allocation lock is required.');
    }
    /** Must run under the publisher's accepted shared allocation lock before inserts. */
    public static function inspectPublication(\PDO $pdo,array $p):array
    {
        self::requirePublicationLock($pdo);$proofs=self::validateStructure($p);$needed=[];
        foreach(self::objects($p)as$o){$type=$o['type'];$row=self::definition($type,$o['row']);$id=$type.':'.self::key($type,$row);$old=self::rows($pdo,$type,$row);
            if(!$old){if(isset($proofs[$id]))throw new \DomainException('A first version cannot claim a nonexistent predecessor.');continue;}
            foreach($old as$v){if(self::key($type,$v)===self::key($type,$row))throw new \DomainException('The exact immutable publication already exists.');self::assertReadable($pdo,$type,$v);}
            $r=$proofs[$id]??null;if(!$r)throw new \DomainException('A same-edition successor requires its exact predecessor approval.');
            $q=$pdo->prepare('SELECT * FROM NB_GraduateMetadataRevision WHERE object_Type=? AND group_Hash=? ORDER BY revision_Ordinal DESC LIMIT 1');$q->execute([$type,$r['groupHash']]);$last=$q->fetch(\PDO::FETCH_ASSOC);$ordinal=$last?(int)$last['revision_Ordinal']+1:2;$predecessor=null;
            foreach($old as$v)if(self::key($type,$v)===($last?($last[$type==='program'?'program_Key':'course_Key']):$r['predecessorKey']))$predecessor=$v;
            if(!$predecessor||$r['ordinal']!==$ordinal||$r['predecessorKey']!==self::key($type,$predecessor)||$r['predecessorHash']!==Identity::hash($predecessor)
                ||$r['firstTerm']<self::terms($type,$predecessor)['firstTerm']
                ||$type==='program'&&($predecessor['degree_Level']!==$row['degree_Level']||$predecessor['award']!==$row['award'])||$type==='course'&&$predecessor['course_Code']!==$row['course_Code'])throw new \DomainException('The approved graduate predecessor, ordinal or prospective term is stale.');
            $needed[$id]=['revision'=>$r,'definitionPayload'=>$row];
        }
        if(array_diff(array_keys($proofs),array_keys($needed)))throw new \DomainException('An unrelated graduate revision proof was supplied.');return $needed;
    }
    public static function recordPublication(\PDO $pdo,array $p,array $plan,int $actor,array $approval):void
    {
        self::requirePublicationLock($pdo);
        foreach($plan as$entry){$r=$entry['revision'];$type=$r['objectType'];$table=$type==='program'?'NB_GraduateProgramVersion':'NB_GraduateCourseVersion';$field=$type==='program'?'program_Key':'course_Key';$q=$pdo->prepare('SELECT * FROM '.$table.' WHERE '.$field.'=?');$q->execute([$r['objectKey']]);$actual=$q->fetch(\PDO::FETCH_ASSOC);if(!$actual)throw new \DomainException('The new graduate revision definition was not committed atomically.');
            $publicationHash=Identity::hash($p);$e=['publicationHash'=>$publicationHash,'approval'=>$approval,'revision'=>$r,'definitionPayload'=>$entry['definitionPayload'],'academicActivationAllowed'=>false];
            $pdo->prepare('INSERT INTO NB_GraduateMetadataRevision(revision_ID,object_Type,program_Key,course_Key,predecessor_Program_Key,predecessor_Course_Key,group_Hash,revision_Ordinal,predecessor_Hash,definition_Hash,effective_First_Term,effective_Last_Term,source_ID,publication_Hash,approved_By,evidence_JSON) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
                bin2hex(random_bytes(16)),$type,$type==='program'?$r['objectKey']:null,$type==='course'?$r['objectKey']:null,$type==='program'?$r['predecessorKey']:null,$type==='course'?$r['predecessorKey']:null,
                $r['groupHash'],$r['ordinal'],$r['predecessorHash'],Identity::hash($actual),$r['firstTerm'],$r['lastTerm'],$r['sourceId'],$publicationHash,$actor,json_encode($e,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)]);
        }
    }
}
