<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/Identity.php';

/** Exact candidate-only synthetic metadata permission. Never enables academic policy/admission. */
final class PublicationRehearsal
{
    public static function gate(\PDO $pdo): ?array
    {
        $database=$pdo->query('SELECT DATABASE()')->fetchColumn();if(getenv('NORTHBRIDGE_PUBLICATION_REHEARSAL')!=='1'||!in_array($database,['northbridge_ow_rebuild_2026_129','northbridge_ow_rebuild_2026_132','northbridge_ow_rebuild_2026_134','northbridge_ow_rebuild_2026_135','northbridge_ow_rebuild_2026_136','northbridge_ow_rebuild_2026_1371'],true))return null;
        $path=realpath(getenv('NORTHBRIDGE_PUBLICATION_REHEARSAL_FILE')?:'');$digest=getenv('NORTHBRIDGE_PUBLICATION_REHEARSAL_SHA256')?:'';
        if(!$path||str_starts_with($path,realpath(__DIR__.'/../..').'/')||!preg_match('/^[a-f0-9]{64}$/D',$digest)||hash_file('sha256',$path)!==$digest)return null;
        $g=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        return ($g['version']??null)===1&&($g['enabled']??null)===true&&($g['database']??null)===$database&&($g['academicActivationAllowed']??null)===false?$g:null;
    }
    public static function publication(\PDO $pdo,array $p): bool
    {
        $g=self::gate($pdo);if($g&&$g['database']==='northbridge_ow_rebuild_2026_1371')return self::matchesCurricula($g,$p,false,'1371');if($g&&$g['database']==='northbridge_ow_rebuild_2026_136')return self::matches136($g,$p);if($g&&$g['database']==='northbridge_ow_rebuild_2026_135')return self::matches135($g,$p);if($g&&$g['database']==='northbridge_ow_rebuild_2026_134')return self::matches134($g,$p);if($g&&$g['database']==='northbridge_ow_rebuild_2026_132')return self::matches132($g,$p);if(!$g||!in_array(Identity::hash($p),$g['publicationHashes']??[],true))return false;
        if(($p['program']['program_Code']??null)!=='SYN129_MS'||!str_starts_with($p['program']['program_Key']??'','synthetic129:')
            ||!str_starts_with($p['program']['program_Name']??'','Synthetic129 ')||($p['program']['degree_Level']??null)!=='Masters'
            ||($p['source']['source_ID']??null)!=='synthetic129:source'||($p['source']['authority']??null)!=='synthetic'
            ||($p['source']['review_Status']??null)!=='synthetic'||($p['program']['review_Status']??null)!=='synthetic'
            ||($p['policy']['review_Status']??null)!=='synthetic'||($p['academicActivationAllowed']??null)!==false
            ||($p['program']['requirements_JSON']['academicActivationAllowed']??null)!==false
            ||!empty($p['studentAssignments'])||!empty($p['admissions'])||!empty($p['sections'])||!empty($p['legacyEquivalencies']))return false;
        $references=[];$new=[];
        foreach($p['courses']??[]as$c){if(!str_starts_with($c['version']['course_Key']??'','synthetic129:')||($c['version']['review_Status']??null)!=='synthetic'||($c['version']['source_ID']??null)!=='synthetic129:source')return false;
            $id=$c['physical']['course_ID']??'';
            if(($c['physicalAction']??null)==='reference-existing')$references[$id]=$c['approvedPhysicalHash']??null;
            elseif(($c['physicalAction']??null)==='create-new'&&in_array($id,['SYN129P1','SYN129P2'],true)&&str_starts_with($c['physical']['course_Name']??'','Synthetic129 '))$new[]=$id;
            else return false;
        }
        ksort($references);$wanted=$g['referenceHashes']??[];ksort($wanted);sort($new);
        return count($references)===8&&$references===$wanted&&$new===['SYN129P1','SYN129P2'];
    }
    public static function identity(\PDO $pdo,array $p): bool
    {
        $g=self::gate($pdo);if($g&&$g['database']==='northbridge_ow_rebuild_2026_1371')return self::matchesCurricula($g,$p,true,'1371');if($g&&$g['database']==='northbridge_ow_rebuild_2026_136')return self::matches136($g,$p,true);if($g&&$g['database']==='northbridge_ow_rebuild_2026_135')return self::matches135($g,$p,true);if($g&&$g['database']==='northbridge_ow_rebuild_2026_134')return self::matches134($g,$p,true);if($g&&$g['database']==='northbridge_ow_rebuild_2026_132')return self::matches132($g,$p,true);if(!$g||!in_array(Identity::hash($p),$g['identityHashes']??[],true)||($p['sourceId']??null)!=='synthetic129:source')return false;
        if(($p['kind']??null)==='identity')return ($p['code']??null)==='SYN129_MS'&&($p['degree']??null)==='Masters'&&($p['department']??null)===1&&str_starts_with($p['name']??'','Synthetic129 ');
        return ($p['kind']??null)==='mapping'&&str_starts_with($p['programKey']??'','synthetic129:');
    }
    /** Pure exact scope matcher; gate() still requires the target, flag and external file hash. */
    public static function matches132(array $g,array $p,bool $identity=false):bool
    {
        if(($g['version']??null)!==1||($g['enabled']??null)!==true||($g['database']??null)!=='northbridge_ow_rebuild_2026_132'||($g['academicActivationAllowed']??null)!==false)return false;
        $hash=Identity::hash($p);$list=$identity?'identityHashes':'publicationHashes';$map=$identity?'identities':'publications';$scope=$g[$map][$hash]??null;
        if(!is_array($g[$list]??null)||!in_array($hash,$g[$list],true)||!is_array($scope))return false;
        $source=$identity?($p['sourceId']??null):($p['source']['source_ID']??null);
        if(!is_string($source)||!str_starts_with($source,'synthetic132-')||($scope['sourceId']??null)!==$source)return false;
        if($identity){
            if(($p['kind']??null)!==($scope['kind']??null))return false;
            if(($p['kind']??null)==='identity')return is_string($p['code']??null)&&str_starts_with($p['code'],'S132_')&&($scope['code']??null)===$p['code']&&in_array($p['degree']??null,['Masters','PhD'],true)&&($scope['degree']??null)===$p['degree']&&is_int($p['department']??null)&&$p['department']>0&&($scope['department']??null)===$p['department']&&is_string($p['name']??null)&&str_starts_with($p['name'],'Synthetic132 ');
            return ($p['kind']??null)==='mapping'&&is_string($p['programKey']??null)&&str_starts_with($p['programKey'],'synthetic132:')&&($scope['programKey']??null)===$p['programKey']&&is_string($p['identityKey']??null)&&preg_match('/^[a-f0-9]{64}$/D',$p['identityKey'])&&is_string($p['versionHash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$p['versionHash'])&&($scope['identityKey']??null)===$p['identityKey'];
        }
        $v=$p['program']??[];$courses=$p['courses']??null;$ids=is_array($courses)?array_column(array_column($courses,'physical'),'course_ID'):[];$expected=$scope['physicalCourseIds']??null;
        if(($p['database']??null)!==$g['database']||($p['academicActivationAllowed']??null)!==false||($p['source']['authority']??null)!=='synthetic'||($p['source']['review_Status']??null)!=='synthetic'||($v['review_Status']??null)!=='synthetic'||($p['policy']['review_Status']??null)!=='synthetic'||($v['requirements_JSON']['academicActivationAllowed']??null)!==false||!empty($p['studentAssignments'])||!empty($p['admissions'])||!empty($p['sections'])||!empty($p['legacyEquivalencies'])||($p['source']['evidence_JSON']['academicActivationAllowed']??null)!==false
            ||!is_string($v['program_Key']??null)||!str_starts_with($v['program_Key'],'synthetic132:')||!is_string($v['program_Code']??null)||!str_starts_with($v['program_Code'],'S132_')||($scope['programCode']??null)!==$v['program_Code']||!in_array($v['degree_Level']??null,['Masters','PhD'],true)||($scope['degree']??null)!==$v['degree_Level']||($scope['department']??null)!==($p['departmentId']??null)
            ||!is_array($courses)||!array_is_list($courses)||!$courses||!is_array($expected)||!array_is_list($expected)||count($ids)!==count($courses)||count(array_unique($ids))!==count($ids))return false;
        foreach($courses as$c)if(($c['physical']['course_Type']??null)!=='Graduate'||!is_string($c['physical']['course_ID']??null)||!preg_match('/^Z132[A-Za-z0-9_-]{1,16}$/D',$c['physical']['course_ID'])||($c['physicalAction']??'create-new')!=='create-new'||($c['version']['source_ID']??null)!==$source||($c['version']['review_Status']??null)!=='synthetic'||!is_string($c['version']['course_Key']??null)||!str_starts_with($c['version']['course_Key'],'synthetic132:'))return false;
        sort($ids,SORT_STRING);sort($expected,SORT_STRING);return $ids===$expected;
    }

    /** Exact 134-only disposable publication. Real identities/course IDs cannot enter this branch. */
    public static function matches134(array $g,array $p,bool $identity=false):bool
    {
        if(($g['version']??null)!==1||($g['purpose']??null)!=='synthetic-atomic-publication134'||($g['enabled']??null)!==true
            ||($g['database']??null)!=='northbridge_ow_rebuild_2026_134'||($g['academicActivationAllowed']??null)!==false)return false;
        $hash=Identity::hash($p);$list=$identity?'identityHashes':'publicationHashes';$map=$identity?'identities':'publications';$scope=$g[$map][$hash]??null;
        if(!is_array($g[$list]??null)||!in_array($hash,$g[$list],true)||!is_array($scope))return false;
        $source=$identity?($p['sourceId']??null):($p['source']['source_ID']??null);
        if(!is_string($source)||!str_starts_with($source,'synthetic134-')||($scope['sourceId']??null)!==$source)return false;
        if($identity){
            if(($p['kind']??null)!==($scope['kind']??null))return false;
            if($p['kind']==='identity')return is_string($p['code']??null)&&str_starts_with($p['code'],'S134_')&&($scope['code']??null)===$p['code']
                &&in_array($p['degree']??null,['Masters','PhD'],true)&&($scope['degree']??null)===$p['degree']&&is_int($p['department']??null)&&$p['department']>0
                &&($scope['department']??null)===$p['department']&&is_string($p['name']??null)&&str_starts_with($p['name'],'Synthetic134 ');
            return $p['kind']==='mapping'&&is_string($p['programKey']??null)&&str_starts_with($p['programKey'],'synthetic134:')&&($scope['programKey']??null)===$p['programKey']
                &&is_string($p['identityKey']??null)&&preg_match('/^[a-f0-9]{64}$/D',$p['identityKey'])&&($scope['identityKey']??null)===$p['identityKey']
                &&is_string($p['versionHash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$p['versionHash']);
        }
        $v=$p['program']??null;$courses=$p['courses']??null;$expected=$scope['physicalCourses']??null;
        if(!is_array($v)||!is_array($courses)||!array_is_list($courses)||!$courses||!is_array($expected)||count($expected)!==count($courses)
            ||($p['database']??null)!==$g['database']||($p['academicActivationAllowed']??null)!==false||($p['source']['authority']??null)!=='synthetic'
            ||($p['source']['review_Status']??null)!=='synthetic'||($v['review_Status']??null)!=='synthetic'||($p['policy']['review_Status']??null)!=='synthetic'
            ||($v['requirements_JSON']['academicActivationAllowed']??null)!==false||($p['source']['evidence_JSON']['academicActivationAllowed']??null)!==false
            ||!empty($p['studentAssignments'])||!empty($p['admissions'])||!empty($p['sections'])||!empty($p['legacyEquivalencies'])
            ||!is_string($v['program_Key']??null)||!str_starts_with($v['program_Key'],'synthetic134:')||!is_string($v['program_Code']??null)||!str_starts_with($v['program_Code'],'S134_')
            ||!is_string($v['program_Name']??null)||!str_starts_with($v['program_Name'],'Synthetic134 ')||($scope['programCode']??null)!==$v['program_Code']
            ||!in_array($v['degree_Level']??null,['Masters','PhD'],true)||($scope['degree']??null)!==$v['degree_Level']||($scope['department']??null)!==($p['departmentId']??null))return false;
        $seen=[];foreach($courses as$c){$physical=$c['physical']??null;$version=$c['version']??null;$id=$physical['course_ID']??null;$action=$c['physicalAction']??'create-new';
            if(!is_array($physical)||!is_array($version)||!is_string($id)||!preg_match('/^Z134[A-Za-z0-9_-]{1,16}$/D',$id)||isset($seen[$id])
                ||($physical['course_Type']??null)!=='Graduate'||!is_string($physical['course_Name']??null)||!str_starts_with($physical['course_Name'],'Synthetic134 ')
                ||!is_string($version['title']??null)||!str_starts_with($version['title'],'Synthetic134 ')||($version['source_ID']??null)!==$source||($version['review_Status']??null)!=='synthetic'
                ||!is_string($version['course_Key']??null)||!str_starts_with($version['course_Key'],'synthetic134:')||!in_array($action,['create-new','reference-existing'],true))return false;
            $want=$expected[$id]??null;if(!is_array($want)||($want['action']??null)!==$action||($want['physicalHash']??null)!==Identity::hash($physical)
                ||($want['versionHash']??null)!==Identity::hash($version)||!array_key_exists('compatibilityHash',$want)
                ||$want['compatibilityHash']!==(isset($c['versionCompatibility'])?Identity::hash($c['versionCompatibility']):null))return false;
            if($action==='reference-existing'&&($c['approvedPhysicalHash']??null)!==Identity::hash($physical))return false;
            $seen[$id]=true;
        }
        return !array_diff(array_keys($expected),array_keys($seen));
    }

    /** Exact135 disposable Northbridge curriculum journeys; no real source/admission authority. */
    public static function matches135(array $g,array $p,bool $identity=false):bool
    { return self::matchesCurricula($g,$p,$identity,'135'); }

    /** Exact136 target, definition hashes and synthetic identities only. */
    public static function matches136(array $g,array $p,bool $identity=false):bool
    { return self::matchesCurricula($g,$p,$identity,'136'); }

    private static function matchesCurricula(array $g,array $p,bool $identity,string $edition):bool
    {
        if(($g['version']??null)!==1||($g['purpose']??null)!=='synthetic-atomic-publication'.$edition||($g['enabled']??null)!==true
            ||($g['database']??null)!=='northbridge_ow_rebuild_2026_'.$edition||($g['academicActivationAllowed']??null)!==false)return false;
        $hash=Identity::hash($p);$list=$identity?'identityHashes':'publicationHashes';$map=$identity?'identities':'publications';$scope=$g[$map][$hash]??null;
        if(!is_array($g[$list]??null)||!in_array($hash,$g[$list],true)||!is_array($scope))return false;
        $source=$identity?($p['sourceId']??null):($p['source']['source_ID']??null);
        if(!is_string($source)||!str_starts_with($source,'synthetic'.$edition.':')||($scope['sourceId']??null)!==$source)return false;
        if($identity){
            if(($p['kind']??null)!==($scope['kind']??null))return false;
            if($p['kind']==='identity')return is_string($p['code']??null)&&str_starts_with($p['code'],'S'.$edition.'_')&&($scope['code']??null)===$p['code']
                &&in_array($p['degree']??null,['Masters','PhD'],true)&&($scope['degree']??null)===$p['degree']&&is_int($p['department']??null)&&$p['department']>0
                &&($scope['department']??null)===$p['department']&&is_string($p['name']??null)&&str_starts_with($p['name'],'Synthetic'.$edition.' ');
            return $p['kind']==='mapping'&&is_string($p['programKey']??null)&&str_starts_with($p['programKey'],'synthetic'.$edition.':')&&($scope['programKey']??null)===$p['programKey']
                &&is_string($p['identityKey']??null)&&preg_match('/^[a-f0-9]{64}$/D',$p['identityKey'])&&($scope['identityKey']??null)===$p['identityKey']
                &&is_string($p['versionHash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$p['versionHash']);
        }
        $v=$p['program']??null;$courses=$p['courses']??null;$expected=$scope['physicalCourses']??null;
        if(!is_array($v)||!is_array($courses)||!array_is_list($courses)||!$courses||!is_array($expected)||count($expected)!==count($courses)
            ||($p['database']??null)!==$g['database']||($p['academicActivationAllowed']??null)!==false||($p['source']['authority']??null)!=='synthetic'
            ||($p['source']['review_Status']??null)!=='synthetic'||($v['review_Status']??null)!=='synthetic'||($p['policy']['review_Status']??null)!=='synthetic'
            ||($v['requirements_JSON']['academicActivationAllowed']??null)!==false||($p['source']['evidence_JSON']['academicActivationAllowed']??null)!==false
            ||!empty($p['studentAssignments'])||!empty($p['admissions'])||!empty($p['sections'])||!empty($p['legacyEquivalencies'])
            ||!is_string($v['program_Key']??null)||!str_starts_with($v['program_Key'],'synthetic'.$edition.':')||!is_string($v['program_Code']??null)||!str_starts_with($v['program_Code'],'S'.$edition.'_')
            ||!is_string($v['program_Name']??null)||!str_starts_with($v['program_Name'],'Synthetic'.$edition.' ')||($scope['programCode']??null)!==$v['program_Code']
            ||!in_array($v['degree_Level']??null,['Masters','PhD'],true)||($scope['degree']??null)!==$v['degree_Level']||($scope['department']??null)!==($p['departmentId']??null))return false;
        $seen=[];foreach($courses as$c){$physical=$c['physical']??null;$version=$c['version']??null;$id=$physical['course_ID']??null;$action=$c['physicalAction']??'create-new';$versionAction=$c['versionAction']??'create-new';
            if(!is_array($physical)||!is_array($version)||!is_string($id)||!preg_match('/^Z'.$edition.'[A-Za-z0-9_-]{1,16}$/D',$id)||isset($seen[$id])
                ||($physical['course_Type']??null)!=='Graduate'||!is_string($physical['course_Name']??null)||!str_starts_with($physical['course_Name'],'Synthetic'.$edition.' ')
                ||!is_string($version['title']??null)||!str_starts_with($version['title'],'Synthetic'.$edition.' ')||$versionAction==='create-new'&&($version['source_ID']??null)!==$source||($version['review_Status']??null)!=='synthetic'
                ||!is_string($version['course_Key']??null)||!str_starts_with($version['course_Key'],'synthetic'.$edition.':')||!in_array($action,['create-new','reference-existing'],true))return false;
            $want=$expected[$id]??null;if(!is_array($want)||($want['action']??null)!==$action||($want['physicalHash']??null)!==Identity::hash($physical)
                ||($want['versionHash']??null)!==Identity::hash($version)||!array_key_exists('compatibilityHash',$want)
                ||$want['compatibilityHash']!==(isset($c['versionCompatibility'])?Identity::hash($c['versionCompatibility']):null))return false;
            if($action==='reference-existing'&&($c['approvedPhysicalHash']??null)!==Identity::hash($physical))return false;
            if(!in_array($versionAction,['create-new','reference-existing'],true)||($want['versionAction']??'create-new')!==$versionAction)return false;
            if($versionAction==='reference-existing'){
                $s=$c['versionSource']??null;
                if($action!=='reference-existing'||!is_array($s)||($s['source_ID']??null)!==($version['source_ID']??null)
                    ||!str_starts_with($s['source_ID'],'synthetic'.$edition.':')||($s['authority']??null)!=='synthetic'||($s['review_Status']??null)!=='synthetic'
                    ||($want['approvedVersionHash']??null)!==($c['approvedVersionHash']??null)||($c['approvedVersionHash']??null)!==Identity::hash($version)
                    ||($want['approvedVersionSourceHash']??null)!==($c['approvedVersionSourceHash']??null)||($c['approvedVersionSourceHash']??null)!==Identity::hash($s))return false;
            }
            $seen[$id]=true;
        }
        return !array_diff(array_keys($expected),array_keys($seen));
    }

}
