<?php $__env->startPush('styles'); ?>
<?php echo $__env->make('public.business.admin.configurations._workspace_styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.approval._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.approval._workflow_styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
<?php
$key=request()->route('business');
$prefix='business.admin.approval.approval-workflows.';
$scopeLabels=['module'=>t('Choose module','মডিউল নির্বাচন'), 'menu'=>t('Entire module','সম্পূর্ণ মডিউল'),
    'child'=>t('Entire menu','সম্পূর্ণ মেনু'), 'select'=>t('Choose a module to preview the rule scope.','স্কোপ দেখতে একটি মডিউল নির্বাচন করুন।'),
    'allModule'=>t('Approval applies to all actions under this module.','এই মডিউলের সব কাজ অনুমোদনের আওতায়।'),
    'allMenu'=>t('Approval applies to all actions under this menu.','এই মেনুর সব কাজ অনুমোদনের আওতায়।'),
    'oneChild'=>t('Approval applies to the selected child menu.','নির্বাচিত চাইল্ড মেনুতে অনুমোদন লাগবে।')];
?>
<div class="workspace-layout approval-page">
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
    <div class="ap-head">
        <div><small><?php echo e(t('Approval / Configuration','অনুমোদন / কনফিগারেশন')); ?></small><h1><?php echo e(t('Approval Workflows','অনুমোদন ওয়ার্কফ্লো')); ?></h1><p><?php echo e(t('Set approval rules for any Module, Menu or Child Menu, with named approvers.','যেকোনো মডিউল, মেনু বা চাইল্ড মেনুর জন্য ইউজারভিত্তিক অনুমোদন নির্ধারণ করুন।')); ?></p></div>
        <?php if($permissions['create']): ?><button type="button" class="ap-btn primary" data-ap-open="ap-create">＋ <?php echo e(t('New Workflow','নতুন ওয়ার্কফ্লো')); ?></button><?php endif; ?>
    </div>
    <?php if($errors->any()): ?><div class="ap-notice ap-warning" role="alert"><strong><?php echo e(t('Please correct the form errors.','ফর্মের ভুলগুলো ঠিক করুন।')); ?></strong><ul><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div><?php endif; ?>
    <div class="ap-notice"><strong><?php echo e(t('Rule priority: Action → Child → Menu → Module.','নিয়মের অগ্রাধিকার: চাইল্ড → মেনু → মডিউল।')); ?></strong> <?php echo e(t('A matching active rule queues a change. Business effects run only when the final assigned user approves. For legacy master-data requests, the source row stays inactive until approval.','সক্রিয় নিয়ম থাকলে পরিবর্তন অপেক্ষায় থাকবে। শেষ ইউজার অনুমোদন দেওয়ার পরেই হিসাব/স্টক বা অন্যান্য প্রভাব কার্যকর হবে। পুরোনো master-data approval-এ রেকর্ড অনুমোদন না হওয়া পর্যন্ত inactive থাকবে।')); ?></div>
    <div class="ap-card">
        <div class="ap-toolbar"><strong style="margin-right:auto"><?php echo e(t('Configured workflows','কনফিগার করা নিয়ম')); ?></strong><span class="ap-badge"><?php echo e($records->total()); ?> <?php echo e(t('workflows','ওয়ার্কফ্লো')); ?></span></div>
        <div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>#</th><th><?php echo e(t('Workflow / Scope','ওয়ার্কফ্লো / স্কোপ')); ?></th><th><?php echo e(t('Approval chain','অনুমোদনকারী')); ?></th><th><?php echo e(t('Status','অবস্থা')); ?></th><th scope="col"><?php echo e(t('Approval Status','অনুমোদনের অবস্থা')); ?></th><th data-admin-actions><?php echo e(t('Action','অ্যাকশন')); ?></th></tr></thead><tbody>
            <?php $__empty_1 = true; $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $entry): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <tr data-audit-table="approval_workflows" data-audit-id="<?php echo e($entry->id); ?>">
                    <td><?php echo e($entry->id); ?></td>
                    <td><strong><?php echo e($entry->name); ?></strong><small><?php echo e($entry->action_key ?: $entry->scope_key); ?> · v<?php echo e($entry->version_no); ?></small><small><?php echo e(t('Priority','অগ্রাধিকার')); ?>: <?php echo e($entry->priority); ?> · <?php echo e(t('SLA hours','সময়সীমা ঘণ্টা')); ?>: <?php echo e($entry->sla_hours); ?></small>
                    <?php $ruleValues=json_decode($entry->conditions??'[]',true)?:[]; ?>
                    <?php $__currentLoopData = $ruleValues; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field=>$value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><small><?php echo e($field); ?>: <?php echo e(in_array($field,['min_total','max_total'],true)?number_format($value/100,2):$value); ?></small><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    <details><summary><?php echo e(t('Version history','সংস্করণ ইতিহাস')); ?></summary><?php $__currentLoopData = $versions->get($entry->id,collect()); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $version): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php $v=json_decode($version->snapshot,true)?:[]; ?><small>v<?php echo e($version->version_no); ?> · <?php echo e($version->created_at); ?> · <?php echo e($v['workflow']['name']??''); ?> · <?php echo e(implode(' → ',array_map(fn($x)=>$x['user_id']??'Role',$v['steps']??[]))); ?></small><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></details></td>
                    <td><span class="ap-badge"><?php echo e($entry->steps->count()); ?> <?php echo e(t('steps','ধাপ')); ?></span><small class="ap-chain-summary"><?php $__currentLoopData = $entry->steps; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $step): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php echo e($step->approverUser?->name ?? t('Legacy step','পুরোনো ধাপ')); ?><?php if (! ($loop->last)): ?> → <?php endif; ?> <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></small><?php if($entry->pending_requests_count): ?><small><?php echo e($entry->pending_requests_count); ?> <?php echo e(t('pending','পেন্ডিং')); ?></small><?php endif; ?></td>
                    <td><span class="ap-badge <?php echo e($entry->is_enabled ? 'approved' : 'cancelled'); ?>"><?php echo e($entry->is_enabled ? t('Enabled','চালু') : t('Disabled','বন্ধ')); ?></span></td>
                    <td><?php echo $__env->make('portals.partials.approval-status',['approvalRecord'=>$entry], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></td><td><?php if($permissions['update']): ?><button class="ap-btn" type="button" data-ap-open="ap-edit-<?php echo e($entry->id); ?>"><?php echo e(t('Edit','পরিবর্তন')); ?></button><?php else: ?> — <?php endif; ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <tr><td colspan="6"><?php echo e(t('No workflow yet. Without an enabled rule, changes work as before and new data is Approved by default.','কোনো ওয়ার্কফ্লো নেই। নিয়ম চালু না থাকলে আগের মতো কাজ হবে এবং নতুন তথ্য Approved হবে।')); ?></td></tr>
            <?php endif; ?>
        </tbody></table></div>
        <div class="ap-pagination"><span><?php echo e($records->firstItem() ?? 0); ?>–<?php echo e($records->lastItem() ?? 0); ?> / <?php echo e($records->total()); ?></span><?php echo e($records->onEachSide(1)->links()); ?></div>
    </div>
    <?php echo $__env->make('public.business.admin.approval.approval-workflows.partials.form-modal',['dialogId'=>'ap-create','entry'=>null,'scopeTree'=>$scopeTree,'userOptions'=>$users,'postUrl'=>route($prefix.'store',['business'=>$key])], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $editing): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <?php echo $__env->make('public.business.admin.approval.approval-workflows.partials.form-modal',['dialogId'=>'ap-edit-'.$editing->id,'entry'=>$editing,'scopeTree'=>$scopeTree,'userOptions'=>$users,'postUrl'=>route($prefix.'update',['business'=>$key,'record'=>$editing->id])], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</main></div>
<?php $__env->startPush('scripts'); ?>
<?php $reopenScope=old('_form_scope'); ?>
<script>
(()=>{
    const tree=<?php echo \Illuminate\Support\Js::from($scopeTree)->toHtml() ?>, words=<?php echo \Illuminate\Support\Js::from($scopeLabels)->toHtml() ?>, reopen=<?php echo \Illuminate\Support\Js::from($reopenScope)->toHtml() ?>, actionOptions=<?php echo \Illuminate\Support\Js::from($actionOptions)->toHtml() ?>;
    const option=(value,text)=>{const o=document.createElement('option');o.value=String(value);o.textContent=text;return o;};
    const reset=(field,placeholder)=>field.replaceChildren(option('',placeholder));
    const refresh=(dialog)=>window.NexaSearchSelect?.refresh?.(dialog);
    const renumber=dialog=>{
        const rows=[...dialog.querySelectorAll('[data-ap-step-list] > [data-ap-step-row]')];
        rows.forEach((row,i)=>{
            row.querySelector('[data-ap-step-number]').textContent=i+1;
            row.querySelector('[data-ap-step-up]').disabled=i===0;
            row.querySelector('[data-ap-step-down]').disabled=i===rows.length-1;
            row.querySelector('[data-ap-step-remove]').disabled=rows.length===1;
        });
    };
    document.querySelectorAll('.ap-workflow-dialog').forEach(dialog=>{
        const form=dialog.querySelector('[data-ap-workflow-form]');
        const moduleField=form.querySelector('[data-ap-module]'), menuField=form.querySelector('[data-ap-menu]'), childField=form.querySelector('[data-ap-child]');
        const preview=form.querySelector('[data-ap-scope-summary]');
        const actionField=form.querySelector('[data-ap-action]');
        const updateConditions=()=>{
            const fields=actionOptions.find(x=>x.key===actionField.value)?.fields??[];
            form.querySelectorAll('[data-ap-condition]').forEach(box=>{const enabled=fields.includes(box.dataset.apCondition);box.style.display=enabled?'':'none';box.querySelector('input,select').disabled=!enabled;});
        };
        const populateActions=(keep='')=>{
            reset(actionField,<?php echo \Illuminate\Support\Js::from(t('All actions in this scope (fallback)','এই স্কোপের সব কাজ (ফলব্যাক)'))->toHtml() ?>);
            for(const a of actionOptions.filter(a=>String(a.module_id)===moduleField.value&&String(a.menu_id)===menuField.value&&String(a.child_menu_id??'')===childField.value))actionField.append(option(a.key,a.key));
            if(keep&&[...actionField.options].some(o=>o.value===keep))actionField.value=keep;
            updateConditions();
        };
        actionField.addEventListener('change',()=>{updateConditions();refresh(dialog);});
        const findModule=()=>tree.find(m=>String(m.id)===moduleField.value);
        const findMenu=()=>findModule()?.menus.find(m=>String(m.id)===menuField.value);
        const updatePreview=()=>{
            const m=findModule(),n=findMenu(),c=n?.children.find(x=>String(x.id)===childField.value);
            preview.textContent=!m?words.select:(m.label+(n?' / '+n.label:'')+(c?' / '+c.label:'')+' — '+(c?words.oneChild:n?words.allMenu:words.allModule));
        };
        const populateChildren=(keep='')=>{
            reset(childField,words.child);
            for(const child of findMenu()?.children??[])childField.append(option(child.id,child.label));
            if(keep&&[...childField.options].some(o=>o.value===String(keep)))childField.value=String(keep);
            childField.disabled=moduleField.disabled||!findMenu()||!(findMenu()?.children.length);
            updatePreview();populateActions();refresh(dialog);
        };
        const populateMenus=(keep='',child='')=>{
            reset(menuField,words.menu);
            for(const menu of findModule()?.menus??[])menuField.append(option(menu.id,menu.label));
            if(keep&&[...menuField.options].some(o=>o.value===String(keep)))menuField.value=String(keep);
            menuField.disabled=moduleField.disabled||!findModule()||!(findModule()?.menus.length);
            populateChildren(child);
        };
        populateMenus(form.dataset.initialMenu,form.dataset.initialChild);populateActions(form.dataset.initialAction);refresh(dialog);
        moduleField.addEventListener('change',()=>populateMenus());
        menuField.addEventListener('change',()=>populateChildren());
        childField.addEventListener('change',()=>{updatePreview();populateActions();refresh(dialog);});
        const list=dialog.querySelector('[data-ap-step-list]');renumber(dialog);
        dialog.querySelector('[data-ap-add-step]').addEventListener('click',()=>{
            list.appendChild(dialog.querySelector('[data-ap-step-template]').content.cloneNode(true));
            renumber(dialog);refresh(dialog);list.lastElementChild?.querySelector('select')?.focus();
        });
        list.addEventListener('click',e=>{
            const button=e.target.closest('[data-ap-step-remove],[data-ap-step-up],[data-ap-step-down]');if(!button)return;
            const row=button.closest('[data-ap-step-row]');
            if(button.hasAttribute('data-ap-step-remove')&&list.children.length>1)row.remove();
            else if(button.hasAttribute('data-ap-step-up')&&row.previousElementSibling)list.insertBefore(row,row.previousElementSibling);
            else if(button.hasAttribute('data-ap-step-down')&&row.nextElementSibling)list.insertBefore(row.nextElementSibling,row);
            renumber(dialog);
        });
    });
    document.querySelectorAll('[data-ap-open]').forEach(button=>button.addEventListener('click',()=>{
        const dialog=document.getElementById(button.dataset.apOpen);
        if(dialog){dialog.showModal();refresh(dialog);}
    }));
    document.querySelectorAll('[data-ap-close]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog')?.close()));
    if(reopen){const dialog=document.getElementById('ap-'+reopen);if(dialog){dialog.showModal();refresh(dialog);}}
})();
</script>
<?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/approval/approval-workflows/index.blade.php ENDPATH**/ ?>