<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
/** Graduate-only factual projection using the same reviewed term outcome as the audit. */
final class TranscriptProjection
{
    public static function apply(array $records,array $audit):array
    {
        $p=$audit['projection']??null;if(!is_array($p)||($p['careerTotals']??null)===null)return$records;
        $history=[];foreach($p['recordedFacts']['history']??[]as$h)$history[(int)$h['CRN'].':'.(int)$h['semester_ID']]=$h;
        $definitions=[];foreach($p['courseDefinitions']??[]as$key=>$c)$definitions[$c['physicalCourseId']][]=$c+['key'=>$key];
        $historyCount=0;$current=0;$planned=0;$completed=$p['completedSemesterIds']??[];
        foreach($records['terms']as&$term){$done=in_array($term['semester_ID'],$completed,true);if($done)$term['status']='Completed';
            foreach($term['rows']as&$r){if($done){$h=$history[(int)$r['CRN'].':'.(int)$r['semester_ID']]??null;if($h&&$h['course_ID']===$r['course_ID']&&(int)$h['semester_ID']===(int)$r['semester_ID']){$r['Grade']=$h['Grade'];$r['display_Grade']=$h['Grade'];$r['grade_Visibility']='historical';$r['termStatus']='Completed';if(isset($h['credit_Receipt'])){foreach(['course_Credits','physical_Credits','credit_Review','credit_Receipt']as$field)if(array_key_exists($field,$h))$r[$field]=$h[$field];}}}
                $defs=$definitions[$r['course_ID']]??[];if(count($defs)===1){
                    if(is_string($defs[0]['code']??null)&&trim($defs[0]['code'])!=='')$r['display_course_ID']=$defs[0]['code'];
                    $r['version_Key']=$defs[0]['key'];
                    if(is_string($defs[0]['catalogVersion']??null)&&trim($defs[0]['catalogVersion'])!=='')$r['catalogVersion']=$defs[0]['catalogVersion'];
                }
                if($r['termStatus']==='Completed')$historyCount++;elseif($r['termStatus']==='In progress')$current+=(float)$r['course_Credits'];elseif($r['termStatus']==='Upcoming')$planned+=(float)$r['course_Credits'];
            }unset($r);
        }unset($term);
        foreach($records['attempts']as&$a){$h=$history[(int)$a['CRN'].':'.(int)$a['semesterId']]??null;if(in_array($a['semesterId'],$completed,true)&&$h&&$h['course_ID']===($a['courseId']??null)&&(int)$h['semester_ID']===(int)$a['semesterId']){$a['status']='completed';$a['grade']=$h['Grade'];if(isset($h['credit_Receipt']))$a['credits']=(float)$h['course_Credits'];}}
        unset($a);$records['historyCount']=$historyCount;$records['inProgressCredits']=$current;$records['plannedCredits']=$planned;return$records;
    }
}
