<?php
declare(strict_types=1);
namespace Northbridge\Graduate;

require_once __DIR__.'/OfferingAuthorization.php';

/** Read existing operator-reviewed authority; never creates an academic approval. */
final class AcademicOperations
{
    public const OPERATIONS = ['registration', 'progression', 'grading', 'correction'];

    public static function registry(): array
    {
        $file = realpath(getenv('NORTHBRIDGE_GRADUATE_OPERATION_APPROVAL_FILE') ?: '');
        $pin = getenv('NORTHBRIDGE_GRADUATE_OPERATION_APPROVAL_SHA256');
        $root = realpath(__DIR__.'/../..');
        if (!$file || str_starts_with($file, $root.'/') || !is_readable($file)
            || !is_string($pin) || !preg_match('/^[a-f0-9]{64}$/D', $pin)
            || !hash_equals($pin, hash_file('sha256', $file))) {
            throw new \DomainException('Separate graduate operation approval requires review.');
        }
        $raw=file_get_contents($file);$actual=hash('sha256',$raw);if(!hash_equals($pin,$actual))throw new \DomainException('Graduate operation registry changed.');
        static $registries=[];$r=$registries[$actual]??=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if (($r['version'] ?? null) !== 1 || !is_array($r['operations'] ?? null)) {
            throw new \DomainException('Graduate operation approval format requires review.');
        }
        return $r;
    }

    public static function facts(\PDO $pdo, int $student, int $term): array
    {
        $q = $pdo->prepare('SELECT s.*,g.Program,g.dept_ID,g.graduate_Student_Type FROM Student s JOIN Graduate_Student g USING(student_ID) WHERE s.student_ID=?');
        $q->execute([$student]); $person = $q->fetch(\PDO::FETCH_ASSOC);
        $q = $pdo->prepare("SELECT * FROM NB_GraduateAssignment WHERE student_ID=? AND effective_Term<=? AND approval_Status='approved' ORDER BY effective_Term DESC,assignment_ID DESC LIMIT 1");
        $q->execute([$student, $term]); $assignment = $q->fetch(\PDO::FETCH_ASSOC);
        if (!$person || !$assignment) throw new \DomainException('Exact graduate assignment requires review.');
        $q = $pdo->prepare('SELECT * FROM Student_History WHERE student_ID=? ORDER BY semester_ID,CRN,course_ID');
        $q->execute([$student]);
        return ['student'=>$person, 'assignment'=>$assignment, 'history'=>$q->fetchAll(\PDO::FETCH_ASSOC)];
    }

    public static function resolve(\PDO $pdo, int $student, int $term, string $operation): array
    {
        if (!in_array($operation, self::OPERATIONS, true)) throw new \DomainException('Unsupported graduate operation.');
        $r = self::registry(); $db = $pdo->query('SELECT DATABASE()')->fetchColumn();
        $entry = $r['operations'][$student.':'.$term.':'.$operation] ?? null;
        $p = $entry['payload'] ?? null; $a = $entry['approval'] ?? null;
        if (($r['targets'][$db]['reviewed'] ?? null) !== true || !is_array($p) || !is_array($a)
            || ($a['status'] ?? null) !== 'approved' || ($a['revoked'] ?? null) !== false
            || !is_bool($a['synthetic'] ?? null) || in_array(Identity::hash($p), $r['revoked'] ?? [], true)
            || ($a['packetHash'] ?? null) !== Identity::hash($p) || ($a['targetDatabase'] ?? null) !== $db) {
            throw new \DomainException('The exact graduate operation is not authorized.');
        }
        if (($r['targets'][$db]['scope'] ?? null) === 'synthetic-only' && $a['synthetic'] !== true) {
            throw new \DomainException('Disposable authority cannot be relabeled as real academic approval.');
        }
        if (($p['version'] ?? null) !== 1 || ($p['kind'] ?? null) !== 'graduate-academic-operation'
            || ($p['operation'] ?? null) !== $operation || ($p['studentId'] ?? null) !== $student
            || ($p['term'] ?? null) !== $term || ($p['targetDatabase'] ?? null) !== $db) {
            throw new \DomainException('Graduate operation identity or target differs.');
        }
        $fields=['version','kind','operation','studentId','assignmentId','term','targetDatabase','programKey','factsHash','metadataHash'];
        $specific=match($operation){'registration'=>['actions','sections'],'progression'=>['doctoralProgression','doctoralRequirementsHash'],'grading'=>['facultyId','sections','window','qualification','rosterStudentIds','syntheticClock'],'correction'=>['sections','actorId','allowedGrades','policyRevision']};
        if(array_diff(array_keys($p),array_merge($fields,$specific)))throw new \DomainException('The operation packet contains unsupported or escalating authority.');
        $facts = self::facts($pdo, $student, $term);
        $metadata = OfferingAuthorization::metadata($pdo, $facts['assignment']['program_Key']);
        $identity=(new Identity($pdo))->student($student,$term);
        if(!$identity||($identity['program']['program_Key']??null)!==$facts['assignment']['program_Key'])throw new \DomainException('Reviewed graduate identity and binding evidence are required.');
        $pinnedFacts=$operation==='grading'?array_diff_key($facts,['history'=>true]):$facts;
        if(in_array($operation,['registration','progression'],true)&&($p['factsHash']??null)!==Identity::hash($pinnedFacts)){
            require_once __DIR__.'/../academic/grade-corrections.php';
            $base=grade_correction_base_facts($pdo,$student,$facts);
            if(($p['factsHash']??null)===Identity::hash($base))$pinnedFacts=$base;
            else{require_once __DIR__.'/../final-grade-policy.php';$projectBase=\final_grade_base_facts($pdo,$student,$base);if(($p['factsHash']??null)===Identity::hash($projectBase))$pinnedFacts=$projectBase;}
        }
        foreach (['factsHash'=>Identity::hash($pinnedFacts), 'assignmentId'=>(int)$facts['assignment']['assignment_ID'],
            'programKey'=>$facts['assignment']['program_Key'], 'metadataHash'=>Identity::hash($metadata)] as $k=>$v) {
            if (($p[$k] ?? null) !== $v) throw new \DomainException('Graduate operation evidence is stale.');
        }
        $at = strtotime($a['approvedAt'] ?? ''); $end = strtotime($a['expiresAt'] ?? '');
        if (!$at || !$end || $at > time() || $end <= time() || $end <= $at) throw new \DomainException('Graduate operation authority is expired or not yet valid.');
        foreach (['ownerDecisionId','operatorApprovalId','ownerName','operatorName'] as $k) {
            if (!is_string($a[$k] ?? null) || trim($a[$k]) === '') throw new \DomainException('Independent owner/operator approval evidence is required.');
        }
        BindingAuthorization::artifacts($a);
        $actor = $a['actorId'] ?? null;
        if (!is_int($actor) || $actor < 1) throw new \DomainException('The approving Write Admin requires review.');
        $q = $pdo->prepare("SELECT 1 FROM Admin a JOIN User u ON u.user_ID=a.admin_ID JOIN Login l ON l.user_ID=a.admin_ID WHERE a.admin_ID=? AND a.security_Level='Write' AND u.user_Type='Admin' AND l.user_Type='Admin' AND l.lock_var=0".($pdo->inTransaction()?' FOR SHARE':''));
        $q->execute([$actor]); if (!$q->fetchColumn()) throw new \DomainException('The approving Admin is unavailable or no longer Write-enabled.');
        if ($a['synthetic'] && !FixtureScope::student147($pdo, $student, $metadata['version'])) {
            throw new \DomainException('Synthetic operation approval cannot apply to an original student or another environment.');
        }
        return ['operation'=>$operation, 'packetHash'=>Identity::hash($p), 'payload'=>$p, 'approval'=>$a];
    }

    public static function permissions(\PDO $pdo, int $student, int $term): array
    {
        $out = ['admission'=>false,'binding'=>false,'registration'=>false,'progression'=>false,
            'grading'=>false,'supervision'=>false,'graduationClearance'=>false];
        foreach (self::OPERATIONS as $operation) {
            try { self::resolve($pdo, $student, $term, $operation); $out[$operation] = true; }
            catch (\Throwable) { /* Each missing permission stays independently denied. */ }
        }
        return $out;
    }

    public static function registration(\PDO $pdo, int $student, array $section, string $action): array
    {
        $term = Repository::term($section['semester_Name'] ?? '');
        if ($term === null || !in_array($action, ['register','drop'], true)) throw new \DomainException('Graduate registration scope requires review.');
        $e = self::resolve($pdo, $student, $term, 'registration'); $p = $e['payload'];
        if (!is_array($p['actions'] ?? null) || !array_is_list($p['actions'])
            || array_diff($p['actions'], ['register','drop']) || !in_array($action, $p['actions'], true)) {
            throw new \DomainException('This graduate enrollment action is not authorized.');
        }
        $scope = $p['sections'][(string)($section['CRN'] ?? '')] ?? null;
        if (!is_array($scope) || ($scope['courseId'] ?? null) !== ($section['course_ID'] ?? null)
            || ($scope['semesterId'] ?? null) !== (int)($section['semester_ID'] ?? 0)) {
            throw new \DomainException('This graduate offering is outside the approved enrollment scope.');
        }
        $q=$pdo->prepare('SELECT * FROM Course_Section WHERE CRN=?');$q->execute([(int)$section['CRN']]);$row=$q->fetch(\PDO::FETCH_ASSOC);
        if (!$row) throw new \DomainException('Graduate offering no longer exists.');
        unset($row['available_Seats']);
        if (($scope['sectionHash'] ?? null) !== Identity::hash($row)) throw new \DomainException('The reviewed graduate section changed.');
        // Existing offering/qualification checks remain authoritative for actual published sections.
        require_once __DIR__.'/../section-management.php';
        OfferingAuthorization::resourceQualification($pdo, $row, []);
        return $e;
    }
}
