<?php $__env->startSection('content'); ?>
<div class="ret-page subscription-ui">
    <?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('portals.partials.subscription-billing-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
    <main class="workspace-content">
        <div class="su-heading"><div><h1><?php echo e(t('Subscription','সাবস্ক্রিপশন')); ?></h1><p><?php echo e(t('Choose the plan that fits your business and keep track of your payments.','আপনার ব্যবসার উপযোগী প্ল্যান বেছে নিন এবং পেমেন্টের হিসাব দেখুন।')); ?></p></div><a class="su-button secondary" href="#subscription-plans"><?php echo e(t('View plans','প্ল্যান দেখুন')); ?></a></div>
        <?php if(session('success')): ?><div class="su-success" role="status"><?php echo e(session('success')); ?></div><?php endif; ?>
        <?php if($errors->any()): ?><div class="su-error" role="alert"><strong><?php echo e(t('Please review the details.','তথ্যগুলো যাচাই করুন।')); ?></strong><ul><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div><?php endif; ?>
        <section class="su-card su-current">
            <div class="su-current-top"><div><span class="su-label"><?php echo e(t('Current subscription','বর্তমান সাবস্ক্রিপশন')); ?></span><div class="su-plan-name"><?php echo e($currentSubscription?->plan?->name ?? t('No active subscription','সক্রিয় সাবস্ক্রিপশন নেই')); ?></div></div>
                <?php if($currentSubscription): ?><span class="su-pill good"><?php echo e(t('Active','সক্রিয়')); ?></span><?php else: ?><span class="su-pill wait"><?php echo e(t('Choose a plan','একটি প্ল্যান বেছে নিন')); ?></span><?php endif; ?>
            </div>
            <?php if($currentSubscription): ?>
                <div class="su-metrics">
                    <div><span class="su-label"><?php echo e(t('Started','শুরু')); ?></span><strong><?php echo e($currentSubscription->starts_at?->format('d M Y') ?? '—'); ?></strong></div>
                    <div><span class="su-label"><?php echo e(t('Valid until','মেয়াদ শেষ')); ?></span><strong><?php echo e($currentSubscription->ends_at?->format('d M Y') ?? t('No expiry date','মেয়াদ নির্ধারিত নেই')); ?></strong></div>
                    <div><span class="su-label"><?php echo e(t('Billing period','বিলিং সময়কাল')); ?></span><strong><?php if(!$currentSubscription->ends_at): ?><?php echo e(t('No expiry date','মেয়াদ নির্ধারিত নেই')); ?><?php else: ?>@include('portals.partials.subscription-term',['cycle'=>$currentSubscription->plan?->billing_cycle,'interval'=>$currentSubscription->plan?->billing_interval])<?php endif; ?></strong></div>
                </div>
            <?php else: ?>
                <p class="su-subtle" style="margin:12px 0 0"><?php echo e(t('Select an available plan below. Your access updates after the payment is verified.','নিচে একটি প্ল্যান নির্বাচন করুন। পেমেন্ট যাচাই হলে আপনার অ্যাক্সেস আপডেট হবে।')); ?></p>
            <?php endif; ?>
        </section>
        <?php if (! ($canManage)): ?><div class="su-note"><?php echo e(t('You can view subscriptions and payment history. Contact the business owner or an administrator with subscription permission to purchase a plan.','আপনি সাবস্ক্রিপশন ও পেমেন্টের ইতিহাস দেখতে পারবেন। প্ল্যান কেনার জন্য ব্যবসার মালিক বা সাবস্ক্রিপশনের অনুমতি থাকা অ্যাডমিনের সাথে যোগাযোগ করুন।')); ?></div><?php endif; ?>
        <div class="su-section-head" id="subscription-plans"><h2><?php echo e(t('Available plans','উপলব্ধ প্ল্যান')); ?></h2><span class="su-subtle"><?php echo e(t('Plans available for your business category','আপনার ব্যবসার ক্যাটাগরির জন্য উপলব্ধ প্ল্যান')); ?></span></div>
        <div class="su-plan-grid">
            <?php $__empty_1 = true; $__currentLoopData = $plans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <?php
                    $isCurrentPlan = (int) $currentSubscription?->plan_id === (int) $plan->id;
                    $isUnlimitedPlan = str_ends_with($plan->slug, '-basic') && (float) $plan->price === 0.0;
                    $planTerm = $isUnlimitedPlan ? t('No expiry date','মেয়াদ নির্ধারিত নেই') : trim(view('portals.partials.subscription-term', ['cycle' => $plan->billing_cycle, 'interval' => $plan->billing_interval])->render());
                    $features = is_array($plan->featureLabels ?? null) ? $plan->featureLabels : [];
                ?>
                <article class="su-plan <?php echo e($isCurrentPlan ? 'current' : ''); ?>">
                    <div class="su-plan-title"><h3><?php echo e($plan->name); ?></h3><?php if($isCurrentPlan): ?><span class="su-pill blue"><?php echo e(t('Current','বর্তমান')); ?></span><?php endif; ?></div>
                    <div class="su-plan-price"><?php if((float)$plan->price > 0): ?><small><?php echo e($plan->currency); ?></small> <?php echo e(number_format((float)$plan->price,2)); ?><?php else: ?><?php echo e(t('Free','ফ্রি')); ?><?php endif; ?></div>
                    <div class="su-subtle"><?php if (! ($isUnlimitedPlan)): ?><?php echo e(t('For','সময়কাল')); ?> <?php endif; ?><?php echo e($planTerm); ?></div>
                    <?php if($plan->description): ?><p class="su-plan-description"><?php echo e($plan->description); ?></p><?php endif; ?>
                    <?php if($features): ?><ul class="su-features"><?php $__currentLoopData = array_slice($features,0,6); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $feature): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($feature); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul><?php if(count($features)>6): ?><details class="su-plan-more"><summary><?php echo e(t('More included features','আরও অন্তর্ভুক্ত ফিচার')); ?> (<?php echo e(count($features)-6); ?>)</summary><ul class="su-features"><?php $__currentLoopData = array_slice($features,6); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $feature): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($feature); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></details><?php endif; ?> <?php endif; ?>
                    <?php if($canManage): ?>
                        <button type="button" class="su-button <?php echo e($isCurrentPlan ? 'secondary' : ''); ?>" data-subscription-plan="<?php echo e($plan->id); ?>" data-plan-name="<?php echo e($plan->name); ?>" data-plan-price="<?php echo e(number_format((float)$plan->price,2,'.','')); ?>" data-plan-currency="<?php echo e($plan->currency); ?>" data-plan-current="<?php echo e($isCurrentPlan ? '1' : '0'); ?>" data-plan-term="<?php echo e($planTerm); ?>" <?php if($isCurrentPlan && !$currentSubscription?->ends_at): echo 'disabled'; endif; ?>><?php echo e($isCurrentPlan && !$currentSubscription?->ends_at ? t('Current plan','বর্তমান প্ল্যান') : ($isCurrentPlan ? t('Renew plan','প্ল্যান নবায়ন') : t('Choose plan','প্ল্যান নির্বাচন'))); ?></button>
                    <?php endif; ?>
                </article>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <div class="su-plans-empty"><?php echo e(t('No plans are available for this business yet. Please contact the platform administrator.','এই ব্যবসার জন্য এখনও কোনো প্ল্যান নেই। প্ল্যাটফর্ম অ্যাডমিনের সাথে যোগাযোগ করুন।')); ?></div>
            <?php endif; ?>
        </div>
        <section class="su-card" id="subscription-payments"><div class="su-card-head"><h2><?php echo e(t('Payment history','পেমেন্টের ইতিহাস')); ?></h2><span class="su-subtle"><?php echo e(t('Payments made to the platform','প্ল্যাটফর্মের জন্য করা পেমেন্ট')); ?></span></div>
            <div class="su-table-wrap"><table class="su-table"><thead><tr><th><?php echo e(t('Reference','রেফারেন্স')); ?></th><th><?php echo e(t('Plan','প্ল্যান')); ?></th><th class="su-money"><?php echo e(t('Amount','পরিমাণ')); ?></th><th><?php echo e(t('Status','অবস্থা')); ?></th><th><?php echo e(t('Date','তারিখ')); ?></th><th><?php echo e(t('Details','বিস্তারিত')); ?></th></tr></thead><tbody>
                <?php $__empty_1 = true; $__currentLoopData = $payments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $payment): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr>
                    <td><a class="su-reference" href="<?php echo e(route('business.admin.settings.subscription.show',['payment'=>$payment->id])); ?>"><?php echo e($payment->reference); ?></a></td>
                    <td class="su-wrap"><strong><?php echo e($payment->plan_name); ?></strong><small><?php echo $__env->make('portals.partials.subscription-term',['cycle'=>$payment->billing_cycle,'interval'=>$payment->billing_interval,'unlimited'=>(bool)$payment->is_basic_plan], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></small></td>
                    <td class="su-money"><?php echo e($payment->currency); ?> <?php echo e(number_format((float)$payment->amount,2)); ?></td>
                    <td><?php echo $__env->make('portals.partials.subscription-payment-status', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></td><td><?php echo e($payment->created_at?->format('d M Y')); ?><small><?php echo e($payment->created_at?->format('h:i A')); ?></small></td>
                    <td><a class="su-button secondary small" href="<?php echo e(route('business.admin.settings.subscription.show',['payment'=>$payment->id])); ?>"><?php echo e(t('View','দেখুন')); ?></a></td>
                </tr><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="6" class="su-empty"><?php echo e(t('Your subscription payments will appear here.','আপনার সাবস্ক্রিপশন পেমেন্টগুলো এখানে দেখা যাবে।')); ?></td></tr><?php endif; ?>
            </tbody></table></div><div class="su-pagination"><?php echo $__env->make('public.business.admin.shared.list-ui.pagination',['paginator'=>$payments], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></div>
        </section>
        <?php if($canManage): ?><?php echo $__env->make('public.business.admin.settings.subscription.partials.checkout-dialog', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php endif; ?>
    </main>
</div>
<?php echo $__env->make('portals.partials.subscription-billing-script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/settings/subscription/index.blade.php ENDPATH**/ ?>