<?php $__env->startSection('content'); ?>
<div class="ret-page subscription-ui">
    <?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('portals.partials.subscription-billing-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
    <main class="workspace-content">
        <div class="su-heading"><div><h1><?php echo e(t('Subscription payment','সাবস্ক্রিপশন পেমেন্ট')); ?></h1><p><?php echo e($payment->reference); ?></p></div><a class="su-button secondary" href="<?php echo e(route('business.admin.settings.subscription.index')); ?>"><?php echo e(t('Back to subscriptions','সাবস্ক্রিপশনে ফিরুন')); ?></a></div>
        <?php if(session('success')): ?><div class="su-success" role="status"><?php echo e(session('success')); ?></div><?php endif; ?>
        <?php if(session('warning')): ?><div class="su-note warning" role="status"><?php echo e(session('warning')); ?></div><?php endif; ?>
        <?php if($errors->any()): ?><div class="su-error" role="alert"><?php echo e($errors->first()); ?></div><?php endif; ?>
        <?php ($paymentMethod = $payment->method_snapshot ?? $payment->method?->only(['name','name_bn','account_name','account_number','instructions']) ?? []); ?>
        <div class="su-details-grid"><div>
            <section class="su-card">
                <div class="su-card-head"><h2><?php echo e($payment->plan_name); ?></h2><?php echo $__env->make('portals.partials.subscription-payment-status', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></div>
                <?php if($payment->status==='paid'): ?>
                    <div class="su-note success"><?php echo e(t('Payment verified. Your subscription has been updated.','পেমেন্ট যাচাই হয়েছে। আপনার সাবস্ক্রিপশন আপডেট হয়েছে।')); ?></div>
                <?php elseif($payment->status==='pending' && $payment->kind==='manual'): ?>
                    <div class="su-note warning"><?php echo e(t('Your payment details are awaiting platform verification. You can track the result on this page.','আপনার পেমেন্টের তথ্য প্ল্যাটফর্মের যাচাইয়ের অপেক্ষায় আছে। এই পেজে যাচাইয়ের ফল দেখতে পারবেন।')); ?></div>
                <?php elseif($payment->status==='review' || in_array($payment->gateway_status,['starting','uncertain'],true)): ?>
                    <div class="su-note warning"><?php echo e(t('Payment confirmation needs further verification. Keep this reference and wait for the result before making another payment.','পেমেন্ট নিশ্চিত করতে আরও যাচাই প্রয়োজন। এই রেফারেন্সটি রাখুন এবং নতুন পেমেন্ট করার আগে ফলাফলের জন্য অপেক্ষা করুন।')); ?></div>
                <?php elseif($payment->status==='failed'): ?>
                    <div class="su-note warning"><?php echo e(t('This payment could not be confirmed. If money was deducted, contact the platform with this reference before paying again.','এই পেমেন্ট নিশ্চিত করা যায়নি। টাকা কেটে থাকলে আবার পেমেন্ট করার আগে এই রেফারেন্স দিয়ে প্ল্যাটফর্মে যোগাযোগ করুন।')); ?></div>
                <?php elseif(in_array($payment->status,['cancelled','rejected'],true)): ?>
                    <div class="su-note"><?php echo e(t('This payment did not activate a subscription.','এই পেমেন্ট দিয়ে সাবস্ক্রিপশন সক্রিয় হয়নি।')); ?></div>
                <?php endif; ?>
                <dl class="su-definition">
                    <div><dt><?php echo e(t('Business','ব্যবসা')); ?></dt><dd><?php echo e($business->name); ?></dd></div>
                    <div><dt><?php echo e(t('Reference','রেফারেন্স')); ?></dt><dd><?php echo e($payment->reference); ?></dd></div>
                    <div><dt><?php echo e(t('Billing period','বিলিং সময়কাল')); ?></dt><dd><?php echo $__env->make('portals.partials.subscription-term',['cycle'=>$payment->billing_cycle,'interval'=>$payment->billing_interval,'unlimited'=>(bool)$payment->is_basic_plan], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></dd></div>
                    <div><dt><?php echo e(t('Payment method','পেমেন্ট পদ্ধতি')); ?></dt><dd><?php echo e($payment->kind==='free' ? t('Free plan','ফ্রি প্ল্যান') : t($paymentMethod['name']??'', $paymentMethod['name_bn']??null)); ?></dd></div>
                    <?php if($payment->kind==='manual' && !empty($paymentMethod['account_name'])): ?><div><dt><?php echo e(t('Receiving account','পেমেন্ট গ্রহণের অ্যাকাউন্ট')); ?></dt><dd><?php echo e($paymentMethod['account_name']); ?></dd></div><?php endif; ?>
                    <?php if($payment->kind==='manual' && !empty($paymentMethod['account_number'])): ?><div><dt><?php echo e(t('Account / mobile number','অ্যাকাউন্ট / মোবাইল নম্বর')); ?></dt><dd><?php echo e($paymentMethod['account_number']); ?></dd></div><?php endif; ?>
                    <div><dt><?php echo e(t('Submitted','জমা দেওয়া হয়েছে')); ?></dt><dd><?php echo e($payment->created_at?->format('d M Y, h:i A')); ?></dd></div>
                    <?php if($payment->paid_at): ?><div><dt><?php echo e(t('Payment verified','পেমেন্ট যাচাই')); ?></dt><dd><?php echo e($payment->paid_at->format('d M Y, h:i A')); ?></dd></div><?php endif; ?>
                    <?php if($payment->period_starts_at): ?><div><dt><?php echo e(t('Period starts','মেয়াদ শুরু')); ?></dt><dd><?php echo e($payment->period_starts_at->format('d M Y')); ?></dd></div><?php endif; ?>
                    <?php if($payment->period_ends_at): ?><div><dt><?php echo e(t('Period ends','মেয়াদ শেষ')); ?></dt><dd><?php echo e($payment->period_ends_at->format('d M Y')); ?></dd></div><?php endif; ?>
                    <?php if($payment->payment_reference): ?><div><dt><?php echo e(t('Transaction reference','ট্রানজেকশন রেফারেন্স')); ?></dt><dd><?php echo e($payment->payment_reference); ?></dd></div><?php endif; ?>
                </dl>
                <?php if($payment->payer_note): ?><div class="su-note"><strong><?php echo e(t('Your note','আপনার নোট')); ?></strong><p class="su-pre"><?php echo e($payment->payer_note); ?></p></div><?php endif; ?>
                <?php if($payment->review_note): ?><div class="su-note"><strong><?php echo e(t('Review note','যাচাইয়ের মন্তব্য')); ?></strong><p class="su-pre"><?php echo e($payment->review_note); ?></p></div><?php endif; ?>
                <?php if($proofUrl): ?><a class="su-button secondary" href="<?php echo e($proofUrl); ?>" target="_blank" rel="noopener"><?php echo e(t('View payment proof','পেমেন্টের প্রমাণ দেখুন')); ?></a><?php endif; ?>
            </section>
        </div><aside>
            <section class="su-card"><h2><?php echo e(t('Payment summary','পেমেন্টের হিসাব')); ?></h2><div class="su-summary-total"><span><?php echo e(t('Amount','পরিমাণ')); ?></span><strong><?php echo e($payment->currency); ?> <?php echo e(number_format((float)$payment->amount,2)); ?></strong></div>
                <p class="su-subtle"><?php echo e(t('This payment is for your business subscription on the platform.','এই পেমেন্ট প্ল্যাটফর্মে আপনার ব্যবসার সাবস্ক্রিপশনের জন্য।')); ?></p>
                <?php if($canManage && $canRetryGateway): ?>
                    <form method="POST" action="<?php echo e(route('business.admin.settings.subscription.gateway',['payment'=>$payment->id])); ?>" data-subscription-submit style="margin-top:18px"><?php echo csrf_field(); ?><button type="submit" class="su-button" style="width:100%"><?php echo e(t('Continue to SSLCommerz','SSLCommerz-এ এগিয়ে যান')); ?></button></form>
                <?php endif; ?>
                <?php if($payment->kind==='sslcommerz' && $payment->status!=='paid'): ?><a class="su-button secondary" style="margin-top:10px;width:100%" href="<?php echo e(route('business.admin.settings.subscription.show',['payment'=>$payment->id])); ?>"><?php echo e(t('Refresh status','অবস্থা আবার দেখুন')); ?></a><?php endif; ?>
            </section>
        </aside></div>
    </main>
</div>
<?php echo $__env->make('portals.partials.subscription-billing-script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\settings\subscription\show.blade.php ENDPATH**/ ?>