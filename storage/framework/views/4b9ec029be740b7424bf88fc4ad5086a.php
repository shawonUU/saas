<?php $__env->startSection('content'); ?>

    <?php
        $aaDefaultPerPage = 20;

        $aaListColumns = [
            ['key' => 'id', 'type' => 'text'],
            ['key' => 'plan', 'type' => 'text'],
            ['key' => 'category', 'type' => 'text'],
            ['key' => 'price', 'type' => 'text'],
            ['key' => 'subscriptions', 'type' => 'text'],
            ['key' => 'status', 'type' => 'bool'],
            ['key'=>'approval_status','type'=>'approval'],['key' => null, 'type' => null],
        ];

        $aaAccess = app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class);
        $aaActor = auth('authority')->user();
    ?>

    <div class="aa-page-head">
        <div>
            <div class="aa-overline">
                <?php echo e(t('BUSINESS / SUBSCRIPTIONS', 'বিজনেস / সাবস্ক্রিপশন')); ?>

            </div>

            <h1><?php echo e(t('Subscription Plans', 'সাবস্ক্রিপশন প্ল্যান')); ?></h1>

            <p>
                <?php echo e(t('Configure category-based plans and their features.', 'ক্যাটাগরি অনুযায়ী প্ল্যান ও ফিচার পরিচালনা করুন।')); ?>

            </p>
        </div>

        <?php if($aaAccess->can($aaActor, 'businesses', 'subscriptions', 'plans', 'create')): ?>
            <button type="button" class="aa-button" data-aa-open="plan-create">
                + <?php echo e(t('New Plan', 'নতুন প্ল্যান')); ?>

            </button>
        <?php endif; ?>
    </div>

    <div class="aa-card aa-list-card">

        <?php echo $__env->make('authority.admin.partials.list-toolbar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

        <div class="aa-scroll">
            <table class="aa-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th><?php echo e(t('Plan', 'প্ল্যান')); ?></th>
                        <th><?php echo e(t('Category', 'ক্যাটাগরি')); ?></th>
                        <th><?php echo e(t('Price', 'মূল্য')); ?></th>
                        <th><?php echo e(t('Subscriptions', 'সাবস্ক্রিপশন')); ?></th>
                        <th><?php echo e(t('Status', 'স্ট্যাটাস')); ?></th>
                        <th scope="col"><?php echo e(t('Approval Status','অনুমোদনের অবস্থা')); ?></th><th data-admin-actions><?php echo e(t('Actions', 'অ্যাকশন')); ?></th>
                    </tr>

                    <?php echo $__env->make('authority.admin.partials.list-filter-row', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </thead>

                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td><?php echo e($plan->id); ?></td>

                            <td>
                                <strong><?php echo e($plan->name); ?></strong>
                                <small><?php echo e($plan->slug); ?></small>
                            </td>

                            <td>
                                <?php echo e($plan->category?->name ?? '—'); ?>

                            </td>

                            <td>
                                <?php echo e($plan->currency); ?>

                                <?php echo e(number_format($plan->price, 2)); ?>

                                / <?php echo e($plan->billing_cycle); ?>

                            </td>

                            <td><?php echo e($plan->subscriptions_count); ?></td>

                            <td>
                                <span class="<?php echo \Illuminate\Support\Arr::toCssClasses([
                                    'aa-status',
                                    'positive' => $plan->is_active,
                                    'danger' => !$plan->is_active,
                                ]); ?>">
                                    <?php echo e($plan->is_active ? t('Active', 'সক্রিয়') : t('Inactive', 'নিষ্ক্রিয়')); ?>

                                </span>
                            </td>

                            <td><?php echo $__env->make('portals.partials.approval-status',['approvalRecord'=>$plan], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></td><td>
                                

                                <?php if($aaAccess->can($aaActor, 'businesses', 'subscriptions', 'plans', 'update')): ?>
                                    <button
                                        type="button"
                                        class="aa-button secondary sm"
                                        data-aa-open="plan-edit-<?php echo e($plan->id); ?>"
                                    >
                                        <?php echo e(t('Edit', 'সম্পাদনা')); ?>

                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="8">
                                <?php echo e(t('No plans.', 'কোনো প্ল্যান নেই।')); ?>

                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php echo $__env->make('authority.admin.partials.list-pagination', ['paginator' => $records], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    </div>

    <?php if($aaAccess->can($aaActor, 'businesses', 'subscriptions', 'plans', 'create')): ?>
        <dialog class="aa-modal aa-modal-wide" id="plan-create">

            <div class="aa-modal-head">
                <h2><?php echo e(t('Create Subscription Plan', 'সাবস্ক্রিপশন প্ল্যান তৈরি')); ?></h2>

                <button
                    type="button"
                    data-aa-close
                    class="aa-button secondary"
                    aria-label="<?php echo e(t('Close', 'বন্ধ')); ?>"
                >
                    ×
                </button>
            </div>

            <form
                data-aa-plan-editor
                method="post"
                action="<?php echo e(route('authority.admin.businesses.subscriptions.plans.store')); ?>"
            >
                <?php echo csrf_field(); ?>

                <div class="aa-modal-body">
                    <?php echo $__env->make('authority.admin.businesses.subscriptions.plans.partials.form-fields', ['plan' => null], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>

                <div class="aa-modal-footer">
                    <button type="button" data-aa-close class="aa-button secondary">
                        <?php echo e(t('Cancel', 'বাতিল')); ?>

                    </button>

                    <button class="aa-button" type="submit">
                        <?php echo e(t('Create Plan', 'প্ল্যান তৈরি')); ?>

                    </button>
                </div>
            </form>

        </dialog>
    <?php endif; ?>

    <?php $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        

            <?php if($aaAccess->can($aaActor, 'businesses', 'subscriptions', 'plans', 'update')): ?>
                <dialog class="aa-modal aa-modal-wide" id="plan-edit-<?php echo e($plan->id); ?>">

                    <div class="aa-modal-head">
                        <h2>
                            <?php echo e(t('Edit Plan', 'প্ল্যান সম্পাদনা')); ?> · <?php echo e($plan->name); ?>

                        </h2>

                        <button
                            type="button"
                            data-aa-close
                            class="aa-button secondary"
                            aria-label="<?php echo e(t('Close', 'বন্ধ')); ?>"
                        >
                            ×
                        </button>
                    </div>

                    <form
                        data-aa-plan-editor
                        method="post"
                        action="<?php echo e(route('authority.admin.businesses.subscriptions.plans.update', $plan->id)); ?>"
                    >
                        <?php echo csrf_field(); ?>
                        <?php echo method_field('PUT'); ?>

                        <div class="aa-modal-body">
                            <?php echo $__env->make('authority.admin.businesses.subscriptions.plans.partials.form-fields', ['plan' => $plan], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        </div>

                        <div class="aa-modal-footer">
                            <button type="button" data-aa-close class="aa-button secondary">
                                <?php echo e(t('Cancel', 'বাতিল')); ?>

                            </button>

                            <button class="aa-button" type="submit">
                                <?php echo e(t('Save Changes', 'সংরক্ষণ')); ?>

                            </button>
                        </div>
                    </form>

                </dialog>
            <?php endif; ?>

        
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

    <?php $__env->startPush('scripts'); ?>
        <script>
            (() => {
                const allowed = <?php echo \Illuminate\Support\Js::from($allowed)->toHtml() ?>;

                document.querySelectorAll('[data-aa-plan-editor]').forEach(form => {
                    const category = form.querySelector('[data-plan-category]');

                    if (!category) return;

                    function sync() {
                        const id = category.value;

                        form.querySelectorAll('[data-plan-row]').forEach(row => {
                            const ok = (allowed[row.dataset.type]?.[id] || [])
                                .map(String)
                                .includes(row.dataset.id);

                            const cb = row.querySelector(':scope > label > input[type="checkbox"]');

                            row.hidden = !ok;

                            if (cb) {
                                cb.disabled = !ok;

                                if (!ok) {
                                    cb.checked = false;
                                }
                            }
                        });
                    }

                    category.addEventListener('change', sync);

                    sync();
                });
            })();
        </script>
    <?php $__env->stopPush(); ?>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('authority.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\authority\admin\businesses\subscriptions\plans\index.blade.php ENDPATH**/ ?>