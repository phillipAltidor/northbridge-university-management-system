<?php
declare(strict_types=1);
require_once __DIR__.'/GraduateMilestoneReview.php';
use Northbridge\Graduate\GraduateMilestoneReview;
header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');
$role=$_SESSION['user_type'];$actor=(int)$_SESSION['user_id'];$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','HEAD','POST'],true)){http_response_code(405);header('Allow: GET, HEAD, POST');exit('Unsupported review action.');}
if(in_array($method,['GET','HEAD'],true)&&!$_GET){require __DIR__.'/milestone-review-index.php';return;}
$input=$method==='POST'?$_POST:$_GET;$id=$input['assignment_id']??'';$code=$input['milestone']??'';
if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,12}$/D',$id)||!is_string($code)||!preg_match('/^[a-z][a-z0-9-]{0,60}$/D',$code)){http_response_code(400);exit('Select an exact graduate assignment and milestone.');}
$id=(int)$id;$service=new GraduateMilestoneReview($pdo,$actor);$view=null;$error='';$notice=$_SESSION['graduate_review_notice']??'';unset($_SESSION['graduate_review_notice']);
$_SESSION['graduate_review_csrf']??=bin2hex(random_bytes(32));
try{
    $view=$service->view($id,$code);
    if($method==='POST'){
        $csrf=$_POST['csrf']??null;$nonce=$_POST['nonce']??null;$scope=$role.':'.$id.':'.$code;
        if(!is_string($csrf)||!hash_equals($_SESSION['graduate_review_csrf'],$csrf)||!is_string($nonce)||($_SESSION['graduate_review_nonces'][$nonce]??null)!==$scope){http_response_code(403);$error='This review form expired. Reload before trying again.';}
        else{
            unset($_SESSION['graduate_review_nonces'][$nonce]);
            $fields=[];foreach(['action','artifact_id','artifact_hash','reason','previous_hash']as$f){$v=$_POST[$f]??null;if(!is_string($v))throw new DomainException('Invalid review form. Reload before submitting.');$fields[$f]=$v;}
            $prior=$fields['previous_hash']===''?null:$fields['previous_hash'];
            $service->append($id,$code,$fields['action'],$fields['artifact_id'],$fields['artifact_hash'],$fields['reason'],$nonce,$prior);
            $_SESSION['graduate_review_notice']='Review recorded. Grades, credits and academic approval remain unchanged.';
            header('Location: '.app_url(strtolower($role).'/graduate-milestone-review.php').'?'.http_build_query(['assignment_id'=>$id,'milestone'=>$code]),true,303);exit;
        }
    }
}catch(DomainException $e){http_response_code($view===null?403:422);$error=$e->getMessage();}
catch(Throwable){http_response_code(503);$error='Graduate review is unavailable. No changes were committed.';}
if($view!==null){try{$view=$service->view($id,$code);}catch(Throwable){$view=null;http_response_code(403);$error='The reviewed assignment changed. Reload before continuing.';}}
$nonce=bin2hex(random_bytes(24));$_SESSION['graduate_review_nonces'][$nonce]=$role.':'.$id.':'.$code;while(count($_SESSION['graduate_review_nonces'])>10)array_shift($_SESSION['graduate_review_nonces']);
page_start('Graduate Milestone Review',$role,strtolower($role).'/graduate-milestone-review.php');
?>
<p>Recording a review does not change grades, earned credits, academic approval or graduation clearance.</p>
<?php if($error):?><p class="alert error" role="alert"><?=e($error)?></p><?php endif;?>
<?php if($notice):?><p role="status"><?=e($notice)?></p><?php endif;?>
<?php if($view):?>
<h2><?=e(str_replace('-',' ',$view['milestoneCode']))?></h2>
<p>Student <?=e($view['studentId'])?> · Academic approval remains pending.</p>
<?php if(!$view['events']):?><p>No review has been recorded.</p><?php else:?>
<div class="table-wrap" role="region" aria-label="Recorded graduate review events" tabindex="0"><table><caption>Recorded graduate review events</caption><thead><tr><th scope="col">Review</th><th scope="col">Recorded by</th><th scope="col">Time</th><th scope="col">Academic status</th></tr></thead><tbody>
<?php foreach($view['events']as$event):?><tr><th scope="row"><?=e(ucfirst($event['action']))?></th><td><?=e($event['actorRole'])?></td><td><?=e($event['recordedAt'])?></td><td>Pending separate academic approval</td></tr><?php endforeach;?></tbody></table></div>
<?php endif;?>
<?php $canRecommend=$role==='Faculty'&&$view['nextAction']==='recommend';$canDecide=$role==='Admin'&&$view['securityLevel']==='Write'&&$view['nextAction']==='decision';if($canRecommend||$canDecide):$last=$view['events']?end($view['events']):null;?>
<form method="post" class="portal-form portal-card" data-graduate-review-form>
<input type="hidden" name="assignment_id" value="<?=e($id)?>"><input type="hidden" name="milestone" value="<?=e($code)?>"><input type="hidden" name="csrf" value="<?=e($_SESSION['graduate_review_csrf'])?>"><input type="hidden" name="nonce" value="<?=e($nonce)?>"><input type="hidden" name="previous_hash" value="<?=e($view['priorHash']??'')?>">
<label for="review-artifact-id">Artifact reference</label><input id="review-artifact-id" name="artifact_id" maxlength="200" required value="<?=e($last['artifactId']??'')?>"<?=$canDecide?' readonly':''?>>
<label for="review-artifact-hash">Reviewed artifact SHA-256</label><input id="review-artifact-hash" name="artifact_hash" pattern="[a-f0-9]{64}" maxlength="64" required value="<?=e($last['artifactHash']??'')?>"<?=$canDecide?' readonly':''?>>
<label for="review-reason">Review reason</label><textarea id="review-reason" name="reason" maxlength="2000" required></textarea>
<?php if($canRecommend):?><button class="btn" type="submit" name="action" value="recommend">Record Faculty Recommendation</button><?php else:?><button class="btn" type="submit" name="action" value="approve">Approve Review</button><button class="btn light" type="submit" name="action" value="reject">Reject Review</button><?php endif;?>
</form>
<?php elseif($role==='Admin'&&$view['securityLevel']==='Read-Only'):?><p>Read-Only Admin access. Review changes are unavailable.</p><?php endif;?>
<?php endif;?>
<?php page_end();?>
