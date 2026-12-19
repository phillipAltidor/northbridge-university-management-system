<?php
declare(strict_types=1);

/** Reads the local historical project data after FacultyAttendance::view authorizes the section. */
final class FacultyAttendanceSimulationHistory
{
    private static function settings(): ?array
    {
        if (!in_array(runtime_value('APP_ENV','local'),['local','staging'],true)) return null;
        $config=__DIR__.'/../config/faculty-attendance-demo.php';
        return is_file($config) ? require $config : null;
    }

    private static function open(string $path,bool $write=false): PDO
    {
        // Explicit flags prevent creating an empty replacement if an archive is missing.
        $flags=class_exists(Pdo\Sqlite::class)
            ? [Pdo\Sqlite::ATTR_OPEN_FLAGS=>$write?Pdo\Sqlite::OPEN_READWRITE:Pdo\Sqlite::OPEN_READONLY]
            : [PDO::SQLITE_ATTR_OPEN_FLAGS=>$write?PDO::SQLITE_OPEN_READWRITE:PDO::SQLITE_OPEN_READONLY];
        $db=new PDO('sqlite:'.$path,null,null,[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT=>5,
        ]+$flags);
        return $db;
    }

    public static function correctionStore(PDO $pdo,bool $write=false): ?PDO
    {
        $settings=self::settings();
        $path=$settings['corrections']??null;
        if (!is_string($path)) return null;
        if (!is_file($path)||!is_readable($path)) throw new PDOException('Attendance history correction storage is unavailable.');
        if ($write&&!self::correctionsWritable($path)) return null;
        $db=self::open($path,$write);
        $metadata=$db->query('SELECT name,value FROM metadata')->fetchAll(PDO::FETCH_KEY_PAIR);
        if (($metadata['archive_digest']??null)!==($settings['sha256']??null)
            ||($metadata['target']??null)!==$pdo->query('SELECT @@server_uuid')->fetchColumn()) {
            throw new PDOException('Attendance history correction storage is unavailable.');
        }
        return $db;
    }

    private static function correctionsWritable(string $path): bool
    {
        return is_writable($path)&&is_writable(dirname($path));
    }

    public static function records(PDO $pdo,array $view,?string $date): ?array
    {
        if ($view['term']!=='Fall 2026') return null;
        $settings=self::settings();
        if (!$settings) return null;
        $path=$settings['path'];
        if (!is_readable($path)||!hash_equals($settings['sha256'],hash_file('sha256',$path))) return null;
        $archive=self::open($path);
        $metadata=$archive->query('SELECT name,value FROM metadata')->fetchAll(PDO::FETCH_KEY_PAIR);
        if (($metadata['version']??null)!=='1'||($metadata['target']??null)!==$pdo->query('SELECT @@server_uuid')->fetchColumn()) return null;
        $section=$view['section'];
        $q=$archive->prepare('SELECT * FROM binding WHERE crn=?');
        $q->execute([$section['CRN']]);
        $binding=$q->fetch();
        if (!$binding||$binding['course']!==$section['course_ID']||(int)$binding['semester']!==(int)$section['semester_ID']||(int)$binding['faculty']!==(int)$section['faculty_ID']) return null;

        $people=array_column($view['roster'],null,'student_ID');
        $ids=array_map('intval',array_keys($people));
        sort($ids,SORT_NUMERIC);
        $signature=static fn($value)=>hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));
        if (!hash_equals($binding['section_hash'],$signature($section))||!hash_equals($binding['meeting_hash'],$signature($view['meetings']))
            ||!hash_equals($binding['roster_hash'],$signature($ids))) return null;

        $query=$archive->prepare('SELECT DISTINCT day FROM simulated_attendance WHERE crn=? ORDER BY day DESC');
        $query->execute([$section['CRN']]);
        $dates=$query->fetchAll(PDO::FETCH_COLUMN);
        $where=$date===null?'crn=?':'crn=? AND day=?';
        $parameters=$date===null?[$section['CRN']]:[$section['CRN'],$date];
        $corrections=self::correctionStore($pdo);
        $latest=[];
        if ($corrections!==null) {
            $query=$corrections->prepare("SELECT receipt,day,student,corrected FROM corrections WHERE $where ORDER BY receipt");
            $query->execute($parameters);
            foreach ($query as $change) $latest[$change['day']][$change['student']]=$change;
        }
        $query=$archive->prepare("SELECT student,day,mark FROM simulated_attendance WHERE $where ORDER BY day DESC,student");
        $query->execute($parameters);
        $rows=[];
        foreach ($query as $mark) {
            $person=$people[$mark['student']]??null;
            if (!$person) return null;
            $change=$latest[$mark['day']][$mark['student']]??null;
            $rows[]=array_intersect_key($person,array_flip(['student_ID','first_Name','middle_Name','last_Name']))+[
                'course_ID'=>$section['course_ID'],'attendance_Date'=>$mark['day'],
                'Present_Absent'=>$change['corrected']??$mark['mark'],'simulated'=>true,
                'last_Correction'=>$change['receipt']??null,
            ];
        }
        return ['rows'=>$rows,'dates'=>$dates,'canCorrect'=>$corrections!==null&&self::correctionsWritable($settings['corrections'])];
    }
}
