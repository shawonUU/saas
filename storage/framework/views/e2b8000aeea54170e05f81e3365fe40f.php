<?php $__env->startSection('content'); ?>
<?php echo $__env->make('authority.admin.authorization.access-control.partials.workspace-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php
$canEdit=app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class)->isSuper(auth('authority')->user());
$roleEntries=\App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess::query()->where('role_id',$user->role_id ?? 0)->where('is_active',true)->get()->keyBy(fn($r)=>$r->scope_type.':'.$r->scope_id);
$extraGroups=$extras->groupBy(fn($p)=>str_contains($p->key,'.')?strtok($p->key,'.'):t('General','সাধারণ'));
$actions=['view'=>t('View','দেখা'),'create'=>t('Create','তৈরি'),'update'=>t('Update','পরিবর্তন'),'delete'=>t('Delete','মুছুন')];
?>
<div class="aa-page-head"><div><div class="aa-overline"><?php echo e(t('Authority / Authorization','অথরিটি / অনুমতি')); ?></div><h1><?php echo e(t('User Access Control','ইউজার অ্যাক্সেস কন্ট্রোল')); ?></h1><p><?php echo e(t('Module, menu, child menu and extra permissions — same workflow as Business Admin.','মডিউল, মেনু, চাইল্ড মেনু ও অতিরিক্ত পারমিশন—বিজনেস অ্যাডমিনের মতো।')); ?></p></div><a class="aa-button secondary" href="<?php echo e(route('authority.admin.authorization.access-control.index')); ?>">← <?php echo e(t('All Users','সব ইউজার')); ?></a></div>
<div class="aau-person"><div class="aau-avatar"><?php echo e(mb_strtoupper(mb_substr($user->name,0,1))); ?></div><div><strong><?php echo e($user->name); ?></strong><small><?php echo e($user->email); ?> · <?php echo e($user->role?->name ?? t('No role','রোল নেই')); ?></small></div><span class="aau-chip"><?php echo e(t('Role baseline + User override','রোল + ইউজার ওভাররাইড')); ?></span></div>
<form method="POST" action="<?php echo e(route('authority.admin.authorization.access-control.update',$user->id)); ?>" id="authority-access-form"><?php echo csrf_field(); ?> <?php echo method_field('PUT'); ?>
<div class="aau-toolbar"><div><strong><?php echo e(t('Module → Menu → Child Menu','মডিউল → মেনু → চাইল্ড মেনু')); ?></strong><p><?php echo e(t('Inherit = role; Allow / Deny overrides it. Parent View is required.','Inherit = রোল; Allow / Deny দিয়ে পরিবর্তন করুন। Parent View লাগবে।')); ?></p></div><div class="aau-tools"><input type="search" id="aau-search" placeholder="<?php echo e(t('Search feature or permission…','ফিচার / পারমিশন খুঁজুন…')); ?>" aria-label="<?php echo e(t('Search features','ফিচার খুঁজুন')); ?>"><button type="button" class="aa-button secondary sm" id="aau-expand"><?php echo e(t('Expand all','সব খুলুন')); ?></button><button type="button" class="aa-button secondary sm" id="aau-collapse"><?php echo e(t('Collapse','বন্ধ করুন')); ?></button></div></div>
<div class="aau-legend"><span><i class="aau-key">V</i><?php echo e(t('View','দেখা')); ?></span><span><i class="aau-key">C</i><?php echo e(t('Create','তৈরি')); ?></span><span><i class="aau-key">U</i><?php echo e(t('Update','পরিবর্তন')); ?></span><span><i class="aau-key">D</i><?php echo e(t('Delete','মুছুন')); ?></span><span class="aau-muted"><?php echo e(t('Inherited rights are shown as Role: Yes/No.','রোল থেকে পাওয়া অনুমতি পাশে দেখানো আছে।')); ?></span></div>
<div class="aau-tree" id="aau-tree">
<?php $__currentLoopData = $tree; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $module): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<details class="aau-module" data-search="<?php echo e(mb_strtolower(t($module->name,$module->name_bn).' '.$module->slug)); ?>" <?php if($loop->first): ?> open <?php endif; ?>><summary><span class="aau-icon">▦</span><strong><?php echo e(t($module->name,$module->name_bn)); ?></strong><small><?php echo e($module->menus->count()); ?> <?php echo e(t('menus','মেনু')); ?></small><span class="aau-caret">⌄</span></summary>
<div class="aau-module-content">
<?php echo $__env->make('authority.admin.authorization.access-control.partials.scope-row',['scopeType'=>'module','entry'=>$module,'entryLabel'=>t($module->name,$module->name_bn),'roleEntries'=>$roleEntries,'grants'=>$grants,'actions'=>$actions], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__currentLoopData = $module->menus; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $menu): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<details class="aau-menu" data-search="<?php echo e(mb_strtolower(t($menu->name,$menu->name_bn).' '.$menu->slug)); ?>" <?php if($loop->first): ?> open <?php endif; ?>><summary><span class="aau-icon menu">☷</span><strong><?php echo e(t($menu->name,$menu->name_bn)); ?></strong><small><?php echo e($menu->children->count() ? $menu->children->count().' '.t('children','চাইল্ড') : t('Direct page','সরাসরি পেজ')); ?></small><span class="aau-caret">⌄</span></summary><div class="aau-menu-content">
<?php echo $__env->make('authority.admin.authorization.access-control.partials.scope-row',['scopeType'=>'menu','entry'=>$menu,'entryLabel'=>t($menu->name,$menu->name_bn),'roleEntries'=>$roleEntries,'grants'=>$grants,'actions'=>$actions], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__currentLoopData = $menu->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $child): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<div class="aau-child" data-search="<?php echo e(mb_strtolower(t($child->name,$child->name_bn).' '.$child->slug)); ?>">
<?php echo $__env->make('authority.admin.authorization.access-control.partials.scope-row',['scopeType'=>'child','entry'=>$child,'entryLabel'=>t($child->name,$child->name_bn),'roleEntries'=>$roleEntries,'grants'=>$grants,'actions'=>$actions], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div></details>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div></details>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div>
<section class="aau-extra"><div class="aau-extra-heading"><span class="aau-icon extra">✧</span><div><h2><?php echo e(t('Extra Permissions','অতিরিক্ত পারমিশন')); ?></h2><p><?php echo e(t('Special actions beyond normal View / Create / Update / Delete.','সাধারণ View/Create/Update/Delete ছাড়াও বিশেষ কার্যক্রম।')); ?></p></div></div>
<?php $__empty_1 = true; $__currentLoopData = $extraGroups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $groupName=>$permissions): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
<div class="aau-extra-group"><h3><?php echo e(ucfirst($groupName)); ?></h3><div class="aau-extra-grid">
<?php $__currentLoopData = $permissions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $permission): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<?php $state=array_key_exists($permission->id,$extraGrants) ? ($extraGrants[$permission->id] ? 'allow' : 'deny') : 'inherit'; ?>
<label class="aau-extra-item"><span><strong><?php echo e(t($permission->name,$permission->name_bn)); ?></strong><small><?php echo e($permission->key); ?></small></span><select class="aau-field" name="extra[<?php echo e($permission->id); ?>]" aria-label="<?php echo e(t($permission->name,$permission->name_bn)); ?>" <?php if(!$canEdit): echo 'disabled'; endif; ?>><option value="inherit" <?php if($state==='inherit'): echo 'selected'; endif; ?>><?php echo e(t('Inherit','রোল অনুসরণ')); ?></option><option value="allow" <?php if($state==='allow'): echo 'selected'; endif; ?>><?php echo e(t('Allow','অনুমতি')); ?></option><option value="deny" <?php if($state==='deny'): echo 'selected'; endif; ?>><?php echo e(t('Deny','নিষেধ')); ?></option></select></label>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div></div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
<p class="aau-muted"><?php echo e(t('No extra permissions are configured.','কোনো অতিরিক্ত পারমিশন সেট করা নেই।')); ?></p>
<?php endif; ?>
</section>
<div class="aau-sticky"><div><strong><?php echo e(t('Permission changes','পারমিশনের পরিবর্তন')); ?></strong><small><?php echo e(t('User-specific overrides only; role permissions remain unchanged.','শুধু এই ইউজারের override বদলাবে, রোল অপরিবর্তিত।')); ?></small></div><div class="aau-tools"><button type="reset" class="aa-button secondary" <?php if(!$canEdit): echo 'disabled'; endif; ?>><?php echo e(t('Reset Changes','পরিবর্তন বাতিল')); ?></button><button type="submit" class="aa-button" <?php if(!$canEdit): echo 'disabled'; endif; ?>><?php echo e(t('Save User Access','ইউজার অ্যাক্সেস সংরক্ষণ')); ?></button></div></div>
</form>
<?php $__env->startPush('scripts'); ?>
<script>
(()=>{const root=document.getElementById('aau-tree'),search=document.getElementById('aau-search');if(!root)return;
const nodes=[...root.querySelectorAll('[data-search]')];
search?.addEventListener('input',()=>{const q=search.value.trim().toLocaleLowerCase();nodes.forEach(n=>n.hidden=false);if(!q)return;root.querySelectorAll('.aau-module').forEach(m=>{const matching=[m,...m.querySelectorAll('[data-search]')].some(n=>(n.dataset.search||'').includes(q));m.hidden=!matching;if(matching){m.open=true;m.querySelectorAll('.aau-menu').forEach(n=>{const hit=n.dataset.search.includes(q)||[...n.querySelectorAll('[data-search]')].some(c=>c.dataset.search.includes(q));n.hidden=!hit;if(hit)n.open=true;});}});});
document.getElementById('aau-expand')?.addEventListener('click',()=>root.querySelectorAll('details').forEach(n=>n.open=true));
document.getElementById('aau-collapse')?.addEventListener('click',()=>root.querySelectorAll('details').forEach(n=>n.open=false));
})();
</script>
<?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('authority.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\authority\admin\authorization\access-control\edit.blade.php ENDPATH**/ ?>