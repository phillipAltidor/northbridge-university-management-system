<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
require_once __DIR__.'/../environment.php';
\runtime_assert_safe_environment();
/** Pinned disposable acceptance scopes, never academic/admission authority. */
final class FixtureScope
{
    /** Reusable engineering fixture adapter; never accepted outside an exact test database. */
    public static function engineering(\PDO $pdo):?array
    {
        $db=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        if(getenv('APP_ENV')!=='test'||getenv('NORTHBRIDGE_GRADUATE_TEST_POLICIES')!=='1'||!preg_match('/^northbridge_[a-z0-9_]+_test_[a-z0-9_]+$/D',$db))return null;
        $file=realpath(getenv('NORTHBRIDGE_ENGINEERING_TEST_SCOPE')?:'');$pin=getenv('NORTHBRIDGE_ENGINEERING_TEST_SCOPE_SHA256');$root=realpath(__DIR__.'/../..');
        if(!$file||str_starts_with($file,$root.'/')||!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin))return null;
        $raw=file_get_contents($file);if(!hash_equals($pin,hash('sha256',$raw)))return null;$scope=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        return ($scope['version']??null)===1&&($scope['database']??null)===$db&&($scope['scope']??null)==='disposable-synthetic-only'&&($scope['reviewed']??null)===true?$scope:null;
    }
    private static function engineeringStudent(\PDO $pdo,int $sid,array $program):bool
    {
        $scope=self::engineering($pdo);$entry=$scope['students'][(string)$sid]??null;
        if(!is_array($entry)||($entry['programKey']??null)!==$program['program_Key']||($entry['programVersionHash']??null)!==Identity::hash($program))return false;
        $q=$pdo->prepare("SELECT u.first_Name,a.profile_JSON FROM User u JOIN NB_AcademicStudent a ON a.student_ID=u.user_ID WHERE u.user_ID=? AND u.user_Type='Student'");$q->execute([$sid]);$r=$q->fetch(\PDO::FETCH_ASSOC);if(!$r||!preg_match('/^Synthetic[0-9]+$/D',$r['first_Name']))return false;$p=json_decode($r['profile_JSON'],true,512,JSON_THROW_ON_ERROR);
        return ($p['studentId']??null)===$sid&&($p['disposableEngineering']??null)===true;
    }
    /** One explicitly pinned integrated demonstration; never an original-person approval. */
    public static function integration147(\PDO $pdo): ?array
    {
        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'northbridge_ow_rebuild_2026_147'
            || getenv('NORTHBRIDGE_INTEGRATED_147_FIXTURES') !== '1'
            || getenv('NORTHBRIDGE_GRADUATE_TEST_POLICIES') !== '1') return null;
        $file = realpath(getenv('NORTHBRIDGE_INTEGRATED_147_SCOPE') ?: '');
        $pin = getenv('NORTHBRIDGE_INTEGRATED_147_SCOPE_SHA256');
        if (!$file || !is_file($file) || !is_readable($file) || str_starts_with($file, realpath(__DIR__.'/../..').'/') || !is_string($pin) || !preg_match('/^[a-f0-9]{64}$/D',$pin)
            || !hash_equals($pin, hash_file('sha256', $file))) return null;
        $raw=file_get_contents($file);$actual=hash('sha256',$raw);if(!hash_equals($pin,$actual))return null;
        static $reviewed=[];$p=$reviewed[$actual]??=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        return ($p['version'] ?? null) === 1 && ($p['database'] ?? null) === 'northbridge_ow_rebuild_2026_147'
            && ($p['scope'] ?? null) === 'disposable-synthetic-only' ? $p : null;
    }
    public static function student147(\PDO $pdo, int $sid, array $program): bool
    {
        if(self::engineeringStudent($pdo,$sid,$program))return true;
        $p = self::integration147($pdo); $entry = $p['students'][(string)$sid] ?? null;
        if (!is_array($entry) || ($entry['programKey'] ?? null) !== $program['program_Key']
            || ($entry['programVersionHash'] ?? null) !== Identity::hash($program)) return false;
        $q = $pdo->prepare("SELECT l.user_Email,a.profile_JSON,r.request_Hash,r.evidence_JSON,r.assignment_ID,b.program_Key,b.effective_Term,b.approval_Status FROM User u JOIN Login l USING(user_ID) JOIN NB_AcademicStudent a ON a.student_ID=u.user_ID JOIN NB_GraduateProvisioningReceipt r ON r.student_ID=u.user_ID JOIN NB_GraduateAssignment b ON b.assignment_ID=r.assignment_ID AND b.student_ID=u.user_ID WHERE u.user_ID=? AND u.user_Type='Student' AND l.user_Type='Student'");
        $q->execute([$sid]); $r=$q->fetch(\PDO::FETCH_ASSOC);
        if (!$r) return false;
        $emailPin=$p['mailRecipients'][(string)$sid]??null;
        $receiptRow=$pdo->prepare('SELECT * FROM NB_GraduateProvisioningReceipt WHERE student_ID=?');$receiptRow->execute([$sid]);$originalReceipt=$receiptRow->fetch(\PDO::FETCH_ASSOC);
        $reviewedEmail=is_array($emailPin)&&($emailPin['email']??null)===$r['user_Email']
            &&$originalReceipt&&($emailPin['provisioningReceiptHash']??null)===Identity::hash($originalReceipt)
            &&filter_var($r['user_Email'],FILTER_VALIDATE_EMAIL)&&preg_match('/^[^@]+@northbridge\.edu$/iD',$r['user_Email']);
        if (!preg_match('/^(?:grad147-[a-z0-9-]+@example\.invalid|synthetic147[a-z0-9]+@northbridge\.edu)$/D', $r['user_Email'])&&!$reviewedEmail) return false;
        $profile=json_decode($r['profile_JSON'],true,512,JSON_THROW_ON_ERROR);
        $receipt=json_decode($r['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
        $admission=$p['allowedAdmissions'][$r['request_Hash']]??null;
        return ($profile['studentId']??null)===$sid && ($profile['disposableAcceptance147']??null)===true
            && ($profile['graduate']['approvalKey']??null)===$r['request_Hash']
            && ($receipt['packet']??null)===$r['request_Hash'] && ($receipt['profileHash']??null)===Identity::hash($profile)
            && is_array($admission) && ($admission['reviewed']??null)===true
            && ($admission['scope']??null)==='disposable-engineering-only'
            && ($receipt['personHash']??null)===($admission['personHash']??null)
            && ($admission['programKey']??null)===$program['program_Key']
            && ($admission['programVersionHash']??null)===Identity::hash($program)
            && $r['program_Key']===$program['program_Key'] && $r['approval_Status']==='approved'
            && (int)$r['effective_Term']===($admission['term']??null);
    }
    /** Display names are editable personal facts, never fixture authority. Exact immutable provenance remains mandatory. */
    public static function curatedStudent147(\PDO $pdo,int $sid):bool
    {
        require_once __DIR__.'/Identity.php';
        $scope=self::integration147($pdo);$entry=$scope['students'][(string)$sid]??null;
        if(!is_array($entry)||!is_string($entry['programKey']??null))return false;
        $q=$pdo->prepare('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?');$q->execute([$entry['programKey']]);$program=$q->fetch(\PDO::FETCH_ASSOC);
        return $program && self::student147($pdo,$sid,$program);
    }
    /** Compatibility for existing preview actors plus exact receipt-bound, renamed graduate students. */
    public static function reviewedAccount147(\PDO $pdo,int $sid):bool
    {
        if(self::integration147($pdo)===null)return false;
        if(self::curatedStudent147($pdo,$sid))return true;
        $q=$pdo->prepare("SELECT u.first_Name,s.student_Type FROM User u LEFT JOIN Student s ON s.student_ID=u.user_ID WHERE u.user_ID=?");$q->execute([$sid]);$r=$q->fetch(\PDO::FETCH_ASSOC);
        // Graduate students must prove the receipt above; the legacy name is insufficient.
        return $r && $r['first_Name']==='Synthetic147' && $r['student_Type']!=='Graduate';
    }
    /** Exact disposable UG correction fixture; never authority for an original attempt. */
    public static function undergraduateCorrection147(\PDO $pdo, int $sid, int $crn): bool
    {
        $engineering=self::engineering($pdo);$case=$engineering['undergraduateCorrections'][(string)$sid][(string)$crn]??null;if(is_array($case)&&($case['reviewed']??null)===true&&($case['synthetic']??null)===true){$q=$pdo->prepare("SELECT h.course_ID,h.semester_ID,a.profile_JSON FROM Student s JOIN User u ON u.user_ID=s.student_ID JOIN NB_AcademicStudent a ON a.student_ID=s.student_ID JOIN Student_History h ON h.student_ID=s.student_ID WHERE s.student_ID=? AND h.CRN=? AND s.student_Type='Undergraduate' AND u.first_Name REGEXP '^Synthetic[0-9]+$'");$q->execute([$sid,$crn]);$r=$q->fetch(\PDO::FETCH_ASSOC);$p=$r?json_decode($r['profile_JSON'],true,512,JSON_THROW_ON_ERROR):null;return$r&&($case['courseId']??null)===$r['course_ID']&&($case['semesterId']??null)===(int)$r['semester_ID']&&($p['studentId']??null)===$sid&&($p['gradeCorrectionFixture']??null)===true;}
        $scope=self::integration147($pdo);$case=$scope['undergraduateCorrections'][(string)$sid][(string)$crn]??null;
        if(!is_array($case)||($case['reviewed']??null)!==true||($case['synthetic']??null)!==true)return false;
        $q=$pdo->prepare("SELECT h.course_ID,h.semester_ID,a.profile_JSON FROM Student s JOIN User u ON u.user_ID=s.student_ID JOIN NB_AcademicStudent a ON a.student_ID=s.student_ID JOIN Student_History h ON h.student_ID=s.student_ID WHERE s.student_ID=? AND h.CRN=? AND s.student_Type='Undergraduate' AND u.user_Type='Student' AND u.first_Name='Synthetic147'");
        $q->execute([$sid,$crn]);$r=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$r||($case['courseId']??null)!==$r['course_ID']||($case['semesterId']??null)!==(int)$r['semester_ID'])return false;
        $p=json_decode($r['profile_JSON'],true,512,JSON_THROW_ON_ERROR);
        return ($p['studentId']??null)===$sid&&($p['gradeCorrectionFixture']??null)===true&&($p['disposableAcceptance147']??null)===true;
    }
    private static function candidate(\PDO $pdo):?string
    {
        return match($pdo->query('SELECT DATABASE()')->fetchColumn()){'northbridge_ow_rebuild_2026_122'=>'122','northbridge_ow_rebuild_2026_124'=>'124','northbridge_ow_rebuild_2026_125'=>'125','northbridge_ow_rebuild_2026_130'=>'130','northbridge_ow_rebuild_2026_131'=>'131','northbridge_ow_rebuild_2026_133'=>'133','northbridge_ow_rebuild_2026_134'=>'134','northbridge_ow_rebuild_2026_135'=>'135','northbridge_ow_rebuild_2026_136'=>'136','northbridge_ow_rebuild_2026_1381'=>'1381',default=>null};
    }
    /** Actual published metadata, synthetic person only; no original-student or operational authority. */
    public static function binding139(\PDO $pdo,int $sid,array $program):bool
    {
        if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='northbridge_ow_rebuild_2026_1391'||getenv('NORTHBRIDGE_GRADUATE_1391_FIXTURES')!=='1'||getenv('NORTHBRIDGE_GRADUATE_TEST_POLICIES')!=='1')return false;
        $path=realpath(getenv('NORTHBRIDGE_GRADUATE_1391_SCOPE')?:'');$root=realpath(__DIR__.'/../..');
        if(!$path||str_starts_with($path,$root.'/')||!is_readable($path)||hash_file('sha256',$path)!==getenv('NORTHBRIDGE_GRADUATE_1391_SCOPE_SHA256'))return false;
        $p=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);$a=$p['bindingStudents'][(string)$sid]??null;
        if(($p['database']??null)!=='northbridge_ow_rebuild_2026_1391'||($p['scope']??null)!=='disposable-synthetic-only'||!is_array($a)||($a['programKey']??null)!==$program['program_Key']||($a['programVersionHash']??null)!==Identity::hash($program))return false;
        $q=$pdo->prepare("SELECT l.user_Email,a.profile_JSON FROM Login l JOIN NB_AcademicStudent a ON a.student_ID=l.user_ID WHERE l.user_ID=? AND l.user_Type='Student'");$q->execute([$sid]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row||!preg_match('/^grad1391-[a-z0-9-]+@example\.invalid$/D',$row['user_Email']))return false;$profile=json_decode($row['profile_JSON'],true,512,JSON_THROW_ON_ERROR);
        return ($profile['disposableAcceptance1391']??null)===true&&($profile['studentId']??null)===$sid;
    }
    private static function scope140(\PDO $pdo):?array
    {
        if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='northbridge_ow_rebuild_2026_1401'||getenv('NORTHBRIDGE_GRADUATE_1401_FIXTURES')!=='1'||getenv('NORTHBRIDGE_GRADUATE_TEST_POLICIES')!=='1')return null;
        $path=realpath(getenv('NORTHBRIDGE_GRADUATE_1401_SCOPE')?:'');$root=realpath(__DIR__.'/../..');if(!$path||str_starts_with($path,$root.'/')||!is_readable($path)||hash_file('sha256',$path)!==getenv('NORTHBRIDGE_GRADUATE_1401_SCOPE_SHA256'))return null;
        $p=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);return ($p['version']??null)===1&&($p['database']??null)==='northbridge_ow_rebuild_2026_1401'&&($p['scope']??null)==='disposable-synthetic-only'?$p:null;
    }
    public static function admission140Packet(\PDO $pdo,array $packet):?array
    {
        $scope=self::engineering($pdo);$a=$scope['allowedAdmissions'][Identity::hash($packet)]??null;
        if(is_array($a)&&($a['reviewed']??null)===true&&($a['scope']??null)==='disposable-engineering-only'){
            foreach(['personHash','programKey','term','employment']as$k)if(($a[$k]??null)!==($packet[$k]??null))return null;
            return$a+['allocator'=>'normal-atomic-allocator','profileMarker'=>'disposableEngineering'];
        }
        if ($pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_147') {
            $scope=self::integration147($pdo);$a=$scope['allowedAdmissions'][Identity::hash($packet)]??null;
            if(!is_array($a)||($a['reviewed']??null)!==true||($a['scope']??null)!=='disposable-engineering-only'
                ||($packet['admissionAuthorization']['synthetic']??null)!==true)return null;
            foreach(['personHash','programKey','term','employment']as$k)if(($a[$k]??null)!==($packet[$k]??null))return null;
            return $a+['allocator'=>'normal-atomic-allocator','profileMarker'=>'disposableAcceptance147'];
        }
        $s=self::scope140($pdo);$a=$s['allowedAdmissions'][Identity::hash($packet)]??null;
        if(!is_array($a)||($a['reviewed']??null)!==true||($a['scope']??null)!=='disposable-engineering-only'||($packet['kind']??null)!=='admission'||($packet['admissionAuthorization']['synthetic']??null)!==true)return null;
        foreach(['personHash','programKey','term','employment']as$k)if(($a[$k]??null)!==($packet[$k]??null))return null;
        return $a+['allocator'=>'normal-atomic-allocator','profileMarker'=>'disposableAcceptance1401'];
    }
    public static function admission140(\PDO $pdo,array $packet,array $person,array $program):?array
    {
        $scope=self::engineering($pdo);if($scope){$a=self::admission140Packet($pdo,$packet);return $a&&preg_match('/^Synthetic[0-9]+$/D',$person['first_name']??'')&&($packet['personHash']??null)===Identity::hash($person)&&($a['programVersionHash']??null)===Identity::hash($program)?$a:null;}
        if ($pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_147') {
            $a=self::admission140Packet($pdo,$packet);
            return $a&&($person['first_name']??null)==='Synthetic147'&&($packet['personHash']??null)===Identity::hash($person)
                &&($packet['programKey']??null)===$program['program_Key']&&($a['programVersionHash']??null)===Identity::hash($program)?$a:null;
        }
        $a=self::admission140Packet($pdo,$packet);return $a&&($person['first_name']??null)==='Synthetic1401'&&($packet['personHash']??null)===Identity::hash($person)&&($packet['programKey']??null)===$program['program_Key']&&($a['programVersionHash']??null)===Identity::hash($program)?$a:null;
    }
    public static function student140(\PDO $pdo,int $sid,array $program):bool
    {
        $s=self::scope140($pdo);if(!$s)return false;
        $q=$pdo->prepare("SELECT r.request_Hash,r.evidence_JSON,a.profile_JSON,l.user_Email,u.first_Name FROM NB_GraduateProvisioningReceipt r JOIN NB_AcademicStudent a ON a.student_ID=r.student_ID JOIN Login l ON l.user_ID=r.student_ID JOIN User u ON u.user_ID=r.student_ID WHERE r.student_ID=? AND u.user_Type='Student' AND l.user_Type='Student'");$q->execute([$sid]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row||$row['first_Name']!=='Synthetic1401'||!preg_match('/^synthetic1401[a-z0-9]+@northbridge\.edu$/D',$row['user_Email']))return false;$a=$s['allowedAdmissions'][$row['request_Hash']]??null;$p=json_decode($row['profile_JSON'],true,512,JSON_THROW_ON_ERROR);$e=json_decode($row['evidence_JSON'],true,512,JSON_THROW_ON_ERROR);
        return is_array($a)&&($a['programKey']??null)===$program['program_Key']&&($a['programVersionHash']??null)===Identity::hash($program)&&($p['studentId']??null)===$sid&&($p['disposableAcceptance1401']??null)===true&&($p['graduate']['approvalKey']??null)===$row['request_Hash']&&($e['profileHash']??null)===Identity::hash($p)&&($e['personHash']??null)===$a['personHash'];
    }
    public static function journey140(\PDO $pdo,int $sid,array $program):?array
    {
        if(!self::student140($pdo,$sid,array_diff_key($program,array_flip(['authority','source_Status','source_URL','edition']))))return null;$p=self::scope140($pdo);$j=$p['journeys'][(string)$sid]??null;
        return is_array($j)&&($j['reviewed']??null)===true&&($j['scope']??null)==='disposable-engineering-only'&&($j['academicActivationAllowed']??null)===false&&($j['registrationOnly']??null)===true&&($j['programKey']??null)===$program['program_Key']&&($j['programVersionHash']??null)===Identity::hash(array_diff_key($program,array_flip(['authority','source_Status','source_URL','edition'])))?$j:null;
    }
    public static function packet(\PDO $pdo):?array
    {
        $n=self::candidate($pdo);if($n===null||getenv('NORTHBRIDGE_GRADUATE_'.$n.'_FIXTURES')!=='1'||getenv('NORTHBRIDGE_GRADUATE_TEST_POLICIES')!=='1')return null;
        $path=realpath(getenv('NORTHBRIDGE_GRADUATE_'.$n.'_SCOPE')?:'');$root=realpath(__DIR__.'/../..');
        if(!$path||!is_readable($path)||str_starts_with($path,$root.'/')||hash_file('sha256',$path)!==getenv('NORTHBRIDGE_GRADUATE_'.$n.'_SCOPE_SHA256'))return null;
        $p=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        return ($p['version']??null)===1&&($p['database']??null)==='northbridge_ow_rebuild_2026_'.$n&&($p['scope']??null)==='disposable-synthetic-only'&&is_array($p['students']??null)&&is_array($p['sources']??null)?$p:null;
    }
    public static function source(\PDO $pdo,string $source):bool
    {
        $p=self::packet($pdo);$n=self::candidate($pdo);return $p!==null&&str_starts_with($source,'synthetic'.$n.':')&&in_array($source,$p['sources'],true);
    }
    public static function student(\PDO $pdo,int $sid,array $program):bool
    {
        $p=self::packet($pdo);$n=self::candidate($pdo);if(!$p||($p['students'][(string)$sid]??null)!==$program['program_Key']||!str_starts_with($program['program_Key'],'synthetic'.$n.':')||!self::source($pdo,$program['source_ID']))return false;
        $q=$pdo->prepare("SELECT l.user_Email,a.profile_JSON FROM Login l JOIN NB_AcademicStudent a ON a.student_ID=l.user_ID WHERE l.user_ID=? AND l.user_Type='Student'");$q->execute([$sid]);$r=$q->fetch();
        if(!$r||!(preg_match('/^grad'.$n.'-[a-z0-9-]+@example\.invalid$/D',$r['user_Email'])||in_array($n,['135','136'],true)&&preg_match('/^synthetic'.$n.'[a-z0-9]+@northbridge\.edu$/D',$r['user_Email'])))return false;
        $profile=json_decode($r['profile_JSON'],true,512,JSON_THROW_ON_ERROR);
        return ($profile['disposableAcceptance'.$n]??null)===true&&($profile['studentId']??null)===$sid;
    }
    /** Exact disposable admission scope; never applies to existing people or a public form. */
    public static function admission135(\PDO $pdo,array $packet,array $person,array $program):?array
    {
        $n=self::candidate($pdo);if(!in_array($n,['135','136'],true))return null;$scope=self::packet($pdo);if(!$scope)return null;
        $hash=Identity::hash($packet);$a=$scope['allowedAdmissions'][$hash]??null;
        if(!is_array($a)||($a['reviewed']??null)!==true||($a['scope']??null)!=='disposable-engineering-only'||!is_int($a['studentId']??null)||$a['studentId']<1
            ||($packet['programKey']??null)!==($program['program_Key']??null)||!str_starts_with($program['program_Key']??'','synthetic'.$n.':')
            ||($a['personHash']??null)!==Identity::hash($person)||($packet['personHash']??null)!==Identity::hash($person)||($a['programVersionHash']??null)!==Identity::hash($program)
            ||($a['term']??null)!==($packet['term']??null)||($a['employment']??null)!==($packet['employment']??null)||!self::source($pdo,$program['source_ID']??'')
            ||($scope['students'][(string)$a['studentId']]??null)!==$program['program_Key'])return null;
        return$a;
    }
    /** Metadata remains nonactivating. Only a pinned tagged student journey can exercise it. */
    public static function journey135(\PDO $pdo,int $sid,array $program):?array
    {
        if($pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_1401')return self::journey140($pdo,$sid,$program);
        if(!in_array(self::candidate($pdo),['135','136'],true)||!self::student($pdo,$sid,$program))return null;$p=self::packet($pdo);$j=$p['journeys'][(string)$sid]??null;
        return is_array($j)&&($j['reviewed']??null)===true&&($j['academicActivationAllowed']??null)===false&&($j['scope']??null)==='disposable-engineering-only'
            &&($j['programKey']??null)===$program['program_Key']&&($j['programVersionHash']??null)===Identity::hash(array_diff_key($program,array_flip(['authority','source_Status','source_URL','edition'])))?$j:null;
    }
    public static function studentJourney135(\PDO $pdo,int $sid):?array
    {
        $engineering=self::engineering($pdo);$entry=$engineering['students'][(string)$sid]??null;if(is_array($entry)){$q=$pdo->prepare('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?');$q->execute([$entry['programKey']??'']);$p=$q->fetch(\PDO::FETCH_ASSOC);$j=$engineering['journeys'][(string)$sid]??null;return$p&&self::engineeringStudent($pdo,$sid,$p)&&is_array($j)&&($j['reviewed']??null)===true&&($j['scope']??null)==='disposable-engineering-only'?$j:null;}

        if($pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_147'){
            $p=self::integration147($pdo);$key=$p['students'][(string)$sid]['programKey']??null;
            if(!is_string($key))return null;$q=$pdo->prepare('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?');$q->execute([$key]);$v=$q->fetch(\PDO::FETCH_ASSOC);$j=$p['journeys'][(string)$sid]??null;
            return$v&&self::student147($pdo,$sid,$v)&&is_array($j)&&($j['reviewed']??null)===true&&($j['scope']??null)==='disposable-engineering-only'?$j:null;
        }
        $n=self::candidate($pdo);if($pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_1401'){$p=self::scope140($pdo);$key=$p['journeys'][(string)$sid]['programKey']??null;if(!is_string($key))return null;$q=$pdo->prepare('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?');$q->execute([$key]);$v=$q->fetch(\PDO::FETCH_ASSOC);return$v?self::journey140($pdo,$sid,$v):null;}if(!in_array($n,['135','136'],true))return null;$p=self::packet($pdo);$key=$p['students'][(string)$sid]??null;if(!is_string($key))return null;
        $q=$pdo->prepare('SELECT * FROM NB_GraduateProgramVersion WHERE program_Key=?');$q->execute([$key]);$v=$q->fetch(\PDO::FETCH_ASSOC);return$v?self::journey135($pdo,$sid,$v):null;
    }
    /** Only tagged acceptance identities can use a simulated academic clock/calendar. */
    public static function timeline135(\PDO $pdo,int $sid):?array
    {
        $j=self::studentJourney135($pdo,$sid);$t=$j['timeline']??null;if(!is_array($t))return null;
        $order=static function($name):?int{if(!is_string($name)||!preg_match('/^(Spring|Fall) (20[0-9]{2})$/D',$name,$m))return null;return(int)$m[2]*2+($m[1]==='Fall'?1:0);};
        $current=$order($t['current_semester']??null);$next=$order($t['next_semester']??null);
        if($current===null||$next!==$current+1||!is_string($j['clock']??null)||!preg_match('/^20\d\d-\d\d-\d\dT\d\d:\d\d:\d\d(?:-04:00|-05:00)$/D',$j['clock']))throw new \DomainException('The isolated academic timeline requires review.');
        return['as_of'=>(new \DateTimeImmutable($j['clock']))->format('Y-m-d'),'current_semester'=>$t['current_semester'],'next_semester'=>$t['next_semester'],'syntheticAcademicDesignOnly'=>true];
    }
}
