<?php
declare(strict_types=1);
require_once __DIR__.'/meeting-schedule.php';
require_once __DIR__.'/section-management.php';
require_once __DIR__.'/academic/course-versions.php';
require_once __DIR__.'/graduate/CreditRecording.php';

final class StudentScheduleSelection extends DomainException {}

/** Factual enrolled-section reader. No curriculum eligibility, publication or mutations. */
final class StudentSemesterSchedule
{
    public function __construct(private PDO $pdo) {}
    public function choices(int $studentID,string $label): array
    {
        $q=$this->pdo->prepare('SELECT s.semester_ID,s.semester_Name,(SELECT COUNT(*) FROM Enrollment e WHERE e.student_ID=? AND e.semester_ID=s.semester_ID) enrolled_Count FROM Semester s WHERE s.semester_Name=? ORDER BY s.semester_ID');
        $q->execute([$studentID,$label]);return $q->fetchAll();
    }
    public function read(int $studentID,string $label,?int $semesterID=null): array
    {
        $q=$this->pdo->prepare("SELECT s.student_ID,s.student_Type FROM Student s JOIN User u ON u.user_ID=s.student_ID JOIN Login l ON l.user_ID=s.student_ID WHERE s.student_ID=? AND u.user_Type='Student' AND l.user_Type='Student'");
        $q->execute([$studentID]);$student=$q->fetch();if(!$student)throw new StudentScheduleSelection('Your student record could not be found.',404);
        $choices=$this->choices($studentID,$label);if(!$choices)throw new StudentScheduleSelection('No semester record is available for this selection. Contact the registrar.',404);
        $semester=null;
        foreach($choices as$c)if($semesterID!==null&&(int)$c['semester_ID']===$semesterID)$semester=$c;
        if($semesterID!==null&&!$semester)throw new StudentScheduleSelection('Select a semester ID belonging to the chosen current or next term.',400);
        if($semester===null&&count($choices)===1)$semester=$choices[0];
        $view=['student'=>$student,'choices'=>$choices,'semester'=>$semester,'selectionRequired'=>$semester===null,'sections'=>[]];
        if($semester===null)return $view;
        $q=$this->pdo->prepare("SELECT e.CRN,e.semester_ID,e.semester_ID enrollment_semester_ID,cs.CRN section_CRN,cs.semester_ID section_semester_ID,
            cs.course_ID,cs.section_No,cs.faculty_ID,cs.time_Slot_ID,cs.room_ID,c.course_Name,c.course_Type,c.course_Credits,
            u.user_Type faculty_User_Type,CONCAT_WS(' ',NULLIF(u.first_Name,''),NULLIF(u.middle_Name,''),NULLIF(u.last_Name,'')) faculty_Name,
            f.faculty_ID recorded_Faculty_ID,r.room_Number,b.Bldg_Name
            FROM Enrollment e LEFT JOIN Course_Section cs ON cs.CRN=e.CRN LEFT JOIN Course c ON c.course_ID=cs.course_ID
            LEFT JOIN Faculty f ON f.faculty_ID=cs.faculty_ID LEFT JOIN User u ON u.user_ID=f.faculty_ID
            LEFT JOIN Room r ON r.room_ID=cs.room_ID LEFT JOIN Building b ON b.Bldg_ID=r.Bldg_ID
            WHERE e.student_ID=? AND e.semester_ID=? ORDER BY cs.course_ID,e.CRN");
        $q->execute([$studentID,(int)$semester['semester_ID']]);
        $rows=\Northbridge\Graduate\CreditRecording::enrollments($this->pdo,$q->fetchAll(),$studentID);$graduateContext=null;$graduateTerm=null;$syntheticGraduateScope=false;
        if(array_filter($rows,static fn($row)=>$row['course_Type']==='Graduate')){
            try{require_once __DIR__.'/graduate/Repository.php';$graduateTerm=\Northbridge\Graduate\Repository::term($label);
                if($graduateTerm!==null){$graduateContext=(new \Northbridge\Graduate\Repository($this->pdo))->context($studentID,$graduateTerm);
                    $program=$graduateContext['program']??null;$syntheticGraduateScope=$program!==null&&in_array($this->pdo->query('SELECT DATABASE()')->fetchColumn(),['northbridge_ow_rebuild_2026_135','northbridge_ow_rebuild_2026_136'],true)&&\Northbridge\Graduate\FixtureScope::student($this->pdo,$studentID,$program);}
            }catch(Throwable $optionalGraduateMetadata){$graduateContext=null;}
        }
        foreach($rows as$row)$view['sections'][]=$this->section($row,$graduateContext,$graduateTerm,$syntheticGraduateScope);
        return $view;
    }
    /** Exact configured version projection only; it never certifies meetings or eligibility. */
    public static function graduateCatalogue(array $row,?array $context,?int $term,bool $synthetic135=false):?array
    {
        if(($row['course_Type']??null)!=='Graduate'||($context['status']??null)!=='configured'||$term===null||!is_array($context['program']??null)||!is_array($context['courses']??null))return null;
        require_once __DIR__.'/graduate/CourseVersion.php';require_once __DIR__.'/graduate/Policy.php';
        $program=$context['program'];$synthetic=($program['authority']??null)==='synthetic';
        if(!in_array($program['degree_Level']??null,['Masters','PhD'],true)||$synthetic&&!$synthetic135)return null;
        $matches=[];foreach($context['courses']as$key=>$course){
            if(($course['relational_Course_ID']??null)!==($row['course_ID']??null)||!\Northbridge\Graduate\CourseVersion::applies($course,$term))continue;
            $matches[$key]=$course;
        }
        if(count($matches)!==1)return null;$key=array_key_first($matches);$course=$matches[$key];
        if(isset($row['credit_Receipt'])&&(($row['credit_Review']??null)!=='recorded-approved'||($row['credit_Receipt']['courseKey']??null)!==$key))return null;
        if(($course['course_Key']??null)!==$key||($course['degree_Level']??null)!==$program['degree_Level']||($course['title']??null)!==($row['course_Name']??null)||!is_string($course['course_Code']??null)||trim($course['course_Code'])===''||!is_string($course['catalog_Version']??null)||trim($course['catalog_Version'])==='')return null;
        if($synthetic){if(($program['review_Status']??null)!=='synthetic'||($program['source_Status']??null)!=='synthetic'||($course['authority']??null)!=='synthetic'||($course['source_Status']??null)!=='synthetic'||($course['review_Status']??null)!=='synthetic'||preg_match('/^(synthetic(?:135|136):)/D',$program['program_Key']??'',$fixturePrefix)!==1||!str_starts_with($course['course_Key'],$fixturePrefix[1]))return null;}
        elseif(!in_array($program['authority']??null,['official','northbridge'],true)||($program['review_Status']??null)!=='verified'||($program['source_Status']??null)!=='verified'||($course['review_Status']??null)!=='verified'||($course['source_Status']??null)!=='verified'||!in_array($course['authority']??null,['official','northbridge'],true))return null;
        try{if(\Northbridge\Graduate\Policy::creditUnits($course['credits']??null)!==\Northbridge\Graduate\Policy::creditUnits($row['physical_Credits']??$row['course_Credits']??null))return null;}catch(Throwable){return null;}
        return ['code'=>$course['course_Code'],'versionKey'=>$key,'catalogVersion'=>$course['catalog_Version'],'synthetic'=>$synthetic,'label'=>$synthetic?'Isolated synthetic graduate course version':'Reviewed graduate course version'];
    }
    private function section(array $row,?array $graduateContext=null,?int $graduateTerm=null,bool $syntheticGraduateScope=false): array
    {
        $reasons=[];$key=null;$definition=null;$catalogVerified=false;
        $row['display_CRN']=(string)$row['CRN'];$row['display_section']=is_scalar($row['section_No'])&&ctype_digit((string)$row['section_No'])&&(int)$row['section_No']>0?(string)(int)$row['section_No']:'Requires review';
        if($row['display_section']==='Requires review')$reasons[]='The recorded section number requires review.';
        $row['display_course_ID']=$row['course_ID']??'Requires review';
        $row['source_official_CRN']=null;$row['source_section_reference']=null;$row['graduate_Catalog_Label']=null;$row['graduate_Course_Version']=null;$row['graduate_Catalog_Version']=null;
        if($row['section_CRN']===null||$row['course_ID']===null||$row['course_Name']===null)$reasons[]='The recorded course-section relationship requires registrar review.';
        if((int)$row['enrollment_semester_ID']!==(int)$row['section_semester_ID'])$reasons[]='Enrollment and section semester records differ. Registrar review is required.';
        if(!$row['recorded_Faculty_ID']||$row['faculty_User_Type']!=='Faculty'||trim($row['faculty_Name'])==='')$reasons[]='The instructor record requires registrar review.';
        if(!$row['room_ID']||!$row['Bldg_Name']||$row['room_Number']===null)$reasons[]='The recorded room assignment requires review.';
        if($row['course_Type']==='Undergraduate'){
            try{$q=$this->pdo->prepare('SELECT definition_JSON FROM NB_AcademicCourse WHERE course_ID=?');$q->execute([$row['course_ID']]);$raw=$q->fetchColumn();$shape=$raw?json_decode($raw,true,512,JSON_THROW_ON_ERROR):null;
                if(!is_array($shape)||!is_string($shape['key']??null)||!is_string($shape['title']??null)||!is_numeric($shape['credits']??null)||!is_string($shape['courseCode']??null)||!preg_match('/^[A-Za-z][A-Za-z0-9_.-]{1,19}$/D',$shape['courseCode']))throw new DomainException('Course display evidence requires review.');
                $v=(new \Northbridge\Academic\CourseVersions($this->pdo))->byID($row['course_ID']);
                if(!$v||!(new \Northbridge\Academic\CourseVersions($this->pdo))->effective($row['course_ID'],(int)$row['section_semester_ID']))throw new DomainException('Course version unavailable.');
                $definition=$v['definition'];$key=$definition['key'];$row['display_course_ID']=$definition['courseCode'];$catalogVerified=true;
            }catch(Throwable $metadataError){$reasons[]='Course catalog details require review; the recorded course identity and title are shown.';}
        }elseif($row['course_Type']==='Graduate'){
            try{$metadata=self::graduateCatalogue($row,$graduateContext,$graduateTerm,$syntheticGraduateScope);if($metadata===null)throw new DomainException('An exact configured graduate course version is required.');
                \Northbridge\Graduate\MetadataRevision::assertReadable($this->pdo,'program',$graduateContext['program']);\Northbridge\Graduate\MetadataRevision::assertReadable($this->pdo,'course',$graduateContext['courses'][$metadata['versionKey']]);
                $row['display_course_ID']=$metadata['code'];$row['graduate_Catalog_Label']=$metadata['label'];$row['graduate_Course_Version']=$metadata['versionKey'];$row['graduate_Catalog_Version']=$metadata['catalogVersion'];$catalogVerified=true;
            }catch(Throwable $optionalGraduateVersion){$reasons[]='Recorded graduate course; catalog mapping requires review.';}
        }
        else $reasons[]='The recorded course level requires registrar review.';
        $meetings=[];$source=null;$available=true;
        try{
            $q=$this->pdo->prepare('SELECT * FROM NB_AcademicSection WHERE CRN=?');$q->execute([$row['CRN']]);$source=$q->fetch()?:null;
            $q=$this->pdo->prepare('SELECT CRN,ordinal,day_Of_Week,start_Time,end_Time,start_Date,end_Date FROM NB_AcademicMeeting WHERE CRN=? ORDER BY ordinal');$q->execute([$row['CRN']]);$meetings=$q->fetchAll();
        }catch(Throwable $metadataError){$available=false;}
        $verified=false;
        try{
            if(!$available||!$source)throw new DomainException('Reviewed meeting evidence is unavailable.');
            $row['source_official_CRN']=$source['official_CRN'];$row['source_section_reference']=$source['source_Section'];
            SectionManagement::validateMeetings($meetings);
            $j=json_decode($source['source_JSON'],true,512,JSON_THROW_ON_ERROR);
            if(!is_array($j)||!in_array($j['sourceRelationship']??null,['same-course-offering','northbridge-only-in-person-pattern'],true)||!is_array($j['meetings']??null)||!array_is_list($j['meetings']))throw new DomainException('Meeting source requires review.');
            foreach($j['meetings']as$entry)foreach(['monday','tuesday','wednesday','thursday','friday','saturday','sunday']as$day)if(!is_array($entry)||!array_key_exists($day,$entry)||(!is_bool($entry[$day])&&$entry[$day]!==null))throw new DomainException('Meeting day evidence requires review.');
            $sourceID=$j['termId']??null;if((!is_int($sourceID)&&(!is_string($sourceID)||!ctype_digit($sourceID)))||(int)$sourceID<1)throw new DomainException('Semester evidence requires review.');
            $expected=SectionManagement::sourceMeetings($j);
            $q=$this->pdo->prepare('SELECT semester_Name FROM Semester WHERE semester_ID=?');$q->execute([$row['section_semester_ID']]);$termName=$q->fetchColumn();
            if(!is_string($termName)||!preg_match('/^(Fall|Spring) (20[0-9]{2})$/D',$termName,$m))throw new DomainException('Term evidence requires review.');
            $termCode=$m[2].($m[1]==='Fall'?'09':'02');
            if((string)$source['source_Term']!==$termCode||(string)($j['term']??'')!==$termCode||(int)($j['termId']??0)!==(int)$row['section_semester_ID'])throw new DomainException('Exact semester evidence requires review.');
            $courseKey=$key??$row['course_ID'];
            if(($j['courseKey']??null)!==$courseKey)throw new DomainException('Physical course evidence requires review.');
            if(($j['sourceRelationship']??null)==='northbridge-only-in-person-pattern'&&$source['official_CRN']!==null)throw new DomainException('Section provenance requires review.');
            $normalize=static function(array $rows):array{$out=[];foreach($rows as$r)$out[]=implode('|',array_map(static fn($k)=>(string)($r[$k]??''),['day_Of_Week','start_Time','end_Time','start_Date','end_Date']));sort($out,SORT_STRING);return$out;};
            if(!$expected||$normalize($expected)!==$normalize($meetings))throw new DomainException('Meeting evidence differs.');
            $p=require __DIR__.'/../config/registration-windows.php';$calendar=$p['terms'][$termName]['parts']['full']??null;
            if(!$calendar)throw new DomainException('Term calendar requires review.');
            foreach($meetings as$r)if($r['start_Date']<$calendar['start']||$r['end_Date']>$calendar['end'])throw new DomainException('Meeting dates exceed the reviewed term.');
            $verified=(int)$row['enrollment_semester_ID']===(int)$row['section_semester_ID'];
        }catch(Throwable $metadataError){$reasons[]='Meeting review required: dated meeting evidence is missing, inconsistent or unverified.';}
        $row['meetings_Verified']=$verified;$row['catalog_Verified']=$catalogVerified;$row['raw_Meetings']=$meetings;
        $row['meeting_Groups']=[];
        if($verified){$flat=[];foreach($meetings as$m)$flat[]=array_replace($row,$m);$row['meeting_Groups']=meeting_schedule_group_days($flat);}
        $row['recorded_Days']=[];$row['recorded_Periods']=[];
        if(!$meetings){
            try{$q=$this->pdo->prepare('SELECT d.day_Of_Week FROM Time_Slot_Day t JOIN Day d ON d.day_ID=t.day_ID WHERE t.time_Slot_ID=? ORDER BY d.day_ID');$q->execute([$row['time_Slot_ID']]);$row['recorded_Days']=$q->fetchAll(PDO::FETCH_COLUMN);
                $q=$this->pdo->prepare('SELECT p.start_Time,p.end_Time FROM Time_Slot_Period t JOIN Period p ON p.period_ID=t.period_ID WHERE t.time_Slot_ID=? ORDER BY p.start_Time,p.end_Time');$q->execute([$row['time_Slot_ID']]);$row['recorded_Periods']=$q->fetchAll();
            }catch(Throwable $legacyError){$reasons[]='Recorded legacy meeting details are unavailable.';}
        }
        $row['review_Reasons']=array_values(array_unique($reasons));$row['review_Required']=(bool)$row['review_Reasons'];
        return $row;
    }
    /** Only verified dated meetings can become calendar events. */
    public static function calendarRows(array $view): array
    {
        $rows=[];foreach($view['sections']as$s){
            if($s['meetings_Verified']){foreach($s['raw_Meetings']as$m)$rows[]=array_replace($s,$m,['meeting_Review'=>false]);}
            else $rows[]=array_replace($s,['day_Of_Week'=>null,'start_Time'=>null,'end_Time'=>null,'start_Date'=>null,'end_Date'=>null,'meeting_Review'=>true]);
        }return $rows;
    }
}
