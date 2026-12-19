<?php $__env->startPush('styles'); ?><?php echo $__env->make('portals.partials.subscription-billing-styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
<div class="subscription-ui">
    <div class="su-heading"><div><h1><?php echo e($record ? t('Edit payment method','পেমেন্ট পদ্ধতি সম্পাদনা') : t('Add payment method','পেমেন্ট পদ্ধতি যোগ করুন')); ?></h1><p><?php echo e(t('Use the authority’s receiving account for subscription payments.','সাবস্ক্রিপশন পেমেন্টের জন্য অথরিটির গ্রহণের অ্যাকাউন্ট ব্যবহার করুন।')); ?></p></div><a class="su-button secondary" href="<?php echo e(route('authority.admin.businesses.subscriptions.payment-methods.index')); ?>"><?php echo e(t('Back','ফিরুন')); ?></a></div>
    <form method="POST" action="<?php echo e($record ? route('authority.admin.businesses.subscriptions.payment-methods.update',['record'=>$record->id]) : route('authority.admin.businesses.subscriptions.payment-methods.store')); ?>" data-subscription-submit id="authority-payment-method-form">
        <?php echo csrf_field(); ?> <?php if($record): ?><?php echo method_field('PUT'); ?><?php endif; ?>
        <section class="su-card">
            <h2><?php echo e(t('Method details','পদ্ধতির তথ্য')); ?></h2>
            <div class="su-grid">
                <label class="su-field"><span><?php echo e(t('Name (English)','নাম (ইংরেজি)')); ?> *</span><input class="su-input" name="name" maxlength="150" value="<?php echo e(old('name',$record?->name)); ?>" required></label>
                <label class="su-field"><span><?php echo e(t('Name (Bangla)','নাম (বাংলা)')); ?></span><input class="su-input" name="name_bn" maxlength="150" value="<?php echo e(old('name_bn',$record?->name_bn)); ?>"></label>
                <label class="su-field"><span><?php echo e(t('Payment type','পেমেন্টের ধরন')); ?> *</span><select class="su-input" name="type" id="authority-method-type" required><option value="manual" <?php if(old('type',$record?->type??'manual')==='manual'): echo 'selected'; endif; ?>><?php echo e(t('Manual (bank / mobile payment)','ম্যানুয়াল (ব্যাংক / মোবাইল পেমেন্ট)')); ?></option><option value="sslcommerz" <?php if(old('type',$record?->type)==='sslcommerz'): echo 'selected'; endif; ?>>SSLCommerz</option></select></label>
                <label class="su-field"><span><?php echo e(t('Currency','মুদ্রা')); ?> *</span><input class="su-input" name="currency" id="authority-method-currency" maxlength="3" minlength="3" value="<?php echo e(old('currency',$record?->currency??'BDT')); ?>" required style="text-transform:uppercase"><small class="su-help"><?php echo e(t('Use the same currency as the subscription plan. SSLCommerz payments use BDT.','সাবস্ক্রিপশন প্ল্যানের একই মুদ্রা ব্যবহার করুন। SSLCommerz পেমেন্টে BDT ব্যবহার হয়।')); ?></small></label>
            </div>
            <label class="su-field"><span><?php echo e(t('Payment instructions','পেমেন্টের নির্দেশনা')); ?></span><textarea class="su-input" name="instructions" rows="3" maxlength="2000"><?php echo e(old('instructions',$record?->instructions)); ?></textarea><small class="su-help"><?php echo e(t('Businesses see these instructions during checkout.','Checkout-এর সময় ব্যবসাগুলো এই নির্দেশনা দেখতে পাবে।')); ?></small></label>
            <label class="su-field"><span><?php echo e(t('Status','অবস্থা')); ?></span><select class="su-input" name="is_active"><option value="1" <?php if((int)old('is_active',(int)($record?->is_active??true))===1): echo 'selected'; endif; ?>><?php echo e(t('Active','সক্রিয়')); ?></option><option value="0" <?php if((int)old('is_active',(int)($record?->is_active??true))===0): echo 'selected'; endif; ?>><?php echo e(t('Inactive','নিষ্ক্রিয়')); ?></option></select></label>
        </section>
        <fieldset class="su-card" data-method-section="manual" style="min-width:0">
            <h2><?php echo e(t('Receiving account','গ্রহণের অ্যাকাউন্ট')); ?></h2><div class="su-grid">
                <label class="su-field"><span><?php echo e(t('Account name','অ্যাকাউন্টের নাম')); ?></span><input class="su-input" name="account_name" maxlength="150" value="<?php echo e(old('account_name',$record?->account_name)); ?>"></label>
                <label class="su-field"><span><?php echo e(t('Account / mobile number','অ্যাকাউন্ট / মোবাইল নম্বর')); ?> *</span><input class="su-input" name="account_number" maxlength="150" value="<?php echo e(old('account_number',$record?->account_number)); ?>" required></label>
            </div><p class="su-subtle"><?php echo e(t('Businesses submit their transaction reference. An authorized staff member verifies the payment before the plan activates.','ব্যবসা ট্রানজেকশন রেফারেন্স জমা দেবে। অনুমতিপ্রাপ্ত কর্মকর্তা পেমেন্ট যাচাই করার পর প্ল্যান সক্রিয় হবে।')); ?></p>
        </fieldset>
        <fieldset class="su-card" data-method-section="sslcommerz" style="min-width:0" hidden disabled>
            <h2>SSLCommerz</h2>
            <?php if($hasCredentials): ?><div class="su-note"><?php echo e(t('Gateway credentials are saved. Leave both fields blank to keep them, or enter new credentials to replace them.','গেটওয়ের পরিচয়তথ্য সংরক্ষিত আছে। আগেরগুলো রাখতে দুটো ঘর ফাঁকা রাখুন, অথবা বদলানোর জন্য নতুন তথ্য দিন।')); ?></div><?php endif; ?>
            <div class="su-grid">
                <label class="su-field"><span><?php echo e(t('Store ID','স্টোর আইডি')); ?><?php if (! ($hasCredentials)): ?> *<?php endif; ?></span><input class="su-input" name="store_id" maxlength="200" value="" autocomplete="off" data-method-credential></label>
                <label class="su-field"><span><?php echo e(t('Store password','স্টোর পাসওয়ার্ড')); ?><?php if (! ($hasCredentials)): ?> *<?php endif; ?></span><input class="su-input" type="password" name="store_password" maxlength="255" value="" autocomplete="new-password" data-method-credential></label>
            </div>
            <input type="hidden" name="sandbox" value="0"><label class="su-check"><input type="checkbox" name="sandbox" value="1" <?php if(old('sandbox',$sandbox??true)): echo 'checked'; endif; ?>> <?php echo e(t('Sandbox mode (test payments)','Sandbox mode (পরীক্ষামূলক পেমেন্ট)')); ?></label>
            <p class="su-subtle"><?php echo e(t('Use sandbox credentials for testing. Turn off sandbox only when the authority’s live SSLCommerz account is ready.','পরীক্ষার জন্য sandbox-এর পরিচয়তথ্য ব্যবহার করুন। অথরিটির live SSLCommerz অ্যাকাউন্ট প্রস্তুত হলে sandbox বন্ধ করুন।')); ?></p>
            <p class="su-subtle"><?php echo e(t('Sandbox methods are hidden from business checkout in production and cannot activate production subscriptions.','লাইভ সিস্টেমে ব্যবসার চেকআউটে sandbox পদ্ধতি দেখানো হবে না এবং এর পেমেন্টে লাইভ সাবস্ক্রিপশন সক্রিয় হবে না।')); ?></p>
        </fieldset>
        <div class="su-actions"><button class="su-button" type="submit"><?php echo e(t('Save payment method','পেমেন্ট পদ্ধতি সংরক্ষণ')); ?></button><a class="su-button secondary" href="<?php echo e(route('authority.admin.businesses.subscriptions.payment-methods.index')); ?>"><?php echo e(t('Cancel','বাতিল')); ?></a></div>
    </form>
</div>
<?php $__env->stopSection(); ?>
<?php $__env->startPush('scripts'); ?>
<?php echo $__env->make('portals.partials.subscription-billing-script', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<script>
(()=>{const form=document.getElementById('authority-payment-method-form'),type=document.getElementById('authority-method-type'),currency=document.getElementById('authority-method-currency');if(!form||!type)return;const saved=<?php echo json_encode((bool)$hasCredentials, 15, 512) ?>;function update(){form.querySelectorAll('[data-method-section]').forEach(section=>{section.hidden=section.dataset.methodSection!==type.value;section.disabled=section.hidden;});form.querySelectorAll('[data-method-credential]').forEach(input=>{input.required=type.value==='sslcommerz'&&!saved;});currency.readOnly=type.value==='sslcommerz';if(currency.readOnly)currency.value='BDT';}type.addEventListener('change',update);update();})();
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('authority.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\authority\admin\businesses\subscriptions\payment-methods\form.blade.php ENDPATH**/ ?>