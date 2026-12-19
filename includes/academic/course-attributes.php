<?php
declare(strict_types=1);
namespace Northbridge\Academic;
require_once __DIR__.'/evaluator.php';
final class CourseAttributes
{
    public static function forTerm(?array $properties,int $term): ?array
    {
        if ($properties===null) return null;
        if (isset($properties['byTerm'])) return $properties['byTerm'][(string)$term]??null;
        if (isset($properties['supportedSourceTerms']) && !in_array((string)$term,array_map('strval',$properties['supportedSourceTerms']),true)) return null;
        return $properties;
    }
    public static function approved(array $attempt): bool
    {
        return Evidence::approved($attempt['attributeApproval']??null,'attributes:'.$attempt['courseCode']) && isset($attempt['liberalArts'],$attempt['upperDivision']);
    }
    public static function reviewStatus(string $key,int $term): string
    {
        static $index=null;
        if ($index===null) $index=json_decode(file_get_contents(dirname(__DIR__,2).'/database/staging/academic-alignment/course-evidence-review-index.json'),true,512,JSON_THROW_ON_ERROR)['unresolvedTerms'];
        return $index[$key][(string)$term]??'missing-reviewed-attributes';
    }
}
