<?php
declare(strict_types=1);
require_once __DIR__.'/schedule.php';
require_once __DIR__.'/admin-permissions.php';
require_once __DIR__.'/academic/course-versions.php';

/** One mutation boundary for section updates and Faculty replacement. No academic authoring. */
final class SectionManagement
{
    public function __construct(private PDO $pdo,private int $adminID,private ?Closure $clock=null) {}
    /** Trusted test clock only; HTTP always uses the actual university clock. */
    public function now(): DateTimeImmutable { $p=require __DIR__.'/../config/registration-windows.php';return ($this->clock?($this->clock)():academic_today())->setTimezone(new DateTimeZone($p['timezone'])); }
    public function record(int $crn,bool $lock=false): array
    {
        $q=$this->pdo->prepare('SELECT CRN,course_ID,section_No,faculty_ID,time_Slot_ID,room_ID,semester_ID,available_Seats FROM Course_Section WHERE CRN=?'.($lock?' FOR UPDATE':''));$q->execute([$crn]);
        if(!$s=$q->fetch())throw new DomainException('Course section could not be found.');
        return $s;
    }
    public function context(int $crn): array
    {
        $s=$this->record($crn);$q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$s['semester_ID']]);$term=$q->fetchColumn();
        $q=$this->pdo->prepare('SELECT * FROM NB_AcademicMeeting WHERE CRN=? ORDER BY ordinal');$q->execute([$crn]);$meetings=$q->fetchAll();
        $q=$this->pdo->prepare('SELECT * FROM NB_AcademicSection WHERE CRN=?');$q->execute([$crn]);$source=$q->fetch()?:null;
        try{$capacity=schedule_section_capacity($this->pdo,$crn);}catch(RuntimeException|JsonException $e){throw new DomainException('Reviewed section capacity or catalog metadata is invalid. Registrar review is required.');}
        return ['section'=>$s,'term'=>$term,'meetings'=>$meetings,'source'=>$source,'capacity'=>$capacity];
    }
    public static function version(array $context): string {return hash('sha256',json_encode($context,JSON_THROW_ON_ERROR));}
    /** Review dates and actual day/period pairs, never a legacy Cartesian product. */
    public static function validateMeetings(array $rows): void
    {
        if(!$rows)throw new DomainException('Verified meeting dates are missing. This section requires schedule review before changes.');
        $days=['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        foreach($rows as$r){
            if(!in_array($r['day_Of_Week']??null,$days,true))throw new DomainException('The section has invalid meeting days. Schedule review is required.');
            foreach(['start_Date','end_Date']as$k){$v=$r[$k]??null;$d=is_string($v)?DateTimeImmutable::createFromFormat('!Y-m-d',$v):false;if(!$d||$d->format('Y-m-d')!==$v)throw new DomainException('Verified meeting dates are missing or invalid. Schedule review is required.');}
            foreach(['start_Time','end_Time']as$k)if(!is_string($r[$k]??null)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',$r[$k]))throw new DomainException('The section has invalid meeting periods. Schedule review is required.');
            if($r['start_Time']>=$r['end_Time']||$r['start_Date']>$r['end_Date']||!academic_portal_meetings_overlap([$r],[$r]))throw new DomainException('The section has contradictory meeting information. Schedule review is required.');
        }
        for($i=0;$i<count($rows);$i++)for($j=$i+1;$j<count($rows);$j++)if(academic_portal_meetings_overlap([$rows[$i]],[$rows[$j]]))throw new DomainException('The section has ambiguous overlapping meetings. Schedule review is required.');
    }
    /** Requires transaction + Faculty/Section resource locks held by the caller. Reusable for future authoring. */
    public function validateResources(array $before,array $after,array $context,bool $lockResources=true): void
    {
        if(section_cancelled($this->pdo,(int)$after['CRN']))throw new DomainException('This section has been cancelled. Its historical identity is preserved.');
        $p=require __DIR__.'/../config/registration-windows.php';$curated=false;
        if($this->pdo->query('SELECT DATABASE()')->fetchColumn()==='northbridge_ow_rebuild_2026_147'){
            require_once __DIR__.'/graduate/OfferingAuthorization.php';$scope=\Northbridge\Graduate\FixtureScope::integration147($this->pdo);
            $curated=is_array($scope)&&in_array((int)$after['CRN'],$scope['sectionCrns']??[],true);
            if($curated)$p=\Northbridge\Graduate\OfferingAuthorization::calendar($this->pdo);
        }
        $calendar=$p['terms'][$context['term']]['parts']['full']??null;$today=$this->now()->format('Y-m-d');
        if(!$calendar||(!in_array($context['term'],['Fall 2026','Spring 2027'],true)&&!$curated)||$today>$calendar['end'])throw new DomainException('Only reviewed current Fall 2026 and upcoming Spring 2027 sections can be updated.');
        if($before['time_Slot_ID']!==$after['time_Slot_ID']&&$today>=$calendar['start'])throw new DomainException('The meeting time cannot change after the semester has started.');
        foreach(['CRN','course_ID','section_No','semester_ID','time_Slot_ID']as$k)if($before[$k]!==$after[$k])throw new DomainException('Course, section identity and reviewed meeting times are protected. A reviewed schedule change is required.');
        self::validateMeetings($context['meetings']);
        foreach($context['meetings']as$m)if($m['start_Date']<$calendar['start']||$m['end_Date']>$calendar['end'])throw new DomainException('Meeting dates disagree with the reviewed semester. Schedule review is required.');
        $q=$this->pdo->prepare('SELECT c.dept_ID,c.course_Type,a.definition_JSON FROM Course c LEFT JOIN NB_AcademicCourse a ON a.course_ID=c.course_ID WHERE c.course_ID=?');$q->execute([$after['course_ID']]);$course=$q->fetch();
        if(!$course)throw new DomainException('The course requires catalog review.');
        if($course['course_Type']==='Graduate'){require_once __DIR__.'/graduate/OfferingAuthorization.php';\Northbridge\Graduate\OfferingAuthorization::resourceQualification($this->pdo,$after,$context);}
        $effective = max($today, min(array_column($context['meetings'], 'start_Date')));
        $this->validateFacultyEligibility(
            (int)$after['faculty_ID'], (int)$course['dept_ID'], (int)$after['semester_ID'],
            (int)$after['CRN'], $effective, $lockResources
        );
        if((int)$before['faculty_ID']!==(int)$after['faculty_ID']){
            $q=$this->pdo->prepare('SELECT faculty_Type FROM Faculty WHERE faculty_ID=?');$q->execute([$before['faculty_ID']]);
            if($q->fetchColumn()==='Part-Time'){$q=$this->pdo->prepare('SELECT COUNT(*) FROM Course_Section WHERE semester_ID=? AND faculty_ID=? AND CRN<>?'.section_active_sql($this->pdo));$q->execute([$before['semester_ID'],$before['faculty_ID'],$before['CRN']]);if((int)$q->fetchColumn()!==1)throw new DomainException('Removing this assignment would violate the part-time one-section requirement. An approved coordinated reassignment is required.');}
        }
        $room=$this->validateRoomResources($before,$after,$context,$course,$lockResources);
        $relation=academic_portal_meeting_relation($this->pdo);$q=$this->pdo->prepare("SELECT s.CRN AS section_CRN,m.* FROM Course_Section s LEFT JOIN $relation m ON m.CRN=s.CRN WHERE s.semester_ID=? AND s.CRN<>? AND (s.faculty_ID=? OR s.room_ID IN(SELECT room_ID FROM Room WHERE Bldg_ID=? AND room_Number=?))".section_active_sql($this->pdo,'s.')." ORDER BY s.CRN");$q->execute([$after['semester_ID'],$after['CRN'],$after['faculty_ID'],$room['Bldg_ID'],$room['room_Number']]);
        $this->validateResourceConflicts($q, $context['meetings']);
    }

    private function validateFacultyEligibility(
        int $facultyID, int $departmentID, int $semesterID, int $excludedCRN,
        string $effective, bool $lockResources
    ): void {
        $share = $lockResources ? ' FOR SHARE' : '';
        $update = $lockResources ? ' FOR UPDATE' : '';
        $query = $this->pdo->prepare("SELECT f.faculty_Type FROM Faculty f
            JOIN User u ON u.user_ID=f.faculty_ID JOIN Login l ON l.user_ID=f.faculty_ID
            WHERE f.faculty_ID=? AND u.user_Type='Faculty' AND l.user_Type='Faculty'");
        $query->execute([$facultyID]);
        $type = $query->fetchColumn();
        if (!in_array($type, ['Full-Time','Part-Time'], true)) {
            throw new DomainException('Select a valid full-time or part-time Faculty account.');
        }
        $query = $this->pdo->prepare('SELECT dept_ID,percent_Time,date_Of_Appointment FROM Faculty_Department WHERE faculty_ID=?'.$share);
        $query->execute([$facultyID]);
        $appointments = $query->fetchAll();
        $appointment = null;
        $total = 0;
        foreach ($appointments as $row) {
            $total += (int)round((float)$row['percent_Time'] * 100);
            if ((int)$row['dept_ID'] === $departmentID) $appointment = $row;
        }
        $fullTime = $type === 'Full-Time';
        if (!$appointment || (float)$appointment['percent_Time'] <= 0 || $appointment['date_Of_Appointment'] > $effective
            || $total > 10000 || count($appointments) > ($fullTime ? 3 : 1)) {
            throw new DomainException('Choose Faculty with an active teaching appointment in the course department and consistent appointment allocations.');
        }
        $subtype = $fullTime ? 'Full_Time_Faculty' : 'Part_Time_Faculty';
        $other = $fullTime ? 'Part_Time_Faculty' : 'Full_Time_Faculty';
        $query = $this->pdo->prepare("SELECT * FROM `$subtype` WHERE faculty_ID=?".$update);
        $query->execute([$facultyID]);
        $employment = $query->fetch();
        $query = $this->pdo->prepare("SELECT 1 FROM `$other` WHERE faculty_ID=?");
        $query->execute([$facultyID]);
        if (!$employment || $query->fetchColumn() || (!$fullTime && $employment['DOA'] > $effective)) {
            throw new DomainException('The Faculty appointment or employment record requires review.');
        }
        $query = $this->pdo->prepare('SELECT COUNT(*) FROM Course_Section WHERE semester_ID=? AND faculty_ID=? AND CRN<>?'.section_active_sql($this->pdo));
        $query->execute([$semesterID, $facultyID, $excludedCRN]);
        if ((int)$query->fetchColumn() >= ($fullTime ? 2 : 1)) {
            throw new DomainException('This assignment exceeds the Faculty semester teaching-load maximum.');
        }
    }

    private function validateResourceConflicts(iterable $rows, array $meetings): void
    {
        $patterns = [];
        foreach ($rows as $row) $patterns[$row['section_CRN']][] = $row;
        foreach ($patterns as $pattern) {
            self::validateMeetings($pattern);
            if (academic_portal_meetings_overlap($meetings, $pattern)) {
                throw new DomainException('The Faculty member or teaching room has a conflicting course section.');
            }
        }
    }

    /** Candidates for an ordinary course, with the same faculty checks used at save time. */
    public function creationFaculty(int $departmentID, int $semesterID, string $effective, array $meetings): array
    {
        $query = $this->pdo->prepare("SELECT f.faculty_ID, f.faculty_Type, u.first_Name, u.middle_Name, u.last_Name
            FROM Faculty f JOIN User u ON u.user_ID=f.faculty_ID JOIN Login l USING (user_ID)
            JOIN Faculty_Department fd USING (faculty_ID)
            WHERE fd.dept_ID=? AND fd.percent_Time>0 AND fd.date_Of_Appointment<=?
              AND u.user_Type='Faculty' AND l.user_Type='Faculty' AND f.faculty_Type IN ('Full-Time','Part-Time')
            ORDER BY u.last_Name,u.first_Name,f.faculty_ID");
        $query->execute([$departmentID, $effective]);
        $members = $query->fetchAll();
        $conflicts = null;
        if ($meetings) {
            self::validateMeetings($meetings);
            $relation = academic_portal_meeting_relation($this->pdo);
            $conflicts = $this->pdo->prepare("SELECT s.CRN AS section_CRN,m.* FROM Course_Section s
                LEFT JOIN $relation m ON m.CRN=s.CRN WHERE s.semester_ID=? AND s.faculty_ID=?"
                .section_active_sql($this->pdo, 's.'));
        }

        $faculty = [];
        foreach ($members as $member) {
            $id = (int)$member['faculty_ID'];
            try {
                $this->validateFacultyEligibility($id, $departmentID, $semesterID, 0, $effective, false);
                if ($conflicts) {
                    $conflicts->execute([$semesterID, $id]);
                    $this->validateResourceConflicts($conflicts->fetchAll(), $meetings);
                }
            } catch (DomainException) {
                continue;
            }
            $name = implode(' ', array_filter([$member['first_Name'], $member['middle_Name'], $member['last_Name']]));
            $faculty[] = ['id'=>(string)$id, 'type'=>$member['faculty_Type'], 'label'=>$name.' · '.$id];
        }
        return ['faculty'=>$faculty, 'hasAppointments'=>(bool)$members];
    }

    /** Existing physical-room/type/capacity rules, reused by automatic selection and final section validation. */
    private function validateRoomResources(array $before,array $after,array $context,array $course,bool $lockResources): array
    {
        $share=$lockResources?' FOR SHARE':'';
        if(!$after['room_ID'])throw new DomainException('A reviewed in-person section requires an assigned teaching room.');
        $q=$this->pdo->prepare('SELECT r.room_Type,r.Bldg_ID,r.room_Number FROM Room r JOIN Building b ON b.Bldg_ID=r.Bldg_ID WHERE r.room_ID=?'.$share);$q->execute([$after['room_ID']]);$room=$q->fetch();$roomType=$room['room_Type']??null;
        if(!in_array($roomType,['Lecture','Lab'],true))throw new DomainException('Choose an existing Lecture or Lab room in a valid building.');
        $definition=$course['definition_JSON']?json_decode($course['definition_JSON'],true,512,JSON_THROW_ON_ERROR):null;
        if($definition&&($definition['labBearing']??false)&&$roomType!=='Lab')throw new DomainException('This course requires a Lab room.');
        if(!$definition){$q=$this->pdo->prepare('SELECT room_Type FROM Room WHERE room_ID=?');$q->execute([$before['room_ID']]);if($q->fetchColumn()!==$roomType)throw new DomainException('This course has no reviewed room-type requirements. Preserve its existing room type pending review.');}
        $enrolled=schedule_enrolled_count($this->pdo,(int)$after['semester_ID'],(int)$after['CRN']);
        $physicalTable=$roomType==='Lab'?'Lab':'Lecture';$physicalKey=$roomType==='Lab'?'lab_ID':'lecture_ID';$physicalColumn=$roomType==='Lab'?'no_Of_Workstations':'avail_Seats';$q=$this->pdo->prepare("SELECT `$physicalColumn` FROM `$physicalTable` WHERE `$physicalKey`=?".$share);$q->execute([$after['room_ID']]);$physical=$q->fetchColumn();if($physical===false||(int)$physical<1||(int)$physical<$context['capacity']||(int)$physical<$enrolled)throw new DomainException('The room has missing or insufficient physical capacity for this course section.');
        if($context['capacity']<1||$context['capacity']>10||$enrolled>$context['capacity'])throw new DomainException('Existing enrollment exceeds the reviewed section capacity. Registrar review is required.');
        return $room;
    }
    private function nextCreationCRN(): int
    {
        $highest=(int)$this->pdo->query('SELECT COALESCE(MAX(CRN),0) FROM Course_Section')->fetchColumn();
        if($highest>=2147483647)throw new DomainException('No new CRN is available within the schema range. Administrator review is required.');
        return max(1,$highest+1);
    }
    private function nextCreationSectionNumber(string $courseID,int $semesterID): int
    {
        $q=$this->pdo->prepare('SELECT COALESCE(MAX(section_No),0) FROM Course_Section WHERE course_ID=? AND semester_ID=?');$q->execute([$courseID,$semesterID]);$highest=(int)$q->fetchColumn();
        if($highest>=2147483647)throw new DomainException('No new section number is available for this course and semester. Administrator review is required.');
        return max(1,$highest+1);
    }
    /** A read-only preview is not a reservation; create() selects again under its transaction/resource locks. */
    public function automaticCreationValues(int $templateCRN,int $capacity,?string $courseID=null): array
    {
        $context=$this->creationContext($templateCRN,$courseID);
        if($capacity<1||$capacity>10||$capacity>$context['template']['capacity'])throw new DomainException('Use a seat count within the reviewed offering capacity.');
        return $this->chooseCreationValues($context,$capacity,false);
    }
    public function creationIdentifiers(string $courseID, int $semesterID): array
    {
        return [
            'CRN' => $this->nextCreationCRN(),
            'section_No' => $this->nextCreationSectionNumber($courseID, $semesterID),
        ];
    }

    public function creationFormValues(array $context): array
    {
        $section = $context['template']['section'];
        $identifiers = $this->creationIdentifiers($section['course_ID'], (int)$section['semester_ID']);
        return $identifiers + [
            'rooms' => iterator_to_array($this->availableCreationRooms($context, SCHEDULE_MAXIMUM_SEATS, $identifiers['CRN'], false)),
        ];
    }

    private function chooseCreationValues(array $context,int $capacity,bool $lockResources): array
    {
        $crn = $this->nextCreationCRN();
        $section = $context['template']['section'];
        $sectionNumber = $this->nextCreationSectionNumber($section['course_ID'], (int)$section['semester_ID']);
        foreach ($this->availableCreationRooms($context, $capacity, $crn, $lockResources) as $room) {
            return ['CRN'=>$crn,'section_No'=>$sectionNumber] + $room;
        }
        throw new DomainException('No existing teaching room with sufficient capacity and reviewed, conflict-free meetings is available.');
    }

    private function availableCreationRooms(array $context, int $capacity, int $crn, bool $lockResources): iterable
    {
        $template = $context['template'];
        self::validateMeetings($template['meetings']);
        if ($capacity > $template['capacity']) return;
        $validation=$template;$validation['capacity']=$capacity;
        $candidates=$this->pdo->query("SELECT r.room_ID,r.room_Number,b.Bldg_Name FROM Room r JOIN Building b USING(Bldg_ID) WHERE r.room_Type IN ('Lecture','Lab') ORDER BY r.room_ID")->fetchAll();
        $relation = academic_portal_meeting_relation($this->pdo);
        $query = $this->pdo->prepare("SELECT candidate.room_ID AS candidate_ID, s.CRN AS section_CRN,
                m.day_Of_Week, m.start_Time, m.end_Time, m.start_Date, m.end_Date
            FROM Course_Section s
            JOIN Room assigned ON assigned.room_ID=s.room_ID
            JOIN Room candidate ON candidate.Bldg_ID=assigned.Bldg_ID AND candidate.room_Number=assigned.room_Number
            LEFT JOIN $relation m ON m.CRN=s.CRN
            WHERE s.semester_ID=?".section_active_sql($this->pdo,'s.'));
        $query->execute([$template['section']['semester_ID']]);
        $roomSchedule = [];
        foreach ($query as $meeting) {
            $roomSchedule[$meeting['candidate_ID']][$meeting['section_CRN']][] = $meeting;
        }
        foreach ($candidates as $candidate) {
            $roomID = (string)$candidate['room_ID'];
            $after = array_replace($template['section'], ['CRN'=>$crn,'room_ID'=>$roomID]);
            try {
                foreach ($roomSchedule[$roomID] ?? [] as $meetings) {
                    self::validateMeetings($meetings);
                    if (academic_portal_meetings_overlap($template['meetings'], $meetings)) continue 2;
                }
                $this->validateRoomResources($template['section'], $after, $validation, $context['course'], $lockResources);
            } catch (DomainException) {
                continue;
            }
            yield ['room_ID'=>$roomID,'roomLabel'=>$candidate['Bldg_Name'].' / '.$candidate['room_Number'].' · '.$roomID];
        }
    }
    public function update(int $crn,string $version,array $changes,string $mode='section',?Closure $afterWrite=null,bool $joinProvisioningTransaction=false): array
    {
        $ownsTransaction=!$this->pdo->inTransaction();
        if(!$ownsTransaction&&!$joinProvisioningTransaction)throw new LogicException('Section updates require their own transaction.');
        if($joinProvisioningTransaction&&$ownsTransaction)throw new LogicException('Provisioning requires an existing transaction.');
        if(!in_array($mode,['section','faculty'],true))throw new DomainException('Unsupported section action.');
        $permitted=$mode==='faculty'?['faculty_ID']:['faculty_ID','room_ID','course_ID','section_No','time_Slot_ID'];
        foreach($changes as$k=>$v)if(!in_array($k,$permitted,true))throw new DomainException('Unsupported section field.');
        foreach($changes as$k=>$v){
            if(in_array($k,['faculty_ID','section_No','time_Slot_ID'],true)){
                if(!is_int($v)&&!is_string($v))throw new DomainException('Select valid positive section identifiers.');
                $i=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);if($i===false)throw new DomainException('Select valid positive section identifiers.');$changes[$k]=$i;
            }elseif(!is_string($v)||strlen($v)>20||!preg_match('/^[A-Z0-9]+$/D',$v))throw new DomainException('Select valid course and room identifiers.');
        }
        $initial=$this->record($crn);
        try{
            if($ownsTransaction)$this->pdo->beginTransaction();if(!admin_can_write($this->pdo,$this->adminID,true))throw new DomainException('A Write Admin account is required for section changes.');
            $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=? FOR UPDATE');$q->execute([$initial['semester_ID']]);$q->fetchColumn();
            $faculty=array_unique([(int)$initial['faculty_ID'],(int)($changes['faculty_ID']??$initial['faculty_ID'])]);sort($faculty,SORT_NUMERIC);
            foreach($faculty as$id){$q=$this->pdo->prepare('SELECT faculty_ID FROM Faculty WHERE faculty_ID=? FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new DomainException('Select an existing Faculty member.');}
            $before=$this->record($crn,true);$context=$this->context($crn);
            if($before!==$initial||!hash_equals(self::version($context),$version))throw new DomainException('This section or its reviewed schedule changed. Reload before saving.');
            $after=array_replace($before,$changes);
            $this->validateResources($before,$after,$context);$after['available_Seats']=$context['capacity']-schedule_enrolled_count($this->pdo,(int)$after['semester_ID'],$crn);
            if($after!==$before){
                $q=$this->pdo->prepare('UPDATE Course_Section SET faculty_ID=?,room_ID=?,available_Seats=? WHERE CRN=? AND semester_ID=?');$q->execute([$after['faculty_ID'],$after['room_ID'],$after['available_Seats'],$crn,$after['semester_ID']]);
                schedule_sync_faculty_counts($this->pdo,$faculty);
                $q=$this->pdo->prepare('INSERT INTO Course_Section_Update_Log(CRN,admin_ID,before_Data,after_Data) VALUES(?,?,?,?)');$q->execute([$crn,$this->adminID,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
                $snapshot=['semester_Name'=>$context['term'],'sections'=>schedule_sections($this->pdo,(int)$after['semester_ID'],true)];if($context['term']==='Spring 2027'&&$this->pdo->query('SELECT COUNT(*) FROM Master_Schedule WHERE semester_ID='.(int)$after['semester_ID'])->fetchColumn()){require_once __DIR__.'/master-schedule-management.php';$snapshot=(new MasterScheduleManagement($this->pdo,$this->adminID))->validatedSnapshot((int)$after['semester_ID']);}$q=$this->pdo->prepare('UPDATE Master_Schedule SET admin_ID=?,saved_At=CURRENT_TIMESTAMP(6),schedule_Data=? WHERE semester_ID=?');$q->execute([$this->adminID,json_encode($snapshot,JSON_THROW_ON_ERROR),$after['semester_ID']]);
                if($afterWrite)$afterWrite(); // Internal fault-injection seam, never accepted from HTTP.
            }
            if($ownsTransaction)$this->pdo->commit();return $after;
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw$e;}
    }
    /** Pure source review: a published same-course offering and its exact dated pattern, not inferred offerings. */
    public static function creationEvidence(array $context,array $course): array
    {
        $s=$context['section'];$a=$context['source'];
        if(!$a)throw new DomainException('This offering has no reviewed section provenance.');
        $definition=json_decode($course['definition_JSON']??'null',true,512,JSON_THROW_ON_ERROR);
        if(($course['course_Type']??null)!=='Undergraduate'||!is_array($definition))throw new DomainException('The course academic level or graduate catalog mapping requires review before section creation.');
        if(($definition['catalogVersion']??null)!=='2026-2027'||(int)$definition['credits']!==(int)$course['course_Credits'])throw new DomainException('The course catalog version or credits require review.');
        $j=json_decode($a['source_JSON'],true,512,JSON_THROW_ON_ERROR);$code=$definition['courseCode']??'';
        if(!empty($j['northbridgeCreation'])||!empty($j['deploymentSmokeFixture'])||($j['sourceRelationship']??null)!=='same-course-offering'||!$a['official_CRN']||
            (string)($j['officialCRN']??'')!==(string)$a['official_CRN']||(string)($j['sourceReferenceCRN']??'')!==(string)$a['official_CRN']||
            ($j['sourceCourseCode']??null)!==$code||($j['courseKey']??null)!==($definition['key']??null)||
            (string)($j['term']??'')!==$a['source_Term']||(string)($j['sourceTemplateTerm']??'')!==$a['source_Term']||(int)($j['termId']??0)!==(int)$s['semester_ID'])throw new DomainException('Only a reviewed same-course offering in this exact semester can authorize creation.');
        self::validateMeetings($context['meetings']);$expected=self::sourceMeetings($j);
        $actual=[];foreach($context['meetings']as$m)$actual[]=array_intersect_key($m,array_flip(['day_Of_Week','start_Time','end_Time','start_Date','end_Date']));
        $normalize=static function(array$rows):array{$out=array_map(static fn($r)=>implode('|',[$r['day_Of_Week'],$r['start_Time'],$r['end_Time'],$r['start_Date'],$r['end_Date']]),$rows);sort($out,SORT_STRING);return$out;};
        if(!$expected||$normalize($expected)!==$normalize($actual))throw new DomainException('Reviewed meeting rows disagree with the offering evidence.');
        return ['identity'=>array_intersect_key($s,array_flip(['CRN','course_ID','section_No','time_Slot_ID','semester_ID'])),'course'=>$course,'source'=>$a,'meetings'=>$context['meetings']];
    }
    /** Decode the existing reviewed offering format; shared by creation and snapshot validation. */
    public static function sourceMeetings(array $j):array
    {
        if(!is_array($j['meetings']??null)||!array_is_list($j['meetings']))throw new DomainException('Published meeting evidence requires review.');
        $expected=[];$days=['monday'=>'Monday','tuesday'=>'Tuesday','wednesday'=>'Wednesday','thursday'=>'Thursday','friday'=>'Friday','saturday'=>'Saturday','sunday'=>'Sunday'];
        foreach($j['meetings']as$m){if(!is_array($m))throw new DomainException('Published meeting evidence requires review.');
            $dates=[];foreach(['startDate','endDate']as$k){$v=$m[$k]??null;$date=false;if(is_string($v))foreach(['m/d/Y','Y-m-d']as$f){$candidate=DateTimeImmutable::createFromFormat('!'.$f,$v);if($candidate&&$candidate->format($f)===$v){$date=$candidate;break;}}if(!$date)throw new DomainException('Published meeting dates are missing or invalid.');$dates[$k]=$date->format('Y-m-d');}
            $times=[];foreach(['beginTime','endTime']as$k){$raw=$m[$k]??null;if(!is_string($raw)&&!is_int($raw))throw new DomainException('Published meeting times require review.');$v=(string)$raw;if(!ctype_digit($v)||strlen($v)<3||strlen($v)>4)throw new DomainException('Published meeting times require review.');$v=str_pad($v,4,'0',STR_PAD_LEFT);$time=DateTimeImmutable::createFromFormat('!Hi',$v);if(!$time||$time->format('Hi')!==$v)throw new DomainException('Published meeting times are invalid.');$times[$k]=$time->format('H:i:s');}
            $hasDay=false;foreach($days as$key=>$day)if($m[$key]??false){$hasDay=true;$expected[]=['day_Of_Week'=>$day,'start_Time'=>$times['beginTime'],'end_Time'=>$times['endTime'],'start_Date'=>$dates['startDate'],'end_Date'=>$dates['endDate']];}if(!$hasDay)throw new DomainException('Published meeting days require review.');
        }
        return $expected;
    }
    private function creationTemplates(): array
    {
        static $templates;
        if ($templates === null) {
            $config = require __DIR__.'/../config/section-creation.php';
            $templates = json_decode(file_get_contents($config['approvalLedger']), true, 512, JSON_THROW_ON_ERROR)['templates'];
        }
        return $templates;
    }

    /** A full-semester pattern can be reused with the same number and duration of meetings. */
    private static function fullTermMeetingLengths(array $pattern, array $calendar): array
    {
        $lengths = [];
        foreach ($pattern as $meeting) {
            if ($meeting['start_Date'] !== $calendar['start'] || $meeting['end_Date'] !== $calendar['end']) return [];
            $start = new DateTimeImmutable($meeting['start_Time']);
            $end = new DateTimeImmutable($meeting['end_Time']);
            $lengths[] = $end->getTimestamp() - $start->getTimestamp();
        }
        sort($lengths, SORT_NUMERIC);
        return $lengths;
    }

    public function creationOptions(): array
    {
        $policy = require __DIR__.'/../config/registration-windows.php';
        $timeline = require __DIR__.'/../config/academic-timeline.php';
        $config = require __DIR__.'/../config/section-creation.php';
        $catalog = [];
        foreach ($this->pdo->query("SELECT c.course_ID,c.course_Name,c.course_Credits,c.dept_ID,d.dept_Name,
                   a.definition_JSON->>'$.labBearing' AS lab,
                   a.definition_JSON->>'$.origin'='northbridge-created' AND
                   JSON_TYPE(a.definition_JSON->'$.projectPublication')='OBJECT' AS project
            FROM Course c JOIN NB_AcademicCourse a USING(course_ID) JOIN Department d USING(dept_ID)
            WHERE c.course_Type='Undergraduate' AND a.definition_JSON->>'$.catalogVersion'='2026-2027'") as $row) {
            $catalog[$row['course_ID']] = $row;
        }
        $terms = $offerings = $exact = $pool = [];
        foreach ($this->creationTemplates() as $id => $entry) {
            $term = $entry['term'];
            $semester = (int)$entry['semester_ID'];
            $course = $catalog[$entry['course_ID']] ?? null;
            if (!$course || isset($config['blockedCourses'][$term][$entry['courseCode']])) continue;
            $calendar = $policy['terms'][$term]['parts']['full'] ?? null;
            if (!$calendar) continue;
            $terms[$semester] = $term;
            $signature = hash('sha256', json_encode($entry['pattern'], JSON_THROW_ON_ERROR));
            $lengths = self::fullTermMeetingLengths($entry['pattern'], $calendar);
            $option = ['value'=>(string)$id,'pattern'=>$entry['pattern'],'capacity'=>$entry['capacity']];
            $exact[$semester][$entry['course_ID']][$signature] ??= ['option'=>$option,'lengths'=>$lengths];
            if ($lengths && $course['lab'] !== 'true') {
                $pool[$semester][$course['course_Credits']][$signature] ??= ['option'=>$option,'lengths'=>$lengths];
            }
        }
        foreach ($terms as $semester => $term) {
            foreach ($catalog as $courseID => $course) {
                $patterns = $exact[$semester][$courseID] ?? [];
                $project = (bool)$course['project'] && $term === $timeline['next_semester'];
                if (!$project && !$patterns) continue;
                $lengths = array_column($patterns, 'lengths');
                if ($course['lab'] !== 'true') {
                    foreach ($pool[$semester][$course['course_Credits']] ?? [] as $key => $option) {
                        if ($project || in_array($option['lengths'], $lengths, true)) $patterns[$key] ??= $option;
                    }
                }
                $entry = $course;
                $entry['patterns'] = array_values(array_column($patterns, 'option'));
                $offerings[$semester][$courseID] = $entry;
            }
            ksort($offerings[$semester], SORT_NATURAL);
        }
        uksort($terms, static fn($a, $b) => academic_semester_order($terms[$b]) <=> academic_semester_order($terms[$a]));
        return [$terms, $offerings];
    }

    public function creationContext(int $templateCRN, ?string $courseID=null): array
    {
        $entry = $this->creationTemplates()[$templateCRN] ?? null;
        if(!$entry)throw new DomainException('This course offering or meeting pattern has not been approved for section creation.');
        $config=require __DIR__.'/../config/section-creation.php';
        $context=$this->context($templateCRN);
        $ruleSql=Northbridge\Academic\CourseVersions::prerequisiteRuleSql('a');
        $q=$this->pdo->prepare("SELECT c.*,a.definition_JSON,$ruleSql AS rule_JSON FROM Course c LEFT JOIN NB_AcademicCourse a USING(course_ID) WHERE c.course_ID=?");$q->execute([$context['section']['course_ID']]);$course=$q->fetch();
        if(!$course)throw new DomainException('Select an existing approved course.');
        if(isset($config['blockedCourses'][$context['term']][$entry['courseCode']]))throw new DomainException($config['blockedCourses'][$context['term']][$entry['courseCode']]);
        $evidence=self::creationEvidence($context,$course);$digest=hash('sha256',json_encode($evidence,JSON_THROW_ON_ERROR));
        if(!hash_equals($entry['evidenceSHA256'],$digest))throw new DomainException('The approved offering or meeting evidence changed. Schedule review is required.');
        $q=$this->pdo->prepare('SELECT * FROM Master_Schedule WHERE semester_ID=?');$q->execute([$context['section']['semester_ID']]);$saved=$q->fetch()?:null;
        $result = ['template'=>$context,'approval'=>$entry,'course'=>$course,'savedSchedule'=>$saved];
        if ($courseID !== null && $courseID !== $context['section']['course_ID']) {
            $result = $this->reuseMeetingPattern($result, $courseID);
        }
        return $result;
    }

    private function reuseMeetingPattern(array $result, string $courseID): array
    {
        $template = $result['template'];
        $term = $template['term'];
        $semester = (int)$template['section']['semester_ID'];
        $policy = require __DIR__.'/../config/registration-windows.php';
        $timeline = require __DIR__.'/../config/academic-timeline.php';
        $config = require __DIR__.'/../config/section-creation.php';
        $versions = new Northbridge\Academic\CourseVersions($this->pdo);
        $target = $versions->byID($courseID);
        $definition = $target['definition'] ?? [];
        $source = json_decode($template['source']['source_JSON'], true, 512, JSON_THROW_ON_ERROR);
        $lengths = self::fullTermMeetingLengths($template['meetings'], $policy['terms'][$term]['parts']['full']);
        if (!$lengths || !$target || ($definition['catalogVersion'] ?? null) !== '2026-2027'
            || (int)$target['course_Credits'] !== (int)$result['course']['course_Credits']
            || !empty($definition['labBearing']) || !empty($source['labBearing'])
            || !$versions->effective($courseID, $semester) || isset($config['blockedCourses'][$term][$definition['courseCode']])) {
            throw new DomainException('Select a verified meeting pattern for this course and semester.');
        }
        $evidence = null;
        if (($definition['origin'] ?? '') === 'northbridge-created' && $term === $timeline['next_semester']) {
            $query = $this->pdo->prepare("SELECT r.actor_ID, r.payload_JSON FROM NB_CourseDraft d
                JOIN NB_CourseDraftRevision r ON r.draft_ID=d.draft_ID AND r.revision=d.revision
                WHERE d.published_Course_ID=? AND d.state='Published' AND d.base_Course_ID IS NULL AND r.action='Publish'");
            $query->execute([$courseID]);
            $rows = $query->fetchAll();
            $receipt = count($rows) === 1 ? json_decode($rows[0]['payload_JSON'], true, 512, JSON_THROW_ON_ERROR) : [];
            $publication = $definition['projectPublication'] ?? [];
            $published = $receipt['definition'] ?? [];
            if ($publication && $publication === ($receipt['projectPublication'] ?? null)
                && (int)$rows[0]['actor_ID'] === ($publication['actorId'] ?? null)
                && ($published['code'] ?? null) === $definition['courseCode'] && ($published['title'] ?? null) === $target['course_Name']
                && ($published['department'] ?? null) === (int)$target['dept_ID'] && ($published['credits'] ?? null) === (int)$target['course_Credits']
                && Northbridge\Academic\CourseVersions::hash($published) === ($publication['definitionSHA256'] ?? null)) {
                $evidence = ['projectPublication'=>$publication];
            }
        } else {
            foreach ($this->creationTemplates() as $id => $entry) {
                if ($entry['course_ID'] !== $courseID || (int)$entry['semester_ID'] !== $semester
                    || self::fullTermMeetingLengths($entry['pattern'], $policy['terms'][$term]['parts']['full']) !== $lengths) continue;
                try {
                    $anchor = $this->creationContext($id);
                } catch (DomainException) {
                    continue;
                }
                $evidence = ['courseTemplateCRN'=>$id,'courseEvidenceSHA256'=>$anchor['approval']['evidenceSHA256']];
                break;
            }
        }
        if ($evidence === null) throw new DomainException('A reviewed course offering or published Northbridge project course is required.');
        $result['template']['section']['course_ID'] = $courseID;
        $result['course'] = $target;
        $result['meetingPatternReuse'] = $evidence;
        return $result;
    }
    /**
     * Explicit composition only: the caller owns the transaction and must acquire
     * the existing creation advisory lock before any semester/resource row locks.
     * Joined results and audit inserts remain provisional until that caller commits.
     * The default path retains independent transaction and lock ownership.
     */
    public function create(array $input,string $version,bool $refreshSaved=false,?Closure $afterInsert=null,bool $automaticResources=false,bool $joinSchedulingTransaction=false,bool $useSelectedRoom=false): int
    {
        $ownsTransaction=!$this->pdo->inTransaction();
        if(!$ownsTransaction&&!$joinSchedulingTransaction)throw new LogicException('Creation requires its own transaction.');
        if($joinSchedulingTransaction&&$ownsTransaction)throw new LogicException('Joined section creation requires an existing transaction.');
        if ($useSelectedRoom) {
            if (!$automaticResources) throw new LogicException('Room selection requires automatic section identifiers.');
            $input['capacity'] = SCHEDULE_MAXIMUM_SEATS;
            if (($input['room_ID'] ?? '') === '') throw new DomainException('Select an available room.');
        }
        $allowed=['template_CRN','CRN','section_No','semester_ID','course_ID','faculty_ID','room_ID','capacity'];foreach($input as$k=>$v)if(!in_array($k,$allowed,true))throw new DomainException('Unsupported section creation field.');
        foreach($allowed as$k){if($automaticResources&&(in_array($k,['CRN','section_No'],true)||($k==='room_ID'&&!$useSelectedRoom)))continue;$v=$input[$k]??null;if(in_array($k,['course_ID','room_ID'],true)){if(!is_string($v)||!preg_match('/^[A-Z0-9]+$/D',$v)||strlen($v)>20)throw new DomainException('Select valid course and room identifiers.');}else{if(!is_string($v)&&!is_int($v))throw new DomainException('Complete all required section identifiers and the Faculty assignment.');$v=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);if($v===false)throw new DomainException('Use positive section identifiers and capacity.');}$input[$k]=$v;}
        $allocationLock='nb-section-create:'.$this->pdo->query('SELECT DATABASE()')->fetchColumn();
        if($ownsTransaction){
            $q=$this->pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$allocationLock]);if((int)$q->fetchColumn()!==1)throw new DomainException('Another section is being created. Try again.');
        }else{
            $q=$this->pdo->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');$q->execute([$allocationLock]);
            if((int)$q->fetchColumn()!==1)throw new LogicException('Joined section creation requires the caller-owned creation lock before scheduling row locks.');
        }
        try{
            if($ownsTransaction)$this->pdo->beginTransaction();if(!admin_can_write($this->pdo,$this->adminID,true))throw new DomainException('A Write Admin account is required to create sections.');
            $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=? FOR UPDATE');$q->execute([$input['semester_ID']]);$term=$q->fetchColumn();$p=require __DIR__.'/../config/registration-windows.php';$calendar=$p['terms'][$term]['parts']['full']??null;
            if(!$calendar||($p['approved']??false)!==true||!in_array($term,['Fall 2026','Spring 2027'],true))throw new DomainException('Select a reviewed semester.');
            if($this->now()->format('Y-m-d')>=$calendar['start'])throw new DomainException('New ordinary sections cannot be created after the semester has started.');
            $q=$this->pdo->prepare('SELECT faculty_ID FROM Faculty WHERE faculty_ID=? FOR UPDATE');$q->execute([$input['faculty_ID']]);if(!$q->fetchColumn())throw new DomainException('Select an existing Faculty member.');
            $q=$this->pdo->prepare('SELECT CRN FROM Course_Section WHERE CRN=? FOR SHARE');$q->execute([$input['template_CRN']]);if(!$q->fetchColumn())throw new DomainException('The approved meeting template no longer exists.');
            if ($automaticResources) {
                $q=$this->pdo->prepare('SELECT course_ID FROM Course WHERE course_ID=? FOR SHARE');
                $q->execute([$input['course_ID']]);$q->fetchColumn();
            }
            $context=$this->creationContext($input['template_CRN'],$automaticResources?$input['course_ID']:null);$template=$context['template'];
            if(!hash_equals(self::version($context),$version))throw new DomainException('The offering, template or saved schedule changed. Reload before creating the section.');
            if($template['section']['course_ID']!==$input['course_ID']||(int)$template['section']['semester_ID']!==$input['semester_ID'])throw new DomainException('The course and semester must match the approved offering template.');
            if($input['capacity']>10||$input['capacity']>$template['capacity'])throw new DomainException('Capacity must be between one and the reviewed template maximum, never more than ten.');
            if ($useSelectedRoom) {
                $input['CRN'] = $this->nextCreationCRN();
                $input['section_No'] = $this->nextCreationSectionNumber($input['course_ID'], $input['semester_ID']);
            } elseif ($automaticResources) {
                $generated = $this->chooseCreationValues($context,$input['capacity'],true);
                $input['CRN'] = $generated['CRN'];
                $input['section_No'] = $generated['section_No'];
                $input['room_ID'] = $generated['room_ID'];
            }
            $q=$this->pdo->prepare('SELECT CRN FROM Course_Section WHERE CRN=?');$q->execute([$input['CRN']]);if($q->fetchColumn())throw new DomainException('That Northbridge CRN already exists.');
            $q=$this->pdo->prepare('SELECT CRN FROM Course_Section WHERE semester_ID=? AND course_ID=? AND section_No=?');$q->execute([$input['semester_ID'],$input['course_ID'],$input['section_No']]);if($q->fetchColumn())throw new DomainException('That course section number already exists in the selected semester.');
            if($context['savedSchedule']&&!$refreshSaved)throw new DomainException('This semester has a saved Master Schedule. Explicitly approve refreshing that snapshot or cancel creation.');
            $new=['CRN'=>$input['CRN'],'course_ID'=>$input['course_ID'],'section_No'=>$input['section_No'],'faculty_ID'=>$input['faculty_ID'],'time_Slot_ID'=>$template['section']['time_Slot_ID'],'room_ID'=>$input['room_ID'],'semester_ID'=>$input['semester_ID'],'available_Seats'=>$input['capacity']];
            $validation=$template;$validation['capacity']=$input['capacity'];$this->validateResources($new,$new,$validation);
            $meta=json_decode($template['source']['source_JSON'],true,512,JSON_THROW_ON_ERROR);$meta['sourceRelationship']='northbridge-only-in-person-pattern';$meta['officialCRN']=null;$meta['sourceSectionLabel']='NB-'.$input['section_No'];$meta['capacity']=$input['capacity'];$meta['facultyId']=$input['faculty_ID'];$meta['roomId']=$input['room_ID'];$meta['deliveryGroup']=$input['section_No'];$meta['northbridgeCreation']=['adminId'=>$this->adminID,'createdAt'=>$this->now()->format(DATE_ATOM),'templateCRN'=>$input['template_CRN'],'evidenceSHA256'=>$context['approval']['evidenceSHA256'],'approvalBaseline'=>'_75/7ab2f5e'];
            if($automaticResources){$meta['northbridgeCreation']['automaticResources']=!$useSelectedRoom;$meta['northbridgeCreation']['automaticSectionNumber']=true;}
            if (isset($context['meetingPatternReuse'])) {
                $definition = $context['course']['definition'];
                $meta['northbridgeCreation']['meetingPatternReuse'] = $context['meetingPatternReuse'] + [
                    'meetingSourceCourseCode'=>$meta['sourceCourseCode'],
                    'meetingSourceOfficialCRN'=>$meta['sourceReferenceCRN'],
                ];
                $meta['courseKey'] = $definition['key'];
                $meta['departmentId'] = (int)$context['course']['dept_ID'];
                $meta['labBearing'] = false;
                unset($meta['sourceCourseCode'],$meta['sourceCourseTitle'],$meta['sourceReferenceCRN'],$meta['sourceTemplateSectionLabel']);
            }
            $appendToSavedSpring = $useSelectedRoom && $term === 'Spring 2027' && $context['course']['course_Type'] === 'Undergraduate';
            $this->persistCreated($new,$meta,$template['source']['source_Term'],$template['meetings'],$context['savedSchedule'],null,$appendToSavedSpring);
            if($afterInsert)$afterInsert();if($ownsTransaction)$this->pdo->commit();return $input['CRN'];
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof PDOException&&($e->errorInfo[1]??null)===1062)throw new DomainException($automaticResources?'The generated section identifier was used by another request. Reload before trying again.':'The section identifier was used by another request. Reload and choose a unique CRN and section number.');throw$e;}finally{if($ownsTransaction)$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$allocationLock]);}
    }


    private function persistCreated(array $new,array $meta,string $sourceTerm,array $meetings,?array $saved,?Closure $fault,bool $appendToSavedSpring=false):void
    {
        $this->pdo->prepare('INSERT INTO Course_Section(CRN,course_ID,section_No,faculty_ID,time_Slot_ID,room_ID,semester_ID,available_Seats) VALUES(?,?,?,?,?,?,?,?)')->execute(array_values($new));if($fault)$fault('section');
        $this->pdo->prepare('INSERT INTO NB_AcademicSection(CRN,official_CRN,source_Section,source_Term,delivery_Group,source_JSON) VALUES(?,NULL,?,?,?,?)')->execute([$new['CRN'],'NB-'.$new['section_No'],$sourceTerm,$new['section_No'],json_encode($meta,JSON_THROW_ON_ERROR)]);
        $q=$this->pdo->prepare('INSERT INTO NB_AcademicMeeting(CRN,ordinal,day_Of_Week,start_Time,end_Time,start_Date,end_Date) VALUES(?,?,?,?,?,?,?)');foreach(array_values($meetings)as$i=>$m)$q->execute([$new['CRN'],$m['ordinal']??$i,$m['day_Of_Week'],$m['start_Time'],$m['end_Time'],$m['start_Date'],$m['end_Date']]);if($fault)$fault('meetings');
        schedule_sync_faculty_counts($this->pdo,[(int)$new['faculty_ID']]);$this->pdo->prepare('INSERT INTO Course_Section_Update_Log(CRN,admin_ID,before_Data,after_Data) VALUES(?,?,?,?)')->execute([$new['CRN'],$this->adminID,'{}',json_encode($new,JSON_THROW_ON_ERROR)]);
        if ($saved) {
            if ($appendToSavedSpring) {
                require_once __DIR__.'/master-schedule-management.php';
                $snapshot = (new MasterScheduleManagement($this->pdo, $this->adminID))->withCreatedUndergraduate(
                    $saved, $new, $meta['northbridgeCreation'], $meetings
                );
            } else {
                $query = $this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');
                $query->execute([$new['semester_ID']]);
                $term = $query->fetchColumn();
                if ($term === 'Spring 2027') {
                    require_once __DIR__.'/master-schedule-management.php';
                    $snapshot = (new MasterScheduleManagement($this->pdo,$this->adminID))->validatedSnapshot((int)$new['semester_ID']);
                } else {
                    $snapshot = ['semester_Name'=>$term,'sections'=>schedule_sections($this->pdo,(int)$new['semester_ID'],true)];
                }
            }
            $query = $this->pdo->prepare('UPDATE Master_Schedule SET admin_ID=?,saved_At=CURRENT_TIMESTAMP(6),schedule_Data=? WHERE semester_ID=?');
            $query->execute([$this->adminID, json_encode($snapshot, JSON_THROW_ON_ERROR), $new['semester_ID']]);
        }
    }
    /** Exact approved graduate offering, composed with this service's resource and persistence boundary. */
    public function graduateCreationContext(string $packet):array
    {
        if(!admin_can_write($this->pdo,$this->adminID))throw new DomainException('A Write Admin is required to review executable graduate offering authority.');
        require_once __DIR__.'/graduate/OfferingAuthorization.php';return \Northbridge\Graduate\OfferingAuthorization::review($this->pdo,$packet,$this->adminID,true);
    }
    public function createGraduate(string $packet,string $version,?Closure $fault=null):int
    {
        if($this->pdo->inTransaction())throw new LogicException('Graduate section creation requires its own transaction.');
        $initial=$this->graduateCreationContext($packet);$p=$initial['packet'];
        try{
            $this->pdo->beginTransaction();if(!admin_can_write($this->pdo,$this->adminID,true))throw new DomainException('A Write Admin is required.');
            $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=? FOR UPDATE');$q->execute([$p['semesterId']]);$q->fetchColumn();
            $q=$this->pdo->prepare('SELECT faculty_ID FROM Faculty WHERE faculty_ID=? FOR UPDATE');$q->execute([$p['facultyId']]);if(!$q->fetchColumn())throw new DomainException('The approved Faculty identity is unavailable.');
            $q=$this->pdo->prepare('SELECT room_ID FROM Room WHERE room_ID=? FOR UPDATE');$q->execute([$p['roomId']]);$q->fetchColumn();
            $r=$this->graduateCreationContext($packet);if(!hash_equals($r['version'],$version))throw new DomainException('The reviewed graduate offering changed; reload before creating.');
            if($this->now()->format('Y-m-d')>=$r['calendar']['terms'][$p['semesterName']]['parts']['full']['start'])throw new DomainException('A section cannot be created after the semester starts.');
            $q=$this->pdo->prepare('SELECT CRN FROM Course_Section WHERE CRN=? OR (semester_ID=? AND course_ID=? AND section_No=?)');$q->execute([$p['CRN'],$p['semesterId'],$p['courseId'],$p['sectionNo']]);if($q->fetchColumn())throw new DomainException('The exact CRN or course/semester/section identity is already used.');
            $q=$this->pdo->prepare('SELECT 1 FROM Master_Schedule WHERE semester_ID=?');$q->execute([$p['semesterId']]);if($q->fetchColumn())throw new DomainException('A saved Master Schedule requires a separately reviewed coordinated publication; no snapshot was changed.');
            $new=$r['section'];$ctx=$r['pattern'];$ctx['term']=$p['semesterName'];$ctx['meetings']=$p['meetings'];$ctx['capacity']=$p['capacity'];$ctx['graduateOfferingPacket']=$packet;$ctx['graduateOfferingActor']=$this->adminID;$this->validateResources($new,$new,$ctx);
            $receipt=bin2hex(random_bytes(16));$meta=['sourceRelationship'=>'northbridge-only-in-person-pattern','courseKey'=>$p['courseId'],'graduateCourseVersion'=>$p['courseKey'],'term'=>(string)intdiv($p['graduateTerm'],2).($p['graduateTerm']%2?'09':'02'),'termId'=>$p['semesterId'],'patternTemplateSourceTerm'=>$r['pattern']['source']['source_Term'],'graduateOfferingReceipt'=>$receipt,'graduateOfferingPacket'=>$packet,'qualifiedTeachingOnly'=>true,'officialCRN'=>null,'capacity'=>$p['capacity'],'northbridgeCreation'=>['adminId'=>$this->adminID,'approvedPatternCRN'=>$p['patternCRN'],'createdAt'=>$this->now()->format(DATE_ATOM)]];
            $meta['meetings']=[];foreach($p['meetings']as$m){$entry=['startDate'=>$m['start_Date'],'endDate'=>$m['end_Date'],'beginTime'=>str_replace(':','',substr($m['start_Time'],0,5)),'endTime'=>str_replace(':','',substr($m['end_Time'],0,5))];foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday']as$day)$entry[strtolower($day)]=$m['day_Of_Week']===$day;$meta['meetings'][]=$entry;}
            $this->persistCreated($new,$meta,$meta['term'],$p['meetings'],null,$fault);
            $e=['packet'=>$p,'approvalHash'=>\Northbridge\Graduate\Identity::hash($r['approval']),'approval'=>$r['approval'],'qualificationHash'=>$p['qualificationHash'],'qualification'=>$r['qualification'],'version'=>$r['version'],'permissions'=>\Northbridge\Graduate\OfferingAuthorization::PERMISSIONS];
            $this->pdo->prepare('INSERT INTO NB_GraduateOfferingReceipt(receipt_ID,CRN,program_Key,course_Key,faculty_ID,actor_ID,request_Hash,qualification_Hash,evidence_JSON) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$receipt,$p['CRN'],$p['programKey'],$p['courseKey'],$p['facultyId'],$this->adminID,$packet,$p['qualificationHash'],json_encode($e,JSON_THROW_ON_ERROR)]);if($fault)$fault('receipt');
            $this->graduateCreationContext($packet);if(!admin_can_write($this->pdo,$this->adminID,true))throw new DomainException('Admin write authority changed.');$this->pdo->commit();return$p['CRN'];
        }catch(Throwable$e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof PDOException&&in_array((int)($e->errorInfo[1]??0),[1062,1205,1213],true))throw new DomainException('A competing section request changed this offering; reload before retrying.');throw$e;}
    }

}
