<?php $__env->startPush('styles'); ?><?php echo $__env->make('portals.partials.subscription-billing-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
<div class="subscription-ui">
    <div class="su-heading"><div><h1><?php echo e(t('Subscription payment','সাবস্ক্রিপশন পেমেন্ট')); ?></h1><p><?php echo e($payment->reference); ?></p></div><a class="su-button secondary" href="<?php echo e(route('authority.admin.businesses.subscriptions.payments.index')); ?>"><?php echo e(t('Back to payments','পেমেন্টে ফিরুন')); ?></a></div>
    <?php if(session('warning')): ?><div class="su-note warning" role="status"><?php echo e(session('warning')); ?></div><?php endif; ?>
    <?php ($paymentMethod = $payment->method_snapshot ?? $payment->method?->only(['name','name_bn','account_name','account_number','instructions']) ?? []); ?>
    <div class="su-details-grid"><div>
        <section class="su-card">
            <div class="su-card-head"><h2><?php echo e($payment->business?->name??'—'); ?></h2><?php echo $__env->make('portals.partials.subscription-payment-status', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></div>
            <dl class="su-definition">
                <div><dt><?php echo e(t('Reference','রেফারেন্স')); ?></dt><dd><?php echo e($payment->reference); ?></dd></div>
                <div><dt><?php echo e(t('Plan','প্ল্যান')); ?></dt><dd><?php echo e($payment->plan_name); ?></dd></div>
                <div><dt><?php echo e(t('Billing period','বিলিং সময়কাল')); ?></dt><dd><?php echo $__env->make('portals.partials.subscription-term',['cycle'=>$payment->billing_cycle,'interval'=>$payment->billing_interval,'unlimited'=>(bool)$payment->is_basic_plan], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></dd></div>
                <div><dt><?php echo e(t('Payment method','পেমেন্ট পদ্ধতি')); ?></dt><dd><?php echo e($payment->kind==='free' ? t('Free plan','ফ্রি প্ল্যান') : t($paymentMethod['name']??'', $paymentMethod['name_bn']??null)); ?></dd></div>
                <?php if($payment->kind==='manual' && !empty($paymentMethod['account_name'])): ?><div><dt><?php echo e(t('Receiving account','পেমেন্ট গ্রহণের অ্যাকাউন্ট')); ?></dt><dd><?php echo e($paymentMethod['account_name']); ?></dd></div><?php endif; ?>
                <?php if($payment->kind==='manual' && !empty($paymentMethod['account_number'])): ?><div><dt><?php echo e(t('Account / mobile number','অ্যাকাউন্ট / মোবাইল নম্বর')); ?></dt><dd><?php echo e($paymentMethod['account_number']); ?></dd></div><?php endif; ?>
                <?php if($payment->payment_reference): ?><div><dt><?php echo e(t('Transaction reference','ট্রানজেকশন রেফারেন্স')); ?></dt><dd><?php echo e($payment->payment_reference); ?></dd></div><?php endif; ?>
                <div><dt><?php echo e(t('Submitted','জমা দেওয়া হয়েছে')); ?></dt><dd><?php echo e($payment->created_at?->format('d M Y, h:i A')); ?></dd></div>
                <?php if($payment->paid_at): ?><div><dt><?php echo e(t('Payment verified','পেমেন্ট যাচাই')); ?></dt><dd><?php echo e($payment->paid_at->format('d M Y, h:i A')); ?></dd></div><?php endif; ?>
                <?php if($payment->activated_at): ?><div><dt><?php echo e(t('Subscription updated','সাবস্ক্রিপশন আপডেট')); ?></dt><dd><?php echo e($payment->activated_at->format('d M Y, h:i A')); ?></dd></div><?php endif; ?>
                <?php if($payment->period_starts_at): ?><div><dt><?php echo e(t('Period starts','মেয়াদ শুরু')); ?></dt><dd><?php echo e($payment->period_starts_at->format('d M Y')); ?></dd></div><?php endif; ?>
                <?php if($payment->period_ends_at): ?><div><dt><?php echo e(t('Period ends','মেয়াদ শেষ')); ?></dt><dd><?php echo e($payment->period_ends_at->format('d M Y')); ?></dd></div><?php endif; ?>
            </dl>
            <?php if($payment->payer_name || $payment->payer_email || $payment->payer_phone): ?><div class="su-review-separator"></div><h2><?php echo e(t('Payer details','পেমেন্টকারীর তথ্য')); ?></h2><dl class="su-definition">
                <?php if($payment->payer_name): ?><div><dt><?php echo e(t('Name','নাম')); ?></dt><dd><?php echo e($payment->payer_name); ?></dd></div><?php endif; ?>
                <?php if($payment->payer_email): ?><div><dt><?php echo e(t('Email','ইমেইল')); ?></dt><dd><?php echo e($payment->payer_email); ?></dd></div><?php endif; ?>
                <?php if($payment->payer_phone): ?><div><dt><?php echo e(t('Phone','ফোন')); ?></dt><dd><?php echo e($payment->payer_phone); ?></dd></div><?php endif; ?>
                <?php if($payment->payer_address): ?><div><dt><?php echo e(t('Address','ঠিকানা')); ?></dt><dd><?php echo e($payment->payer_address); ?></dd></div><?php endif; ?>
                <?php if($payment->payer_city || $payment->payer_country): ?><div><dt><?php echo e(t('City / country','শহর / দেশ')); ?></dt><dd><?php echo e(implode(', ',array_filter([$payment->payer_city,$payment->payer_country]))); ?></dd></div><?php endif; ?>
            </dl><?php endif; ?>
            <?php if($payment->payer_note): ?><div class="su-note"><strong><?php echo e(t('Payment note','পেমেন্টের নোট')); ?></strong><p class="su-pre"><?php echo e($payment->payer_note); ?></p></div><?php endif; ?>
            <?php if($payment->review_note): ?><div class="su-note"><strong><?php echo e(t('Review note','যাচাইয়ের মন্তব্য')); ?></strong><p class="su-pre"><?php echo e($payment->review_note); ?></p></div><?php endif; ?>
            <?php if($proofUrl): ?><a class="su-button secondary" href="<?php echo e($proofUrl); ?>" target="_blank" rel="noopener"><?php echo e(t('View payment proof','পেমেন্টের প্রমাণ দেখুন')); ?></a><?php endif; ?>
        </section>
    </div><aside>
        <section class="su-card"><h2><?php echo e(t('Payment summary','পেমেন্টের হিসাব')); ?></h2><div class="su-summary-total"><span><?php echo e(t('Amount','পরিমাণ')); ?></span><strong><?php echo e($payment->currency); ?> <?php echo e(number_format((float)$payment->amount,2)); ?></strong></div>
            <?php if($payment->kind==='sslcommerz' && $payment->gateway_net_amount!==null): ?><dl class="su-definition"><div><dt><?php echo e(t('Gateway reported net','গেটওয়ে অনুযায়ী নিট পরিমাণ')); ?></dt><dd><?php echo e($payment->currency); ?> <?php echo e(number_format((float)$payment->gateway_net_amount,2)); ?></dd></div></dl><?php endif; ?>
            <?php if($payment->status==='paid'): ?><div class="su-note success"><?php echo e(t('Payment confirmed and subscription updated.','পেমেন্ট নিশ্চিত এবং সাবস্ক্রিপশন আপডেট হয়েছে।')); ?></div><?php endif; ?>
        </section>
        <?php if($canReview && $payment->kind==='manual' && $payment->status==='pending'): ?>
            <section class="su-card"><h2><?php echo e(t('Verify received payment','গৃহীত পেমেন্ট যাচাই')); ?></h2><p class="su-subtle"><?php echo e(t('Match the reference and full amount against the authority’s receiving account before approving.','অনুমোদনের আগে অথরিটির গ্রহণের অ্যাকাউন্টে রেফারেন্স ও সম্পূর্ণ টাকার পরিমাণ মিলিয়ে নিন।')); ?></p>
                <form method="POST" action="<?php echo e(route('authority.admin.businesses.subscriptions.payments.approve',['payment'=>$payment->id])); ?>" data-subscription-submit>
                    <?php echo csrf_field(); ?><label class="su-field"><span><?php echo e(t('Verification note (optional)','যাচাইয়ের মন্তব্য (ঐচ্ছিক)')); ?></span><textarea class="su-input" name="review_note" rows="3" maxlength="1000"><?php echo e(old('review_note')); ?></textarea></label><button class="su-button" type="submit" style="width:100%"><?php echo e(t('Verify payment & activate','পেমেন্ট নিশ্চিত ও প্ল্যান সক্রিয় করুন')); ?></button>
                </form>
                <details style="margin-top:18px"><summary class="su-subtle" style="cursor:pointer"><?php echo e(t('Reject this payment','পেমেন্ট প্রত্যাখ্যান করুন')); ?></summary>
                    <form method="POST" action="<?php echo e(route('authority.admin.businesses.subscriptions.payments.reject',['payment'=>$payment->id])); ?>" data-subscription-submit style="margin-top:14px"><?php echo csrf_field(); ?><label class="su-field"><span><?php echo e(t('Reason','কারণ')); ?> *</span><textarea class="su-input" name="review_note" rows="3" maxlength="1000" required><?php echo e(old('review_note')); ?></textarea></label><button class="su-button danger" type="submit"><?php echo e(t('Reject payment','পেমেন্ট প্রত্যাখ্যান')); ?></button></form>
                </details>
            </section>
        <?php endif; ?>
        <?php if($canReview && $payment->kind==='sslcommerz' && in_array($payment->status,['pending','review','failed'],true)): ?>
            <section class="su-card"><h2><?php echo e(t('Gateway verification','গেটওয়ের যাচাই')); ?></h2><p class="su-subtle"><?php echo e(t('Check the transaction with SSLCommerz. The plan activates only after a successful verification.','SSLCommerz-এ ট্রানজেকশন যাচাই করুন। সফল যাচাইয়ের পরই প্ল্যান সক্রিয় হবে।')); ?></p>
                <form method="POST" action="<?php echo e(route('authority.admin.businesses.subscriptions.payments.verify',['payment'=>$payment->id])); ?>" data-subscription-submit><?php echo csrf_field(); ?><button class="su-button secondary" type="submit" style="width:100%"><?php echo e(t('Verify with SSLCommerz','SSLCommerz-এ যাচাই করুন')); ?></button></form>
                <?php if($canApproveReviewed??false): ?>
                    <div class="su-review-separator"></div><h2><?php echo e(t('Accept reviewed payment','যাচাই করা পেমেন্ট গ্রহণ')); ?></h2><p class="su-subtle"><?php echo e(t('The gateway flagged this payment for review. Accept it only after completing your review.','গেটওয়ে এই পেমেন্ট যাচাইয়ের জন্য চিহ্নিত করেছে। যাচাই সম্পন্ন করার পর গ্রহণ করুন।')); ?></p>
                    <form method="POST" action="<?php echo e(route('authority.admin.businesses.subscriptions.payments.approve',['payment'=>$payment->id])); ?>" data-subscription-submit><?php echo csrf_field(); ?><label class="su-field"><span><?php echo e(t('Review note','যাচাইয়ের মন্তব্য')); ?> *</span><textarea class="su-input" name="review_note" rows="3" maxlength="1000" required><?php echo e(old('review_note')); ?></textarea></label><label class="su-check"><input type="checkbox" name="accept_reviewed_payment" value="1" required><span><?php echo e(t('I have reviewed and accept this verified gateway payment.','আমি গেটওয়ের যাচাইকৃত পেমেন্টটি পর্যালোচনা করে গ্রহণ করছি।')); ?></span></label><button class="su-button" type="submit"><?php echo e(t('Accept payment & activate','পেমেন্ট গ্রহণ ও প্ল্যান সক্রিয় করুন')); ?></button></form>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </aside></div>
</div>
<?php $__env->stopSection(); ?>
<?php $__env->startPush('scripts'); ?><?php echo $__env->make('portals.partials.subscription-billing-script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php $__env->stopPush(); ?>

<?php echo $__env->make('authority.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\authority\admin\businesses\subscriptions\payments\show.blade.php ENDPATH**/ ?>