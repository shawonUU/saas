<?php
$formScope = $entry ? 'edit-'.$entry->id : 'create';
$useOld = old('_form_scope') === $formScope;
$initialModule = $useOld ? old('module_id') : ($entry?->module_id);
$initialMenu = $useOld ? old('menu_id') : ($entry?->menu_id);
$initialChild = $useOld ? old('child_menu_id') : ($entry?->child_menu_id);
$chosenUsers = $useOld && is_array(old('step_users')) ? old('step_users') : ($entry ? $entry->steps->pluck('approver_user_id')->all() : [null]);
if (!$chosenUsers) $chosenUsers = [null];
$legacySteps = $entry && $entry->steps->contains(fn($step) => $step->approver_user_id === null);
$enabledValue = $useOld ? old('is_enabled') : ($entry?->is_enabled ? '1' : '0');
?>
<dialog class="ap-dialog ap-workflow-dialog" id="<?php echo e($dialogId); ?>" aria-labelledby="<?php echo e($dialogId); ?>-title">
<form method="POST" action="<?php echo e($postUrl); ?>" data-ap-workflow-form data-initial-module="<?php echo e($initialModule); ?>" data-initial-menu="<?php echo e($initialMenu); ?>" data-initial-child="<?php echo e($initialChild); ?>">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="_form_scope" value="<?php echo e($formScope); ?>">
    <?php if($entry): ?> <?php echo method_field('PUT'); ?> <?php endif; ?>
    <div class="ap-dialog-head ap-modal-top">
        <div class="ap-modal-identity">
            <span class="ap-modal-icon" aria-hidden="true">✦</span>
            <div>
                <small><?php echo e(t('APPROVAL MANAGEMENT','অনুমোদন ব্যবস্থাপনা')); ?></small>
                <h2 id="<?php echo e($dialogId); ?>-title"><?php echo e($entry ? t('Edit Workflow','ওয়ার্কফ্লো পরিবর্তন') : t('New Approval Workflow','নতুন অনুমোদন ওয়ার্কফ্লো')); ?></h2>
                <p><?php echo e(t('Choose the scope and add named approvers in order.','কোন অংশে অনুমোদন লাগবে এবং কারা ধাপে ধাপে অনুমোদন করবেন তা নির্ধারণ করুন।')); ?></p>
            </div>
        </div>
        <button type="button" class="ap-btn ap-icon-btn" data-ap-close aria-label="<?php echo e(t('Close','বন্ধ')); ?>">✕</button>
    </div>
    <div class="ap-dialog-body ap-workflow-body">
        <section class="ap-section">
            <div class="ap-section-title"><span class="ap-section-num">01</span><div><strong><?php echo e(t('Workflow details','ওয়ার্কফ্লো বিবরণ')); ?></strong><small><?php echo e(t('A short name makes approvals easy to find.','সহজ নাম দিলে পরে খুঁজে পাওয়া সুবিধা হবে।')); ?></small></div></div>
            <div class="ap-settings-grid">
                <label class="ap-field"><?php echo e(t('Workflow name','ওয়ার্কফ্লোর নাম')); ?><input name="name" required maxlength="160" value="<?php echo e($useOld ? old('name') : ($entry?->name ?? '')); ?>" placeholder="<?php echo e(t('e.g. Purchase Order Approval','যেমন: ক্রয় অর্ডার অনুমোদন')); ?>"></label>
                <label class="ap-field"><?php echo e(t('Workflow status','ওয়ার্কফ্লোর অবস্থা')); ?><select name="is_enabled"><option value="1" <?php if((string)$enabledValue === '1'): echo 'selected'; endif; ?>><?php echo e(t('Active — approval required','চালু — অনুমোদন প্রয়োজন')); ?></option><option value="0" <?php if((string)$enabledValue === '0'): echo 'selected'; endif; ?>><?php echo e(t('Inactive — direct approval','বন্ধ — সরাসরি অনুমোদিত')); ?></option></select></label>
            </div>
        </section>
        <section class="ap-section ap-scope-section">
            <div class="ap-section-title"><span class="ap-section-num">02</span><div><strong><?php echo e(t('Where should approval apply?','কোথায় অনুমোদন লাগবে?')); ?></strong><small><?php echo e(t('Select Module, then optional Menu, then optional Child Menu.','মডিউল বেছে প্রয়োজনমতো মেনু ও চাইল্ড মেনু নির্বাচন করুন।')); ?></small></div></div>
            <div class="ap-scope-selects">
                <label class="ap-field"><?php echo e(t('Module','মডিউল')); ?> <span class="ap-required">*</span>
                    <select name="module_id" data-ap-module required <?php if((bool)$entry): echo 'disabled'; endif; ?>><option value=""><?php echo e(t('Choose module','মডিউল নির্বাচন')); ?></option>
                        <?php $__currentLoopData = $scopeTree; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $m): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($m['id']); ?>" <?php if((string)$initialModule === (string)$m['id']): echo 'selected'; endif; ?>><?php echo e($m['label']); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <?php if($entry): ?><input type="hidden" name="module_id" value="<?php echo e($entry->module_id); ?>"><?php endif; ?>
                </label>
                <label class="ap-field"><?php echo e(t('Menu','মেনু')); ?> <span class="ap-optional"><?php echo e(t('optional','ঐচ্ছিক')); ?></span>
                    <select name="menu_id" data-ap-menu <?php if((bool)$entry): echo 'disabled'; endif; ?>><option value=""><?php echo e(t('Entire module','সম্পূর্ণ মডিউল')); ?></option></select>
                    <?php if($entry): ?><input type="hidden" name="menu_id" value="<?php echo e($entry->menu_id); ?>"><?php endif; ?>
                </label>
                <label class="ap-field"><?php echo e(t('Child Menu','চাইল্ড মেনু')); ?> <span class="ap-optional"><?php echo e(t('optional','ঐচ্ছিক')); ?></span>
                    <select name="child_menu_id" data-ap-child <?php if((bool)$entry): echo 'disabled'; endif; ?>><option value=""><?php echo e(t('Entire menu','সম্পূর্ণ মেনু')); ?></option></select>
                    <?php if($entry): ?><input type="hidden" name="child_menu_id" value="<?php echo e($entry->child_menu_id); ?>"><?php endif; ?>
                </label>
            </div>
            <div class="ap-scope-preview"><span class="ap-scope-icon">◎</span><span data-ap-scope-summary><?php echo e(t('Choose a module to preview the rule scope.','স্কোপ দেখতে একটি মডিউল নির্বাচন করুন।')); ?></span></div>
            <div class="ap-note"><?php echo e(t('The most specific active workflow wins: Child Menu → Menu → Module. An enabled rule queues changes BEFORE stock, accounts or other posting.', 'সবচেয়ে নির্দিষ্ট নিয়ম আগে প্রযোজ্য: চাইল্ড মেনু → মেনু → মডিউল। চালু থাকলে স্টক, হিসাব বা অন্য কোনো পোস্টিংয়ের আগে আবেদন পেন্ডিং থাকবে।')); ?></div>
        </section>
        <section class="ap-section ap-steps" aria-label="<?php echo e(t('Approval steps','অনুমোদনের ধাপ')); ?>">
            <div class="ap-step-heading">
                <div class="ap-section-title"><span class="ap-section-num">03</span><div><strong><?php echo e(t('Approval chain','অনুমোদনের ধাপ')); ?></strong><small><?php echo e(t('One named user per step. Add as many steps as needed.','প্রতিটি ধাপে একজন নির্দিষ্ট ইউজার। যত প্রয়োজন ধাপ যোগ করুন।')); ?></small></div></div>
                <button type="button" class="ap-btn primary ap-add-step" data-ap-add-step><span aria-hidden="true">＋</span> <?php echo e(t('Add Step','ধাপ যোগ')); ?></button>
            </div>
            <?php if($legacySteps): ?><div class="ap-notice ap-warning" role="status"><?php echo e(t('This is a legacy role-based chain. Select a user in every step before enabling.', 'এটি পুরোনো Role-ভিত্তিক নিয়ম। চালুর আগে প্রতিটি ধাপে ইউজার নির্বাচন করুন।')); ?></div><?php endif; ?>
            <div class="ap-step-list" data-ap-step-list>
                <?php $__currentLoopData = $chosenUsers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $selectedId): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <div class="ap-step-row" data-ap-step-row>
                        <span class="ap-step-count" data-ap-step-number><?php echo e($loop->iteration); ?></span>
                        <label class="ap-field ap-step-select"><?php echo e(t('Approver User','অনুমোদনকারী')); ?>

                            <select name="step_users[]" required><option value=""><?php echo e(t('Choose a user','ইউজার নির্বাচন')); ?></option><?php $__currentLoopData = $userOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $person): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($person->id); ?>" <?php if((string)$selectedId === (string)$person->id): echo 'selected'; endif; ?>><?php echo e($person->name); ?> · <?php echo e($person->email); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select>
                        </label>
                        <div class="ap-step-controls"><button class="ap-btn ap-icon-btn" type="button" data-ap-step-up title="<?php echo e(t('Move up','উপরে')); ?>">↑</button><button class="ap-btn ap-icon-btn" type="button" data-ap-step-down title="<?php echo e(t('Move down','নিচে')); ?>">↓</button><button class="ap-btn ap-icon-btn danger" type="button" data-ap-step-remove title="<?php echo e(t('Remove','বাদ দিন')); ?>">✕</button></div>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
            <template data-ap-step-template><div class="ap-step-row" data-ap-step-row>
                <span class="ap-step-count" data-ap-step-number></span>
                <label class="ap-field ap-step-select"><?php echo e(t('Approver User','অনুমোদনকারী')); ?><select name="step_users[]" required><option value=""><?php echo e(t('Choose a user','ইউজার নির্বাচন')); ?></option><?php $__currentLoopData = $userOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $person): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($person->id); ?>"><?php echo e($person->name); ?> · <?php echo e($person->email); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></label>
                <div class="ap-step-controls"><button class="ap-btn ap-icon-btn" type="button" data-ap-step-up>↑</button><button class="ap-btn ap-icon-btn" type="button" data-ap-step-down>↓</button><button class="ap-btn ap-icon-btn danger" type="button" data-ap-step-remove>✕</button></div>
            </div></template>
        </section>
        <section class="ap-section"><label class="ap-field"><?php echo e(t('Notes (optional)','নোট (ঐচ্ছিক)')); ?><textarea name="description" maxlength="1000" placeholder="<?php echo e(t('When does this workflow need approval?','কখন এই অনুমোদন প্রয়োজন?')); ?>"><?php echo e($useOld ? old('description') : ($entry?->description ?? '')); ?></textarea></label></section>
    </div>
    <div class="ap-dialog-footer ap-modal-footer">
        <span class="ap-footer-hint"><?php echo e(t('Changes take effect for new submissions.','নতুন আবেদন থেকে নিয়ম কার্যকর হবে।')); ?></span>
        <button type="button" class="ap-btn" data-ap-close><?php echo e(t('Cancel','বাতিল')); ?></button>
        <button class="ap-btn primary ap-save" type="submit"><?php echo e($entry ? t('Update Workflow','আপডেট করুন') : t('Create Workflow','তৈরি করুন')); ?></button>
    </div>
</form>
</dialog>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/approval/approval-workflows/partials/form-modal.blade.php ENDPATH**/ ?>