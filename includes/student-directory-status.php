<?php
declare(strict_types=1);

/** Recorded academic status for directory filters. Expects Student aliased as s. */
final class StudentDirectoryStatus
{
    public const LABELS=['current'=>'Current Students','former'=>'Former Students','all'=>'All Students'];

    // Current undergraduate classifications are stored in the employment subtype.
    // Graduates have no Status column: require their recorded degree and matching subtype.
    // Account lock status is deliberately unrelated to academic current/former status.
    public const CURRENT_SQL = "((
        s.student_Type='Undergraduate' AND EXISTS(
            SELECT 1 FROM Undergraduate current_ug WHERE current_ug.student_ID=s.student_ID AND (
                (current_ug.undergraduate_student_Type='Full-Time' AND EXISTS(
                    SELECT 1 FROM Full_Time_Undergraduate current_ft WHERE current_ft.student_ID=s.student_ID
                    AND current_ft.Status IN ('Current Student','Freshman','Sophomore','Junior','Senior')))
                OR (current_ug.undergraduate_student_Type='Part-Time' AND EXISTS(
                    SELECT 1 FROM Part_Time_Undergraduate current_pt WHERE current_pt.student_ID=s.student_ID
                    AND current_pt.Status IN ('Current Student','Freshman','Sophomore','Junior','Senior')))
            )
        )
    ) OR (
        s.student_Type='Graduate' AND EXISTS(
            SELECT 1 FROM Graduate_Student current_g WHERE current_g.student_ID=s.student_ID
            AND current_g.Program IN ('Master''s','PhD') AND (
                (current_g.graduate_Student_Type='Full-Time' AND EXISTS(
                    SELECT 1 FROM Full_Time_Graduate current_gft WHERE current_gft.student_ID=s.student_ID))
                OR (current_g.graduate_Student_Type='Part-Time' AND EXISTS(
                    SELECT 1 FROM Part_Time_Graduate current_gpt WHERE current_gpt.student_ID=s.student_ID))
            )
        )
    ))";

    public const FORMER_SQL = "(s.student_Type='Undergraduate' AND EXISTS(
        SELECT 1 FROM Undergraduate former_ug WHERE former_ug.student_ID=s.student_ID AND (
            (former_ug.undergraduate_student_Type='Full-Time' AND EXISTS(
                SELECT 1 FROM Full_Time_Undergraduate former_ft
                WHERE former_ft.student_ID=s.student_ID AND former_ft.Status='Former Student'))
            OR (former_ug.undergraduate_student_Type='Part-Time' AND EXISTS(
                SELECT 1 FROM Part_Time_Undergraduate former_pt
                WHERE former_pt.student_ID=s.student_ID AND former_pt.Status='Former Student'))
        )
    ))";

    public static function filter(string $status):string
    {
        return match($status){
            'current'=>' AND '.self::CURRENT_SQL,
            'former'=>' AND '.self::FORMER_SQL,
            'all'=>'',
            default=>throw new InvalidArgumentException('Select a valid student status.'),
        };
    }
}
