<?php
declare(strict_types=1);
function student_program_feedback(string $message,string $title,int $programId=0,string $programName=''): void
{
    ?><dialog open class="program-feedback" data-program-feedback data-program-id="<?=e($programId)?>" role="alertdialog" aria-labelledby="program-feedback-title" aria-describedby="program-feedback-message">
    <h2 id="program-feedback-title"><?=e($title)?></h2>
    <?php if($programName!==''):?><p><strong><?=e($programName)?></strong></p><?php endif;?>
    <p id="program-feedback-message"><?=e($message)?></p>
    <form method="dialog"><button type="submit" autofocus>Close</button></form>
    </dialog><?php
}
