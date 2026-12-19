<?php
declare(strict_types=1);

/** Aggregate-only, read-only verification. This class never repairs university records. */
final class DatabaseIntegrity
{
    public function __construct(private PDO $pdo,private ?string $schemaFile=null) {}

    public static function identifier(string $value): string
    {
        if($value===''||str_contains($value,"\0"))throw new InvalidArgumentException('An exact schema identifier is required.');
        return '`'.str_replace('`','``',$value).'`';
    }
    /** MySQL ignores a composite FK if any child component is NULL. */
    public static function orphanSQL(string $table,array $columns,string $parent,array $references): string
    {
        if(!$columns||count($columns)!==count($references))throw new InvalidArgumentException('An exact foreign-key relationship is required.');
        $nonnull=[];$joins=[];
        foreach(array_values($columns)as$i=>$column){$nonnull[]='c.'.self::identifier($column).' IS NOT NULL';$joins[]='p.'.self::identifier(array_values($references)[$i]).'=c.'.self::identifier($column);}
        return 'SELECT COUNT(*) FROM '.self::identifier($table).' c WHERE '.implode(' AND ',$nonnull).' AND NOT EXISTS(SELECT 1 FROM '.self::identifier($parent).' p WHERE '.implode(' AND ',$joins).')';
    }
    /** Multiple nullable unique-key rows are legitimate unless every key component is non-NULL. */
    public static function duplicateSQL(string $table,array $columns): string
    {
        if(!$columns)throw new InvalidArgumentException('Exact unique-key columns are required.');
        $quoted=array_map(self::identifier(...),array_values($columns));
        return 'SELECT COUNT(*) FROM(SELECT 1 FROM '.self::identifier($table).' WHERE '.implode(' AND ',array_map(static fn($c)=>$c.' IS NOT NULL',$quoted)).' GROUP BY '.implode(',',$quoted).' HAVING COUNT(*)>1) duplicate_groups';
    }
    /** Public schema contains definitions only, not row values or credentials. */
    public static function expectedSchema(string $path): array
    {
        $sql=file_get_contents($path);if($sql===false)throw new RuntimeException('The reviewed empty schema is unavailable.');
        preg_match_all('/CREATE TABLE `([^`]+)` \((.*?)\n\) ENGINE=([^\s;]+)/s',$sql,$matches,PREG_SET_ORDER);$tables=[];
        foreach($matches as$m){$columns=[];$indexes=[];$foreign=[];
            foreach(explode("\n",$m[2])as$line){
                if(preg_match('/^\s*`([^`]+)` (.+)$/D',$line,$v)){
                    $definition=rtrim($v[2],',');$type=preg_split('/\s+(?:CHARACTER SET|COLLATE|NOT NULL|NULL|DEFAULT|COMMENT|AUTO_INCREMENT|GENERATED|VIRTUAL|STORED)\b/',$definition,2)[0];
                    $columns[$v[1]]=['type'=>$type,'nullable'=>!str_contains($definition,'NOT NULL')];
                }elseif(preg_match('/^\s*(PRIMARY KEY|UNIQUE KEY `([^`]+)`|KEY `([^`]+)`) \((.+)\)/',$line,$v)){
                    preg_match_all('/`([^`]+)`/',$v[4],$cs);$name=$v[1]==='PRIMARY KEY'?'PRIMARY':($v[2]?:$v[3]);$indexes[$name]=['columns'=>$cs[1],'unique'=>$v[1]==='PRIMARY KEY'||str_starts_with($v[1],'UNIQUE')];
                }elseif(preg_match('/CONSTRAINT `([^`]+)` FOREIGN KEY \((.+?)\) REFERENCES `([^`]+)` \((.+?)\)/',$line,$v)){
                    preg_match_all('/`([^`]+)`/',$v[2],$cs);preg_match_all('/`([^`]+)`/',$v[4],$rs);$foreign[$v[1]]=['columns'=>$cs[1],'referencedTable'=>$v[3],'referencedColumns'=>$rs[1]];
                }
            }
            $tables[$m[1]]=['engine'=>$m[3],'columns'=>$columns,'indexes'=>$indexes,'foreignKeys'=>$foreign];
        }
        preg_match_all('/CREATE TRIGGER `([^`]+)` (BEFORE|AFTER) (INSERT|UPDATE|DELETE) ON `([^`]+)` FOR EACH ROW /',$sql,$triggers,PREG_SET_ORDER);$guards=[];
        foreach($triggers as$t)$guards[$t[1]]=['timing'=>$t[2],'event'=>$t[3],'table'=>$t[4]];
        if(count($tables)!==100||count($guards)!==30||array_sum(array_map(static fn($t)=>count($t['foreignKeys']),$tables))!==227)throw new RuntimeException('The reviewed100-table schema inventory is incomplete.');
        return ['tables'=>$tables,'triggers'=>$guards];
    }
    private function metadata(): array
    {
        $read=function(string $sql):array{return$this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);};
        return [
            'tables'=>$read("SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME"),
            'columns'=>$read('SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION'),
            'indexes'=>$read('SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX'),
            'foreignKeys'=>$read('SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,REFERENCED_TABLE_SCHEMA,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE CONSTRAINT_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION'),
            'constraints'=>$read('SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME'),
            'foreignKeyRules'=>$read('SELECT TABLE_NAME,CONSTRAINT_NAME,UPDATE_RULE,DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME'),
            'triggers'=>$read('SELECT TRIGGER_NAME,EVENT_MANIPULATION,EVENT_OBJECT_TABLE,ACTION_TIMING,ACTION_ORDER,CHAR_LENGTH(ACTION_STATEMENT) AS statement_Length FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME'),
        ];
    }
    private function count(string $sql): int {return(int)$this->pdo->query($sql)->fetchColumn();}
    /** Caller needs full read/schema visibility; ordinary web-account visibility is not certification. */
    public function run(array $expectedPopulation=['undergraduate'=>2200,'masters'=>150,'phd'=>150]): array
    {
        if($this->pdo->inTransaction())throw new LogicException('Database verification owns its read-only snapshot.');
        foreach(['undergraduate','masters','phd']as$key)if(!isset($expectedPopulation[$key])||!is_int($expectedPopulation[$key])||$expectedPopulation[$key]<0)throw new InvalidArgumentException('Exact expected population counts are required.');
        $expected=self::expectedSchema($this->schemaFile??dirname(__DIR__).'/deploy/schema151.sql');$structural=[];$relationships=[];$review=[];
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$this->pdo->exec('SET TRANSACTION READ ONLY');$this->pdo->beginTransaction();
        try{
            $db=(string)$this->pdo->query('SELECT DATABASE()')->fetchColumn();if($db==='')throw new RuntimeException('Select the exact authorized database.');$meta=$this->metadata();$lookup=[];$inventory=[];
            foreach($meta['tables']as$t){$lookup[strtolower($t['TABLE_NAME'])]=$t['TABLE_NAME'];$inventory[$t['TABLE_NAME']]=['engine'=>$t['ENGINE'],'collation'=>$t['TABLE_COLLATION'],'columns'=>[],'indexes'=>[],'constraints'=>[],'rowCount'=>0];}
            $missing=array_values(array_filter(array_keys($expected['tables']),static fn($t)=>!isset($lookup[strtolower($t)])));
            if($missing||count($inventory)!==count($expected['tables']))throw new RuntimeException('Complete reviewed schema visibility is required; verification refused.');
            if(count($meta['triggers'])!==count($expected['triggers']))throw new RuntimeException('Complete30-trigger visibility is required; verification refused.');
            foreach($meta['triggers']as$t){$want=$expected['triggers'][$t['TRIGGER_NAME']]??null;if(!$want||$want['timing']!==$t['ACTION_TIMING']||$want['event']!==$t['EVENT_MANIPULATION']||strcasecmp($want['table'],$t['EVENT_OBJECT_TABLE'])!==0||(int)$t['statement_Length']<1)$structural[]=['trigger'=>$t['TRIGGER_NAME'],'issue'=>'Trigger identity/event/table or definition differs from reviewed inventory.'];}
            foreach($meta['columns']as$c){$table=$c['TABLE_NAME'];unset($c['TABLE_NAME']);$inventory[$table]['columns'][]=$c;}
            $keys=[];foreach($meta['indexes']as$i){$table=$i['TABLE_NAME'];$name=$i['INDEX_NAME'];$keys[$table][$name]??=['unique'=>(int)$i['NON_UNIQUE']===0,'type'=>$i['INDEX_TYPE'],'columns'=>[],'prefixLengths'=>[]];$keys[$table][$name]['columns'][]=$i['COLUMN_NAME'];$keys[$table][$name]['prefixLengths'][]=$i['SUB_PART'];}
            foreach($keys as$t=>$indexes)$inventory[$t]['indexes']=$indexes;
            foreach($meta['constraints']as$c)$inventory[$c['TABLE_NAME']]['constraints'][]=['name'=>$c['CONSTRAINT_NAME'],'type'=>$c['CONSTRAINT_TYPE']];
            foreach($expected['tables']as$name=>$definition){$table=$lookup[strtolower($name)];$actual=$inventory[$table];
                if(strcasecmp((string)$actual['engine'],$definition['engine'])!==0)$structural[]=['table'=>$table,'issue'=>'Storage engine differs from reviewed schema.'];
                $cols=[];foreach($actual['columns']as$c)$cols[$c['COLUMN_NAME']]=$c;
                if(count($cols)!==count($definition['columns']))$structural[]=['table'=>$table,'issue'=>'Column count differs from reviewed schema.'];
                foreach($definition['columns']as$column=>$want){$c=$cols[$column]??null;if(!$c||$c['COLUMN_TYPE']!==$want['type']||($c['IS_NULLABLE']==='YES')!==$want['nullable'])$structural[]=['table'=>$table,'column'=>$column,'issue'=>'Column identity/type/nullability differs from reviewed schema.'];}
                if(count($actual['indexes'])!==count($definition['indexes']))$structural[]=['table'=>$table,'issue'=>'Index inventory differs from reviewed schema.'];
                foreach($definition['indexes']as$index=>$want){$have=$actual['indexes'][$index]??null;if(!$have||$have['columns']!==$want['columns']||$have['unique']!==$want['unique'])$structural[]=['table'=>$table,'index'=>$index,'issue'=>'Index identity/order/uniqueness differs from reviewed schema.'];}
                $inventory[$table]['rowCount']=$this->count('SELECT COUNT(*) FROM '.self::identifier($table));
            }
            $foreign=[];foreach($meta['foreignKeys']as$f){$key=$f['TABLE_NAME'].'.'.$f['CONSTRAINT_NAME'];$foreign[$key]??=['table'=>$f['TABLE_NAME'],'constraint'=>$f['CONSTRAINT_NAME'],'columns'=>[],'referencedTable'=>$f['REFERENCED_TABLE_NAME'],'referencedColumns'=>[],'sameDatabase'=>$f['REFERENCED_TABLE_SCHEMA']===$db];$foreign[$key]['columns'][]=$f['COLUMN_NAME'];$foreign[$key]['referencedColumns'][]=$f['REFERENCED_COLUMN_NAME'];}
            if(count($foreign)!==227)throw new RuntimeException('Complete227-foreign-key visibility is required; verification refused.');
            foreach($foreign as&$f){$expectedTable=null;foreach($expected['tables']as$et=>$def)if(strcasecmp($et,$f['table'])===0){$expectedTable=$def;break;}$want=$expectedTable['foreignKeys'][$f['constraint']]??null;
                if(!$want||!$f['sameDatabase']||$want['columns']!==$f['columns']||strcasecmp($want['referencedTable'],$f['referencedTable'])!==0||$want['referencedColumns']!==$f['referencedColumns'])$structural[]=['table'=>$f['table'],'constraint'=>$f['constraint'],'issue'=>'Foreign-key relationship differs from reviewed schema.'];
                $f['orphans']=$this->count(self::orphanSQL($f['table'],$f['columns'],$f['referencedTable'],$f['referencedColumns']));if($f['orphans']>0)$structural[]=['table'=>$f['table'],'constraint'=>$f['constraint'],'issue'=>'Orphan references','count'=>$f['orphans']];
            }unset($f);
            $duplicates=[];foreach($keys as$table=>$indexes)foreach($indexes as$name=>$index)if($index['unique']){if(in_array(null,$index['columns'],true))throw new RuntimeException('Expression unique-key verification requires explicit support.');$count=$this->count(self::duplicateSQL($table,$index['columns']));$duplicates[]=['table'=>$table,'index'=>$name,'duplicateGroups'=>$count];if($count)$structural[]=['table'=>$table,'index'=>$name,'issue'=>'Duplicate non-NULL unique-key groups','count'=>$count];}
            $checks=[
                'studentRoleMismatch'=>"SELECT COUNT(*) FROM Student s JOIN User u ON u.user_ID=s.student_ID LEFT JOIN Login l ON l.user_ID=s.student_ID WHERE u.user_Type<>'Student' OR l.user_ID IS NULL OR l.user_Type<>'Student'",
                'studentLevelSubtypeMismatch'=>"SELECT COUNT(*) FROM Student s LEFT JOIN Undergraduate u USING(student_ID) LEFT JOIN Graduate_Student g USING(student_ID) WHERE NOT((s.student_Type='Undergraduate' AND u.student_ID IS NOT NULL AND g.student_ID IS NULL) OR(s.student_Type='Graduate' AND g.student_ID IS NOT NULL AND u.student_ID IS NULL))",
                'undergraduateFTPTMismatch'=>"SELECT COUNT(*) FROM Undergraduate s LEFT JOIN Full_Time_Undergraduate f USING(student_ID) LEFT JOIN Part_Time_Undergraduate p USING(student_ID) WHERE NOT((s.undergraduate_student_Type='Full-Time' AND f.student_ID IS NOT NULL AND p.student_ID IS NULL)OR(s.undergraduate_student_Type='Part-Time' AND p.student_ID IS NOT NULL AND f.student_ID IS NULL))",
                'graduateFTPTMismatch'=>"SELECT COUNT(*) FROM Graduate_Student s LEFT JOIN Full_Time_Graduate f USING(student_ID) LEFT JOIN Part_Time_Graduate p USING(student_ID) WHERE NOT((s.graduate_Student_Type='Full-Time' AND f.student_ID IS NOT NULL AND p.student_ID IS NULL)OR(s.graduate_Student_Type='Part-Time' AND p.student_ID IS NOT NULL AND f.student_ID IS NULL))",
                'facultyRoleSubtypeMismatch'=>"SELECT COUNT(*) FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID LEFT JOIN Login l ON l.user_ID=f.faculty_ID LEFT JOIN Full_Time_Faculty ft ON ft.faculty_ID=f.faculty_ID LEFT JOIN Part_Time_Faculty pt ON pt.faculty_ID=f.faculty_ID WHERE u.user_Type<>'Faculty' OR l.user_ID IS NULL OR l.user_Type<>'Faculty' OR NOT((f.faculty_Type='Full-Time' AND ft.faculty_ID IS NOT NULL AND pt.faculty_ID IS NULL)OR(f.faculty_Type='Part-Time' AND pt.faculty_ID IS NOT NULL AND ft.faculty_ID IS NULL))",
                'userLoginRoleMismatch'=>'SELECT COUNT(*) FROM Login l JOIN User u USING(user_ID) WHERE l.user_Type<>u.user_Type',
                'enrollmentSectionSemesterMismatch'=>'SELECT COUNT(*) FROM Enrollment e JOIN Course_Section cs USING(CRN) WHERE e.semester_ID<>cs.semester_ID',
                'historySectionIdentityMismatch'=>'SELECT COUNT(*) FROM Student_History h JOIN Course_Section cs USING(CRN) WHERE h.semester_ID<>cs.semester_ID OR h.course_ID<>cs.course_ID',
                'enrollmentHistoryGradeMismatch'=>'SELECT COUNT(*) FROM Enrollment e JOIN Student_History h USING(student_ID,CRN) WHERE NOT(e.Grade<=>h.Grade) OR e.semester_ID<>h.semester_ID',
                'gradedEnrollmentMissingHistory'=>'SELECT COUNT(*) FROM Enrollment e LEFT JOIN Student_History h USING(student_ID,CRN) WHERE e.Grade IS NOT NULL AND h.student_ID IS NULL',
                'graduateAssignmentDegreeMismatch'=>"SELECT COUNT(*) FROM NB_GraduateAssignment a JOIN Graduate_Student g USING(student_ID) JOIN NB_GraduateProgramVersion p USING(program_Key) WHERE a.approval_Status='approved' AND NOT((g.Program='Master''s' AND p.degree_Level='Masters')OR(g.Program='PhD' AND p.degree_Level='PhD'))",
                'graduateAssignmentMissingIdentityMapping'=>"SELECT COUNT(*) FROM NB_GraduateAssignment a LEFT JOIN NB_GraduateProgramIdentityVersion m USING(program_Key) WHERE a.approval_Status='approved' AND m.program_Key IS NULL",
                'graduateProgramCourseLevelMismatch'=>'SELECT COUNT(*) FROM NB_GraduateProgramCourse pc JOIN NB_GraduateProgramVersion p USING(program_Key) JOIN NB_GraduateCourseVersion c USING(course_Key) WHERE p.degree_Level<>c.degree_Level',
                'attendanceCourseIdentityMismatch'=>'SELECT COUNT(*) FROM Attendance a JOIN Course_Section cs USING(CRN) WHERE a.course_ID<>cs.course_ID',
            ];$relationshipCounts=[];foreach($checks as$label=>$sql){$n=$this->count($sql);$relationshipCounts[$label]=$n;if($n)$relationships[]=['issue'=>$label,'count'=>$n];}
            $population=['undergraduate'=>$this->count("SELECT COUNT(*) FROM Student WHERE student_Type='Undergraduate'"),'masters'=>$this->count("SELECT COUNT(*) FROM Graduate_Student WHERE Program='Master''s'"),'phd'=>$this->count("SELECT COUNT(*) FROM Graduate_Student WHERE Program='PhD'"),'total'=>$this->count('SELECT COUNT(*) FROM Student')];
            $population['expected']=$expectedPopulation;$population['matchesExpected']=true;
            foreach($expectedPopulation as$key=>$want)if($population[$key]!==$want){$population['matchesExpected']=false;$relationships[]=['issue'=>'Expected population differs: '.$key,'count'=>$population[$key],'expected'=>$want];}
            if($population['total']!==$population['undergraduate']+$population['masters']+$population['phd'])$relationships[]=['issue'=>'Some Student degree classifications are unsupported or inconsistent.'];
            $bindingCounts=['graduateStudentsWithApprovedAssignment'=>$this->count("SELECT COUNT(*) FROM Graduate_Student g WHERE EXISTS(SELECT 1 FROM NB_GraduateAssignment a WHERE a.student_ID=g.student_ID AND a.approval_Status='approved')"),'graduateStudentsWithProfile'=>$this->count('SELECT COUNT(*) FROM Graduate_Student g JOIN NB_AcademicStudent a USING(student_ID)'),'graduateProvisioningReceipts'=>$this->count('SELECT COUNT(*) FROM NB_GraduateProvisioningReceipt'),'approvedGraduateProgramVersions'=>$this->count("SELECT COUNT(*) FROM NB_GraduateProgramVersion WHERE review_Status='verified'"),'undergraduateCatalogBindings'=>$this->count('SELECT COUNT(*) FROM NB_UndergraduateProgramCatalogBinding')];
            // Distinguish the prospective curricula actually bound to current students
            // from deliberately preserved legacy/provisional metadata elsewhere.
            $bound="(SELECT DISTINCT program_Key FROM NB_GraduateAssignment WHERE approval_Status='approved')";
            $boundJoin=" FROM NB_GraduateProgramCourse pc JOIN $bound a USING(program_Key) JOIN NB_GraduateCourseVersion c USING(course_Key)";
            $boundCurricula=['programVersions'=>$this->count("SELECT COUNT(*) FROM $bound a"),'programCourseAssociations'=>$this->count('SELECT COUNT(*)'.$boundJoin),'distinctCourseVersions'=>$this->count('SELECT COUNT(DISTINCT c.course_Key)'.$boundJoin),'missingPrerequisiteGraphs'=>$this->count('SELECT COUNT(DISTINCT c.course_Key)'.$boundJoin.' WHERE c.prerequisites_JSON IS NULL'),'missingCorequisiteGraphs'=>$this->count('SELECT COUNT(DISTINCT c.course_Key)'.$boundJoin.' WHERE c.corequisites_JSON IS NULL'),'provisionalCourseVersions'=>$this->count("SELECT COUNT(DISTINCT c.course_Key)".$boundJoin." WHERE c.review_Status='provisional'"),'missingPhysicalCourseIdentity'=>$this->count('SELECT COUNT(DISTINCT c.course_Key)'.$boundJoin.' WHERE c.relational_Course_ID IS NULL'),'meaning'=>'Exact approved assignments and physical/schema graph presence only; graph content, source authority and operation eligibility remain independently validated by accepted academic services.'];
            $roster='(SELECT student_ID,CRN,semester_ID FROM Enrollment UNION SELECT student_ID,CRN,semester_ID FROM Student_History)';
            $capacity="(SELECT cs.CRN,cs.available_Seats,CASE WHEN a.CRN IS NOT NULL AND c.course_ID IS NOT NULL THEN JSON_UNQUOTE(JSON_EXTRACT(a.source_JSON,'$.capacity')) ELSE '10' END capacity,COALESCE(r.n,0) registered FROM Course_Section cs LEFT JOIN NB_AcademicSection a USING(CRN) LEFT JOIN NB_AcademicCourse c ON c.course_ID=cs.course_ID LEFT JOIN(SELECT x.CRN,x.semester_ID,COUNT(*) n FROM $roster x GROUP BY x.CRN,x.semester_ID)r ON r.CRN=cs.CRN AND r.semester_ID=cs.semester_ID)";
            $seatCounts=['invalidReviewedCapacity'=>$this->count("SELECT COUNT(*) FROM $capacity v WHERE capacity IS NULL OR capacity NOT REGEXP '^[0-9]+$' OR CAST(capacity AS UNSIGNED)<1 OR CAST(capacity AS UNSIGNED)>10"),'registeredAboveCapacity'=>$this->count("SELECT COUNT(*) FROM $capacity v WHERE registered>CAST(capacity AS UNSIGNED)"),'storedSeatsMismatch'=>$this->count("SELECT COUNT(*) FROM $capacity v WHERE capacity REGEXP '^[0-9]+$' AND available_Seats<>CAST(capacity AS SIGNED)-registered"),'storedSeatsOutsideZeroToTen'=>$this->count('SELECT COUNT(*) FROM Course_Section WHERE available_Seats<0 OR available_Seats>10')];
            foreach($seatCounts as$label=>$count)if($count)$relationships[]=['issue'=>$label,'count'=>$count];
            $reviewQueries=[
                'usersWithoutLoginArchivalOrReview'=>'SELECT COUNT(*) FROM User u LEFT JOIN Login l USING(user_ID) WHERE l.user_ID IS NULL',
                'graduateStudentsWithoutApprovedAssignment'=>"SELECT COUNT(*) FROM Graduate_Student g WHERE NOT EXISTS(SELECT 1 FROM NB_GraduateAssignment a WHERE a.student_ID=g.student_ID AND a.approval_Status='approved')",
                'graduateCourseVersionsMissingPrerequisiteGraph'=>'SELECT COUNT(*) FROM NB_GraduateCourseVersion WHERE prerequisites_JSON IS NULL',
                'graduateCourseVersionsMissingCorequisiteGraph'=>'SELECT COUNT(*) FROM NB_GraduateCourseVersion WHERE corequisites_JSON IS NULL',
                'graduateCourseVersionsProvisional'=>"SELECT COUNT(*) FROM NB_GraduateCourseVersion WHERE review_Status='provisional'",
                'sectionsWithoutReviewedMeetings'=>'SELECT COUNT(*) FROM Course_Section cs WHERE NOT EXISTS(SELECT 1 FROM NB_AcademicMeeting m WHERE m.CRN=cs.CRN)',
                'springGraduateSectionsWithoutReviewedMeetings'=>"SELECT COUNT(*) FROM Course_Section cs JOIN Course c USING(course_ID) JOIN Semester s USING(semester_ID) WHERE c.course_Type='Graduate' AND s.semester_Name='Spring 2027' AND NOT EXISTS(SELECT 1 FROM NB_AcademicMeeting m WHERE m.CRN=cs.CRN)",
                'springUndergraduateZeroAllocationSections'=>"SELECT COUNT(*) FROM Course_Section cs JOIN Course c USING(course_ID) JOIN Semester s USING(semester_ID) JOIN Faculty_Department fd ON fd.faculty_ID=cs.faculty_ID AND fd.dept_ID=c.dept_ID WHERE c.course_Type='Undergraduate' AND s.semester_Name='Spring 2027' AND fd.percent_Time<=0",
                'partTimeAdvisorRelationships'=>"SELECT COUNT(*) FROM Advisor a JOIN Faculty f USING(faculty_ID) WHERE f.faculty_Type='Part-Time'",
                'facultyAboveFifteenAdvisees'=>'SELECT COUNT(*) FROM(SELECT faculty_ID FROM Advisor GROUP BY faculty_ID HAVING COUNT(*)>15)x',
                'statisticsMembersWithoutReviewedFullTimeAccess'=>"SELECT COUNT(*) FROM Stat_Dept_Member m WHERE NOT EXISTS(SELECT 1 FROM NB_StatisticsAccess a WHERE a.stat_Member_ID=m.stat_Member_ID AND a.employment_Status='Full-Time' AND a.review_Status='approved' AND a.security_Level='Read-Only' AND NOT EXISTS(SELECT 1 FROM NB_StatisticsAccess child WHERE child.previous_ID=a.review_ID))",
            ];$reviewCounts=[];foreach($reviewQueries as$label=>$sql){$n=$this->count($sql);$reviewCounts[$label]=$n;if($n)$review[]=['category'=>$label,'count'=>$n,'meaning'=>'Preserved recorded state requires its existing project/evidence review; this verifier grants no authority and makes no repair.'];}
            $stats=$this->pdo->query("SELECT s.student_Type,COUNT(*) n FROM Student s JOIN User u ON u.user_ID=s.student_ID JOIN Login l ON l.user_ID=s.student_ID WHERE u.user_Type='Student' AND l.user_Type='Student' GROUP BY s.student_Type")->fetchAll(PDO::FETCH_KEY_PAIR);$statisticsPopulation=['undergraduate'=>(int)($stats['Undergraduate']??0),'graduate'=>(int)($stats['Graduate']??0)];
            if($statisticsPopulation['undergraduate']!==$population['undergraduate']||$statisticsPopulation['graduate']!==$population['masters']+$population['phd'])$relationships[]=['issue'=>'Statistics authenticated population differs from Student/degree totals.'];
            if($this->metadata()!==$meta)throw new RuntimeException('Schema changed during read-only verification; no consistent certification produced.');
            $this->pdo->rollBack();
            return ['format'=>'northbridge-database-integrity-v1','status'=>$structural||$relationships?'FAIL':($review?'STRUCTURAL_CHECKS_PASSED_WITH_REVIEW_ITEMS':'PASS'),'database'=>$db,'readOnlySnapshot'=>true,'writesExecuted'=>0,'scope'=>'Aggregate/schema information only. No person IDs/names/emails, credential values or individual academic histories are returned.','inventory'=>$inventory,'totals'=>['tables'=>count($inventory),'columns'=>count($meta['columns']),'indexes'=>count($meta['indexes'])?array_sum(array_map('count',$keys)):0,'uniqueKeysChecked'=>count($duplicates),'foreignKeysChecked'=>count($foreign),'triggers'=>count($meta['triggers']),'checkConstraints'=>count(array_filter($meta['constraints'],static fn($c)=>$c['CONSTRAINT_TYPE']==='CHECK')),'rows'=>array_sum(array_column($inventory,'rowCount'))],'foreignKeys'=>array_values($foreign),'foreignKeyRules'=>$meta['foreignKeyRules'],'uniqueKeyChecks'=>$duplicates,'triggers'=>$meta['triggers'],'structuralErrors'=>$structural,'relationshipErrors'=>$relationships,'population'=>$population,'statisticsPopulation'=>$statisticsPopulation,'relationships'=>$relationshipCounts,'bindings'=>$bindingCounts,'boundCurricula'=>$boundCurricula,'seats'=>$seatCounts,'reviewCounts'=>$reviewCounts,'reviewRequired'=>$review,'limitations'=>['A structural/schema pass is not academic source approval or graduation clearance.','GPA/earned-credit/audit calculation correctness is covered by candidate-specific accepted functional/browser tests; this tool does not invent or reconcile academic outcomes.','Restore/portability requires the separately accepted populated backup and exact trigger assets and an actual target-engine rehearsal.','The exact prior approved grading policy remains unchanged; no grading windows are introduced.']];
        }finally{if($this->pdo->inTransaction())$this->pdo->rollBack();}
    }
}
