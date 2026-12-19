<dialog class="su-dialog" id="subscription-checkout" aria-labelledby="subscription-checkout-title">
    <div class="su-dialog-head"><h2 id="subscription-checkout-title"><?php echo e(t('Review your subscription','সাবস্ক্রিপশনের তথ্য যাচাই করুন')); ?></h2><button type="button" class="su-dialog-close" data-subscription-close aria-label="<?php echo e(t('Close','বন্ধ করুন')); ?>">×</button></div>
    <form method="POST" action="<?php echo e(route('business.admin.settings.subscription.checkout')); ?>" enctype="multipart/form-data" data-subscription-submit id="subscription-checkout-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="plan_id" value="<?php echo e(old('plan_id')); ?>" id="subscription-plan-id">
        <input type="hidden" name="request_key" value="<?php echo e(old('request_key',(string)\Illuminate\Support\Str::uuid())); ?>">
        <div class="su-dialog-body">
            <div><span class="su-label"><?php echo e(t('Selected plan','নির্বাচিত প্ল্যান')); ?></span><div class="su-plan-name" data-selected-plan-name></div><p class="su-subtle" data-selected-plan-term></p></div>
            <div class="su-summary-total"><span><?php echo e(t('Total payable','মোট পরিশোধযোগ্য')); ?></span><strong data-selected-plan-total></strong></div>
            <?php if($errors->any() && old('plan_id')): ?><div class="su-error" role="alert"><?php echo e($errors->first()); ?></div><?php endif; ?>
            <fieldset data-subscription-paid style="border:0;padding:0;margin:0;min-width:0">
                <label class="su-field" for="subscription-method"><span><?php echo e(t('Payment method','পেমেন্ট পদ্ধতি')); ?> *</span>
                    <select class="su-input" id="subscription-method" name="payment_method_id" required>
                        <option value=""><?php echo e(t('Choose a payment method','পেমেন্ট পদ্ধতি নির্বাচন করুন')); ?></option>
                        <?php $__currentLoopData = $methods; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $method): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($method->id); ?>" data-kind="<?php echo e($method->type); ?>" data-currency="<?php echo e($method->currency); ?>" <?php if((int)old('payment_method_id')===(int)$method->id): echo 'selected'; endif; ?>><?php echo e(t($method->name,$method->name_bn)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <small class="su-help"><?php echo e(t('The payment goes to the platform account shown below.','নিচে দেখানো প্ল্যাটফর্মের অ্যাকাউন্টে পেমেন্ট যাবে।')); ?></small>
                </label>
                <p class="su-note warning" data-subscription-no-method hidden><?php echo e(t('No payment method is available for this plan’s currency. Please contact the platform administrator.','এই প্ল্যানের মুদ্রার জন্য কোনো পেমেন্ট পদ্ধতি নেই। প্ল্যাটফর্ম অ্যাডমিনের সাথে যোগাযোগ করুন।')); ?></p>
                <?php $__currentLoopData = $methods; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $method): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><div class="su-method-info" data-subscription-method-info="<?php echo e($method->id); ?>" hidden>
                    <strong><?php echo e(t($method->name,$method->name_bn)); ?></strong>
                    <?php if($method->type==='manual'): ?>
                        <?php if($method->account_name): ?><p><span class="su-subtle"><?php echo e(t('Account name','অ্যাকাউন্টের নাম')); ?>:</span> <?php echo e($method->account_name); ?></p><?php endif; ?>
                        <?php if($method->account_number): ?><p><span class="su-subtle"><?php echo e(t('Account / mobile number','অ্যাকাউন্ট / মোবাইল নম্বর')); ?>:</span> <strong><?php echo e($method->account_number); ?></strong></p><?php endif; ?>
                    <?php else: ?><p><?php echo e(t('Continue to SSLCommerz to complete your payment.','পেমেন্ট সম্পন্ন করতে SSLCommerz-এ এগিয়ে যান।')); ?></p><?php endif; ?>
                    <?php if($method->instructions): ?><p class="su-pre"><?php echo e($method->instructions); ?></p><?php endif; ?>
                </div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <fieldset data-subscription-contact style="border:0;padding:0;margin:0;min-width:0" hidden disabled>
                    <div class="su-grid">
                        <label class="su-field"><span><?php echo e(t('Payer name','পেমেন্টকারীর নাম')); ?> *</span><input class="su-input" name="payer_name" maxlength="150" value="<?php echo e(old('payer_name',$business->name)); ?>" required autocomplete="name"></label>
                        <label class="su-field"><span><?php echo e(t('Email','ইমেইল')); ?> *</span><input class="su-input" type="email" name="payer_email" maxlength="254" value="<?php echo e(old('payer_email',$user->email)); ?>" required autocomplete="email"></label>
                        <label class="su-field"><span><?php echo e(t('Phone','ফোন')); ?> *</span><input class="su-input" type="tel" name="payer_phone" maxlength="20" value="<?php echo e(old('payer_phone',$business->phone)); ?>" required autocomplete="tel"></label>
                        <label class="su-field"><span><?php echo e(t('City','শহর')); ?> *</span><input class="su-input" name="payer_city" maxlength="100" value="<?php echo e(old('payer_city',$business->city??'')); ?>" required autocomplete="address-level2"></label>
                        <label class="su-field"><span><?php echo e(t('Country','দেশ')); ?> *</span><input class="su-input" name="payer_country" maxlength="100" value="<?php echo e(old('payer_country','Bangladesh')); ?>" required autocomplete="country-name"></label>
                        <label class="su-field"><span><?php echo e(t('Address (optional)','ঠিকানা (ঐচ্ছিক)')); ?></span><input class="su-input" name="payer_address" maxlength="255" value="<?php echo e(old('payer_address',$business->address)); ?>" autocomplete="street-address"></label>
                    </div>
                </fieldset>
                <fieldset data-subscription-manual style="border:0;padding:0;margin:0;min-width:0" hidden disabled>
                    <label class="su-field"><span><?php echo e(t('Transaction / deposit reference','ট্রানজেকশন / জমার রেফারেন্স')); ?> *</span><input class="su-input" name="payment_reference" maxlength="150" value="<?php echo e(old('payment_reference')); ?>" required><small class="su-help"><?php echo e(t('Enter the reference from your completed transfer.','সম্পন্ন করা পেমেন্টের রেফারেন্স লিখুন।')); ?></small></label>
                    <label class="su-field"><span><?php echo e(t('Payment proof (optional)','পেমেন্টের প্রমাণ (ঐচ্ছিক)')); ?></span><input class="su-input" type="file" name="proof" accept="image/jpeg,image/png,image/webp,application/pdf" data-subscription-proof="subscription-proof-preview"><small class="su-help"><?php echo e(t('JPG, PNG, WebP or PDF, up to 5 MB.','JPG, PNG, WebP বা PDF, সর্বোচ্চ ৫ MB।')); ?></small><img class="su-proof-preview" id="subscription-proof-preview" alt="<?php echo e(t('Selected payment proof','নির্বাচিত পেমেন্টের প্রমাণ')); ?>" hidden></label>
                    <div class="su-note"><?php echo e(t('Your payment will be reviewed by the platform. The plan activates after verification.','প্ল্যাটফর্ম আপনার পেমেন্ট যাচাই করবে। যাচাইয়ের পর প্ল্যান সক্রিয় হবে।')); ?></div>
                </fieldset>
            </fieldset>
            <label class="su-field"><span><?php echo e(t('Note (optional)','নোট (ঐচ্ছিক)')); ?></span><textarea class="su-input" name="payer_note" rows="2" maxlength="1000"><?php echo e(old('payer_note')); ?></textarea></label>
            <p class="su-subtle" data-subscription-period-note></p>
            <p class="su-subtle"><?php echo e(t('This is a one-time payment. Renewals are purchased separately.','এটি একবারের পেমেন্ট। পরবর্তী নবায়নের জন্য আলাদা পেমেন্ট করতে হবে।')); ?></p>
        </div>
        <div class="su-dialog-footer"><button type="button" class="su-button secondary" data-subscription-close><?php echo e(t('Back','ফিরুন')); ?></button><button type="submit" class="su-button" data-subscription-checkout-submit><?php echo e(t('Continue','এগিয়ে যান')); ?></button></div>
    </form>
</dialog>
<script>
(()=>{
 const dialog=document.getElementById('subscription-checkout'),form=document.getElementById('subscription-checkout-form');
 if(!dialog||!form)return;
 const method=document.getElementById('subscription-method'),paid=form.querySelector('[data-subscription-paid]'),manual=form.querySelector('[data-subscription-manual]'),contact=form.querySelector('[data-subscription-contact]'),submit=form.querySelector('[data-subscription-checkout-submit]');
 const labels={free:<?php echo json_encode(t('Activate plan', 'প্ল্যান সক্রিয় করুন'), 512) ?>,gateway:<?php echo json_encode(t('Continue to payment', 'পেমেন্টে এগিয়ে যান'), 512) ?>,manual:<?php echo json_encode(t('Submit for verification', 'যাচাইয়ের জন্য জমা দিন'), 512) ?>,continue:<?php echo json_encode(t('Continue', 'এগিয়ে যান'), 512) ?>,term:<?php echo json_encode(t('Billing period', 'বিলিং সময়কাল'), 512) ?>,renew:<?php echo json_encode(t('Once verified, this renewal extends your current subscription end date.', 'যাচাই হলে এই নবায়ন আপনার বর্তমান সাবস্ক্রিপশনের মেয়াদ বাড়াবে।')) ?>,change:<?php echo json_encode(t('After verification, a different plan starts immediately and replaces your current plan. Unused time is not credited.', 'যাচাইয়ের পর অন্য প্ল্যান সঙ্গে সঙ্গে শুরু হবে এবং বর্তমান প্ল্যান বদলে যাবে। অব্যবহৃত সময়ের জন্য ক্রেডিট দেওয়া হয় না।')) ?>,start:<?php echo json_encode(t('Your plan starts when the payment is verified.', 'পেমেন্ট যাচাই হলে আপনার প্ল্যান শুরু হবে।'), 512) ?>};
 let trigger=null;
 function updateMethod(){
  const selected=method.selectedOptions[0],kind=selected?.dataset.kind;
  manual.hidden=paid.disabled||kind!=='manual';manual.disabled=manual.hidden;
  contact.hidden=paid.disabled||kind!=='sslcommerz';contact.disabled=contact.hidden;
  dialog.querySelectorAll('[data-subscription-method-info]').forEach(info=>{info.hidden=paid.disabled||info.dataset.subscriptionMethodInfo!==method.value;});
  submit.textContent=paid.disabled?labels.free:(kind==='manual'?labels.manual:(kind==='sslcommerz'?labels.gateway:labels.continue));
 }
 function openPlan(button){
  trigger=button;form.querySelector('[name="plan_id"]').value=button.dataset.subscriptionPlan;
  const price=Number(button.dataset.planPrice)||0,currency=(button.dataset.planCurrency||'').toUpperCase();
  dialog.querySelector('[data-selected-plan-name]').textContent=button.dataset.planName;
  dialog.querySelector('[data-selected-plan-term]').textContent=labels.term+': '+button.dataset.planTerm.trim();
  dialog.querySelector('[data-selected-plan-total]').textContent=currency+' '+price.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
  dialog.querySelector('[data-subscription-period-note]').textContent=button.dataset.planCurrent==='1'?labels.renew:(<?php echo json_encode((bool)$currentSubscription, 15, 512) ?>?labels.change:labels.start);
  paid.disabled=price<=0;paid.hidden=paid.disabled;
  [...method.options].forEach(option=>{if(!option.value)return;option.hidden=(option.dataset.currency||'').toUpperCase()!==currency;option.disabled=option.hidden;});
  if(method.selectedOptions[0]?.disabled)method.value='';
  const eligible=[...method.options].filter(option=>option.value&&!option.disabled);
  if(!method.value&&eligible.length===1)method.value=eligible[0].value;
  form.querySelector('[data-subscription-no-method]').hidden=paid.disabled||eligible.length>0;
  submit.disabled=!paid.disabled&&eligible.length===0;
  updateMethod();
  if(!dialog.open)dialog.showModal();
  method.dispatchEvent(new Event('change',{bubbles:true}));
 }
 document.querySelectorAll('[data-subscription-plan]').forEach(button=>button.addEventListener('click',()=>openPlan(button)));
 dialog.querySelectorAll('[data-subscription-close]').forEach(button=>button.addEventListener('click',()=>dialog.close()));
 dialog.addEventListener('click',event=>{if(event.target!==dialog)return;const r=dialog.getBoundingClientRect();if(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom)dialog.close();});
 dialog.addEventListener('close',()=>{if(trigger?.isConnected)trigger.focus();});
 method.addEventListener('change',updateMethod);
 const previous=<?php echo json_encode((string)old('plan_id', ''), 512) ?>;
 if(previous){const button=[...document.querySelectorAll('[data-subscription-plan]')].find(element=>element.dataset.subscriptionPlan===previous);if(button&&!button.disabled)openPlan(button);}
})();
</script>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\settings\subscription\partials\checkout-dialog.blade.php ENDPATH**/ ?>