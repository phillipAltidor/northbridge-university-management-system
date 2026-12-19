<?php
require_once __DIR__.'/../includes/layout.php';
require_role(['Student']);
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit('Student information is read-only.');}
require_once __DIR__.'/../includes/student-profile.php';
$profile=null;$error='';
try {
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    $profile=student_profile_read($pdo,(int)$_SESSION['user_id']);
    if(!$profile){http_response_code(404);$error='Student information could not be found.';}
} catch(Throwable $recordError) {
    http_response_code(503);$error='Student information is temporarily unavailable. Please contact the registrar if this continues.';
} finally {if($pdo->inTransaction())$pdo->rollBack();}
page_start('My Profile','Student','student/information.php',null,$error!=='');
?>
<?php if($error): ?><p class="error-message" role="alert"><?=e($error)?></p>
<?php else: extract($profile,EXTR_SKIP); ?>
<?php foreach($reviews as$review): ?><p class="records-notice" role="note"><?=e($review)?></p><?php endforeach; ?>
    <div class="profile-page" data-profile-student="<?=e($student['user_ID'])?>">
        <header class="profile-heading">
            <p>My Profile</p>
            <h1><?= e($name) ?></h1>
        </header>
        <div class="profile-layout">
            <div class="profile-details">
                <?php foreach (['Academic Details' => $academic, 'Personal Details' => $personal, 'Contact Details' => $contact] as $heading => $fields): ?>
                    <section class="profile-section" aria-label="<?= e($heading) ?>">
                        <h2><?= e($heading) ?></h2>
                        <dl class="profile-fields">
                            <?php foreach ($fields as $label => $value): ?>
                                <div>
                                    <dt><?= e($label) ?></dt>
                                    <dd><?= e($value === null || $value === '' ? 'Not provided' : $value) ?></dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                    </section>
                <?php endforeach; ?>
            </div>
            <aside class="profile-account" aria-labelledby="profile-account-title">
                <h2 id="profile-account-title">Account Details</h2>
                <dl class="profile-fields">
                    <div><dt>User ID</dt><dd><?= e($student['user_ID']) ?></dd></div>
                    <div><dt>Role</dt><dd>Student</dd></div>
                    <div><dt>University</dt><dd>Northbridge University</dd></div>
                </dl>
            </aside>
        </div>
    </div>

<?php endif; ?>

<?php page_end(); ?>
