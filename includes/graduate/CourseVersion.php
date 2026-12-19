<?php
declare(strict_types=1);
namespace Northbridge\Graduate;
/** Exact immutable-version applicability. NULL is an explicit unscheduled end, never a guessed date. */
final class CourseVersion
{
    public static function valid(array $v):bool
    {
        $integer=static fn($n)=>is_int($n)||is_string($n)&&preg_match('/^[0-9]+$/D',$n);
        return array_key_exists('first_Term',$v)&&array_key_exists('last_Term',$v)
            &&$integer($v['first_Term'])&&(int)$v['first_Term']>0
            &&($v['last_Term']===null||$integer($v['last_Term'])&&(int)$v['last_Term']>=(int)$v['first_Term']);
    }
    public static function applies(array $v,int $term):bool
    {
        return self::valid($v)&&$term>=(int)$v['first_Term']&&($v['last_Term']===null||$term<=(int)$v['last_Term']);
    }
    /** Undergraduate UI terms use YYYY02/YYYY09; graduate storage uses year*2+season. */
    public static function referenceTerm(int $term):?int
    {
        if($term<100000)return $term>0?$term:null;
        $month=$term%100;$year=intdiv($term,100);
        return in_array($month,[2,9],true)?$year*2+($month===9?1:0):null;
    }
    public static function termLabel(int $term):string
    {
        return ($term%2===0?'Spring ':'Fall ').intdiv($term,2);
    }
    public static function matching(array $versions,string $physical,int $term):array
    {
        return array_values(array_filter($versions,fn($v)=>($v['relational_Course_ID']??null)===$physical&&self::applies($v,$term)));
    }
}
