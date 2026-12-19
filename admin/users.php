<?php
require __DIR__.'/../includes/admin-users-page.php';
require_once __DIR__.'/../includes/admin-user-directory.php';
users84_read_only();
$error='';$q='';$scope='';$filters=AdminUserDirectory::filters('','');
$result=['rows'=>[],'page'=>1,'pages'=>1,'total'=>0];$departments=[];
try {
    $q=users84_query('q','',255);
    if (isset($_GET['scope'])) {
        $scope=users84_query('scope');
        if (!array_key_exists($scope,AdminUserDirectory::SCOPES)) throw new AdminUsersDenied('Select a valid directory role.');
        [$role,$level]=array_pad(explode(':',$scope,2),2,'');
    } else {
        $role=users84_query('role');
        $level=$role==='Student'?users84_query('level'):'';
    }
    $filters=AdminUserDirectory::filters($role,$level);
    $scope=AdminUserDirectory::scope($filters);
    if ($role==='Faculty') $departments=$pdo->query('SELECT dept_ID,dept_Name FROM Department ORDER BY dept_Name,dept_ID')->fetchAll();
    $filters=AdminUserDirectory::filters($role,$level,$_GET);
    $page=AdminUsers::id(users84_query('page','1'));
    $result=$users->directory($q,$role,$level,$page,$filters);
} catch (Throwable $exception) {$error=users84_error($exception);}
$role=$filters['role'];$level=$filters['level'];
$undergraduate=$role==='Student'&&$level==='Undergraduate';
$graduate=$role==='Student'&&in_array($level,['Masters','PhD'],true);
$faculty=$role==='Faculty';$admin=$role==='Admin';
page_start('All Users','Admin','admin/users.php');
?>
<link rel="stylesheet" href="<?=e(app_url('assets/css/admin-user-directory.css'))?>">
<script src="<?=e(app_url('assets/js/admin-user-directory.js'))?>" defer></script>
<section class="users-directory" data-directory-scope="<?=e($scope)?>">
<?php if($error):?><p id="users-error" role="alert" tabindex="-1" autofocus><?=e($error)?></p><?php endif;?>
<form method="get" class="users-directory-filters" data-user-directory-filters>
    <div class="portal-field users-search-field"><label for="users-search">Name, user ID or university email</label><input id="users-search" type="search" name="q" maxlength="255" value="<?=e($q)?>"></div>
    <div class="portal-field"><label for="users-scope">Role / Student level</label><select id="users-scope" name="scope" data-directory-role>
        <?php foreach(AdminUserDirectory::SCOPES as$key=>$label):?><option value="<?=e($key)?>"<?=$scope===$key?' selected':''?>><?=e($key==='Student:Undergraduate'?'Undergraduate':$label)?></option><?php endforeach;?>
    </select></div>
    <div class="portal-field" data-account-status-filter><label for="users-account-status">Account Status</label><select id="users-account-status" name="account_status"><?php foreach(AdminUserDirectory::ACCOUNT_STATUSES as$key=>$label):?><option value="<?=e($key)?>"<?=$filters['account_status']===$key?' selected':''?>><?=e($label)?></option><?php endforeach;?></select></div>
    <?php if($undergraduate):?><div class="portal-field" data-role-filter><label for="users-year">Academic Year</label><select id="users-year" name="year"><option value="">All years</option><?php foreach(AdminUserDirectory::YEARS as$key=>$label):?><option value="<?=e($key)?>"<?=$filters['year']===(string)$key?' selected':''?>><?=e($label)?></option><?php endforeach;?></select></div><?php endif;?>
    <?php if($role==='Student'):?><div class="portal-field" data-role-filter><label for="users-enrollment">Enrollment Type</label><select id="users-enrollment" name="enrollment"><option value="">All enrollment types</option><?php foreach(['Full-Time','Part-Time']as$type):?><option value="<?=e($type)?>"<?=$filters['enrollment']===$type?' selected':''?>><?=e($type)?></option><?php endforeach;?></select></div><?php endif;?>
    <?php if($faculty):?><div class="portal-field" data-role-filter><label for="users-department">Department</label><select id="users-department" name="department"><option value="">All departments</option><?php foreach($departments as$d):?><option value="<?=e($d['dept_ID'])?>"<?=$filters['department']===(string)$d['dept_ID']?' selected':''?>><?=e($d['dept_Name'])?></option><?php endforeach;?></select></div>
    <div class="portal-field" data-role-filter><label for="users-employment">Employment Type</label><select id="users-employment" name="employment"><option value="">All employment types</option><?php foreach(['Full-Time','Part-Time']as$type):?><option value="<?=e($type)?>"<?=$filters['employment']===$type?' selected':''?>><?=e($type)?></option><?php endforeach;?></select></div><?php endif;?>
    <?php if($admin):?><div class="portal-field" data-role-filter><label for="users-security">Security Level</label><select id="users-security" name="security"><option value="">All security levels</option><?php foreach(['Write','Read-Only']as$type):?><option value="<?=e($type)?>"<?=$filters['security']===$type?' selected':''?>><?=e($type)?></option><?php endforeach;?></select></div><?php endif;?>
    <div class="users-directory-actions"><button type="submit">Search Users</button><a href="<?=e(app_url('admin/users.php'))?>">Clear Filters</a></div>
</form>
<p role="status" data-directory-total="<?=e($result['total'])?>"><?=e($result['total'])?> users · Page <?=e($result['page'])?> of <?=e($result['pages'])?></p>
<div class="portal-table-scroll" role="region" aria-label="User directory" tabindex="0">
<table class="users-directory-table"><caption><?=e(AdminUserDirectory::SCOPES[$scope]??'University User')?> Directory</caption><thead><tr>
    <th scope="col">User ID</th><th scope="col">Full Name</th><th scope="col">University Email</th>
    <?php if($undergraduate):?><th scope="col">Academic Year</th><th scope="col">Enrollment Type</th>
    <?php elseif($graduate):?><th scope="col">Recorded Degree Level</th><th scope="col">Recorded Graduate Program</th><th scope="col">Enrollment Type</th>
    <?php elseif($faculty):?><th scope="col">Department(s)</th><th scope="col">Employment Type</th>
    <?php elseif($admin):?><th scope="col">Security Level</th>
    <?php else:?><th scope="col">Role</th><th scope="col">Student Level</th><?php if($role==='Student'):?><th scope="col">Enrollment Type</th><?php endif;endif;?>
    <th scope="col">Account Status</th><th scope="col">Profile</th>
</tr></thead><tbody>
<?php foreach($result['rows']as$r):?><tr data-user-id="<?=e($r['user_ID'])?>">
    <td><?=e($r['user_ID'])?></td><td><?=e(implode(' ',array_filter([$r['first_Name'],$r['middle_Name'],$r['last_Name']])))?></td><td class="users-directory-email"><?=e($r['user_Email']??'Not configured')?></td>
    <?php if($undergraduate):?><td><?=e($r['identity_Review']?'Review required':$r['academic_Year_Label'])?></td><td><?=e($r['enrollment_Type']?:'Review required')?></td>
    <?php elseif($graduate):?><td><?=e($r['academic_Level']==='Masters'?"Master’s":'PhD')?></td><td><?=e($r['graduate_Program'])?></td><td><?=e($r['enrollment_Type']?:'Review required')?></td>
    <?php elseif($faculty):?><td><?php if($r['departments']):?><ul class="users-directory-departments"><?php foreach($r['departments']as$d):?><li data-directory-department="<?=e($d['dept_ID'])?>"><?=e($d['dept_Name'])?></li><?php endforeach;?></ul><?php else:?>No current department — review required<?php endif;?></td><td><?=e($r['employment_Type']?:'Review required')?></td>
    <?php elseif($admin):?><td><?=e(in_array($r['security_Level'],['Write','Read-Only'],true)?$r['security_Level']:'Review required')?></td>
    <?php else:?><td><?=e(AdminUsers::ROLES[$r['user_Type']]??'Review required')?></td><td><?=e($r['user_Type']==='Student'?($r['academic_Level']==='Masters'?"Master’s":($r['academic_Level']?:'Review required')):'—')?></td><?php if($role==='Student'):?><td><?=e($r['enrollment_Type']?:'Review required')?></td><?php endif;endif;?>
    <td><span data-account-status-label><?=e($r['account_Lock_Status'])?></span><?php if($r['account_Status']!==$r['account_Lock_Status']):?><br><span class="muted"><?=e($r['account_Status'])?></span><?php endif;?></td><td><a href="<?=e(app_url('admin/user-profile.php'))?>?user_id=<?=e($r['user_ID'])?>">View Profile</a></td>
</tr><?php endforeach;?></tbody></table></div>
<?php if(!$result['rows']&&!$error):?><p data-directory-empty>No matching users. Try a different search or clear the filters.</p><?php endif;?>
<nav aria-label="User directory pages"><?php foreach(['Previous'=>$result['page']-1,'Next'=>$result['page']+1]as$label=>$page):if($page<1||$page>$result['pages'])continue;$url=http_build_query(['q'=>$q,'scope'=>$scope,...array_filter(array_diff_key($filters,array_flip(['role','level'])),fn($v)=>$v!==''),'page'=>$page]);?><a href="?<?=e($url)?>"><?=e($label)?></a> <?php endforeach;?></nav>
</section>
<?php page_end();?>
