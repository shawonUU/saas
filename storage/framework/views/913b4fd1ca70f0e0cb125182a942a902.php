<?php $__env->startSection('title',$order->order_no); ?>
<?php $__env->startSection('account_heading',t('Order details','অর্ডারের বিবরণ')); ?>
<?php $__env->startSection('account_content'); ?>
<?php
    $customerState=\App\Services\Public\Business\Public\Ecommerce\Account\Orders\OrderProgress::state($order);
    $returnForm=old('form_context')==='return';
    $cancelForm=old('form_context')==='cancel';
?>
<div class="ec-card">
    <div class="ec-row">
        <div><a class="ec-muted" href="<?php echo e(route('business.customer.orders')); ?>">← <?php echo e(t('My orders','আমার অর্ডার')); ?></a><h2><?php echo e($order->order_no); ?></h2><p><?php echo e($order->created_at?->format('d M Y, h:i A')); ?></p></div>
        <?php echo $__env->make('public.business.public.ecommerce.account.status',['status'=>$customerState], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        <a class="ec-btn" href="<?php echo e(route('business.customer.orders.receipt',['order'=>$order->id])); ?>"><?php echo e(t('Print summary','বিবরণ প্রিন্ট')); ?></a>
    </div>
    <h2 style="margin-top:16px"><?php echo e(t('Delivery tracking','ডেলিভারি ট্র্যাকিং')); ?></h2>
    <?php if(!in_array($customerState,['cancelled','rejected'],true)): ?>
        <ol class="ec-timeline" aria-label="<?php echo e(t('Order progress','অর্ডারের অগ্রগতি')); ?>">
            <?php $__currentLoopData = $timeline; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $step): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li class="ec-step <?php echo e($step['done']?'done':''); ?>"><?php echo e($step['label']); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </ol>
    <?php endif; ?>
    <?php if($customerState==='received'): ?>
        <p><?php echo e(t('Your order has been received and is awaiting store confirmation.','আপনার অর্ডার গ্রহণ করা হয়েছে। স্টোরের নিশ্চিতকরণের অপেক্ষায় আছে।')); ?></p>
    <?php elseif(in_array($customerState,['cancelled','rejected'],true)): ?>
        <p><?php echo e(t('This order will not be delivered. Contact the store if you need help.','এই অর্ডারের ডেলিভারি হবে না। সহায়তার জন্য স্টোরের সঙ্গে যোগাযোগ করুন।')); ?></p>
    <?php elseif($order->delivery_status==='failed'): ?>
        <div class="ec-alert"><strong><?php echo e(t('Delivery attempt was unsuccessful','ডেলিভারির চেষ্টা সফল হয়নি')); ?></strong><p><?php echo e($order->delivery_failure_reason ?: t('The store will arrange the next step with you.','পরবর্তী পদক্ষেপের জন্য স্টোর আপনার সঙ্গে যোগাযোগ করবে।')); ?></p></div>
    <?php elseif($order->delivery_status==='returned'): ?>
        <div class="ec-alert"><strong><?php echo e(t('Parcel returned to the store','পার্সেল স্টোরে ফেরত এসেছে')); ?></strong><p><?php echo e(t('The store will review the parcel and any credit or refund. A delivery return does not mean a refund has been paid.','স্টোর পার্সেল এবং প্রযোজ্য টাকা ফেরতের বিষয়টি পর্যালোচনা করবে। পার্সেল ফেরত আসা মানেই টাকা ফেরত দেওয়া হয়েছে এমন নয়।')); ?></p></div>
    <?php endif; ?>
    <?php if($order->tracking_number): ?><p style="margin-top:12px"><?php echo e(t('Tracking number','ট্র্যাকিং নম্বর')); ?>: <strong><?php echo e($order->tracking_number); ?></strong></p><?php endif; ?>
    <?php if($order->delivery_method==='own_rider' && $order->rider_name && $order->delivery_status==='shipped'): ?>
        <p><?php echo e(t('Delivery rider','ডেলিভারি রাইডার')); ?>: <?php echo e($order->rider_name); ?> <?php if($order->rider_phone): ?> · <?php echo e($order->rider_phone); ?> <?php endif; ?></p>
    <?php elseif($order->courier_name): ?><p><?php echo e(t('Courier','কুরিয়ার')); ?>: <?php echo e($order->courier_name); ?></p><?php endif; ?>
    <?php if($order->dispatched_at): ?><p class="ec-muted"><?php echo e(t('Dispatched','পাঠানো হয়েছে')); ?>: <?php echo e($order->dispatched_at->format('d M Y, h:i A')); ?></p><?php endif; ?>
    <?php if($order->delivered_at): ?><p class="ec-muted"><?php echo e(t('Delivered','ডেলিভারি হয়েছে')); ?>: <?php echo e($order->delivered_at->format('d M Y, h:i A')); ?></p><?php endif; ?>
</div>

<div class="ec-card">
    <h2><?php echo e(t('Products and payment','পণ্য ও পেমেন্ট')); ?></h2>
    <div class="ec-table"><table><thead><tr><th><?php echo e(t('Product','পণ্য')); ?></th><th><?php echo e(t('Quantity','পরিমাণ')); ?></th><th><?php echo e(t('Returned','ফেরত')); ?></th><th><?php echo e(t('Total','মোট')); ?></th></tr></thead><tbody>
        <?php $__currentLoopData = $order->items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><tr><td><?php echo e($item->name); ?></td><td><?php echo e($item->quantity+0); ?></td><td><?php echo e($item->returned_quantity+0); ?></td><td>৳<?php echo e(number_format($item->line_total,2)); ?></td></tr><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </tbody></table></div>
    <?php $__currentLoopData = ['subtotal'=>['Subtotal','উপমোট'],'discount'=>['Discount','ছাড়'],'shipping'=>['Delivery charge','ডেলিভারি চার্জ'],'tax'=>['Tax','কর'],'total'=>['Order total','অর্ডারের মোট'],'paid'=>['Payment received','প্রাপ্ত পেমেন্ট'],'credited'=>['Return credit','রিটার্ন সমন্বয়']]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key=>$label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <div class="ec-row"><span><?php echo e(t(...$label)); ?></span><strong>৳<?php echo e(number_format($order->$key,2)); ?></strong></div>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <div class="ec-row"><span><?php echo e(t('Amount due','বকেয়া')); ?></span><strong>৳<?php echo e(number_format(max(0,$order->total-$order->paid-$order->credited),2)); ?></strong></div>
    <?php if($credits->isNotEmpty()): ?>
        <div class="ec-row"><span><?php echo e(t('Refund paid','ফেরত দেওয়া টাকা')); ?></span><strong>৳<?php echo e(number_format($refunded,2)); ?></strong></div>
        <?php if($refundDue>0): ?><div class="ec-row"><span><?php echo e(t('Refund remaining','ফেরতযোগ্য অবশিষ্ট টাকা')); ?></span><strong>৳<?php echo e(number_format($refundDue,2)); ?></strong></div><?php endif; ?>
        <?php if($refundPending>0): ?><p class="ec-muted"><?php echo e(t('Refund awaiting approval','রিফান্ড অনুমোদনের অপেক্ষায়')); ?>: ৳<?php echo e(number_format($refundPending,2)); ?></p><?php endif; ?>
        <p class="ec-muted"><?php echo e(t('Return credit adjusts your order balance. A cash refund is shown separately after payment is processed.','রিটার্ন সমন্বয় অর্ডারের বকেয়া কমায়। টাকা ফেরতের পেমেন্ট সম্পন্ন হলে তা আলাদাভাবে দেখানো হয়।')); ?></p>
    <?php endif; ?>
</div>

<div class="ec-card"><h2><?php echo e(t('Delivery address','ডেলিভারির ঠিকানা')); ?></h2><p><?php echo e($order->customer_name); ?> · <?php echo e($order->customer_phone); ?></p><p style="white-space:pre-line"><?php echo e($order->customer_address); ?></p></div>

<?php if($canReturn && array_sum($returnable)>0): ?>
<div class="ec-card" id="request-return">
    <h2><?php echo e(t('Request a return','রিটার্ন অনুরোধ করুন')); ?></h2>
    <p><?php echo e(t('Select an item and quantity. The available quantity excludes requests already under review.','পণ্য ও পরিমাণ নির্বাচন করুন। পর্যালোচনাধীন আবেদনের পরিমাণ অবশিষ্ট পরিমাণ থেকে বাদ দেওয়া আছে।')); ?></p>
    <form class="ec-form" method="post" action="<?php echo e(route('business.customer.orders.return',['order'=>$order->id])); ?>" data-ec-submit-once>
        <?php echo csrf_field(); ?><input type="hidden" name="form_context" value="return">
        <label><?php echo e(t('Product','পণ্য')); ?><select name="order_item_id" id="ec-return-item" required>
            <?php $__currentLoopData = $order->items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(($returnable[$item->id]??0)>0): ?><option value="<?php echo e($item->id); ?>" data-available="<?php echo e($returnable[$item->id]); ?>" <?php if($returnForm && (int)old('order_item_id')===(int)$item->id): echo 'selected'; endif; ?>><?php echo e($item->name); ?> · <?php echo e(t('Available','অবশিষ্ট')); ?> <?php echo e($returnable[$item->id]+0); ?></option><?php endif; ?> <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select></label>
        <label><?php echo e(t('Quantity','পরিমাণ')); ?><input name="quantity" id="ec-return-quantity" type="number" min="0.001" step="0.001" value="<?php echo e($returnForm?old('quantity',1):1); ?>" required></label>
        <label><?php echo e(t('Reason','কারণ')); ?><textarea name="reason" maxlength="255" required rows="3"><?php echo e($returnForm?old('reason'):''); ?></textarea></label>
        <button class="ec-btn" type="submit"><?php echo e(t('Submit return request','রিটার্ন অনুরোধ পাঠান')); ?></button>
    </form>
</div>
<?php endif; ?>

<?php if($requests->isNotEmpty()): ?><div class="ec-card"><h2><?php echo e(t('Return requests','রিটার্ন অনুরোধ')); ?></h2><?php echo $__env->make('public.business.public.ecommerce.account.return-list', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></div><?php endif; ?>

<?php if($cancellations->isNotEmpty() || $canCancel): ?>
<div class="ec-card">
    <h2><?php echo e(t('Cancellation','বাতিলের অনুরোধ')); ?></h2>
    <?php $__currentLoopData = $cancellations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cancellation): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><div class="ec-row"><div><p><?php echo e($cancellation->reason); ?></p><?php if($cancellation->admin_note): ?><p class="ec-muted"><?php echo e($cancellation->admin_note); ?></p><?php endif; ?></div><?php echo $__env->make('public.business.public.ecommerce.account.status',['status'=>$cancellation->status], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <?php if($canCancel && !$cancellations->contains('status','pending')): ?>
        <p><?php echo e(t('Send a cancellation request before preparation or dispatch begins. The store must approve the cancellation.','প্রস্তুতি বা ডেলিভারি শুরু হওয়ার আগে বাতিলের অনুরোধ পাঠান। স্টোরের অনুমোদন প্রয়োজন।')); ?></p>
        <form class="ec-form" method="post" action="<?php echo e(route('business.customer.orders.cancel-request',['order'=>$order->id])); ?>" data-ec-submit-once>
            <?php echo csrf_field(); ?><input type="hidden" name="form_context" value="cancel">
            <label><?php echo e(t('Reason','কারণ')); ?><textarea name="reason" rows="2" required maxlength="255"><?php echo e($cancelForm?old('reason'):''); ?></textarea></label>
            <button class="ec-btn" type="submit"><?php echo e(t('Request cancellation','বাতিলের অনুরোধ করুন')); ?></button>
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if($shipments->isNotEmpty()): ?>
<details class="ec-card"><summary><?php echo e(t('Courier updates','কুরিয়ার আপডেট')); ?></summary>
    <?php $__currentLoopData = $shipments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $shipment): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><div class="ec-row"><div><strong><?php echo e(ucfirst($shipment->provider)); ?></strong> · <?php echo e($shipment->consignment_id ?: '—'); ?><p class="ec-muted"><?php echo e($shipment->updated_at?->format('d M Y, h:i A')); ?></p></div><span class="ec-tag"><?php echo e(str_replace('_',' ',$shipment->status)); ?></span></div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <p class="ec-muted"><?php echo e(t('Last saved courier update. Delivery and payment confirmation are shown above.','কুরিয়ারের সর্বশেষ সংরক্ষিত আপডেট। ডেলিভারি ও পেমেন্ট নিশ্চিতকরণ উপরে দেখানো হয়েছে।')); ?></p>
</details>
<?php endif; ?>
<div class="ec-card"><div class="ec-row"><h2><?php echo e(t('Shop again','আবার কেনাকাটা')); ?></h2><a class="ec-btn" href="<?php echo e(route('business.customer.orders.buy-again',['order'=>$order->id])); ?>"><?php echo e(t('Buy again','আবার কিনুন')); ?></a></div></div>
<?php $__env->stopSection(); ?>
<?php $__env->startPush('scripts'); ?>
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const item=document.getElementById('ec-return-item'),qty=document.getElementById('ec-return-quantity');
    const update=(changed=false)=>{if(!item||!qty)return;const available=Number(item.selectedOptions[0]?.dataset.available||0);qty.max=String(available);if((changed||!<?php echo json_encode($returnForm, 15, 512) ?>)&&Number(qty.value)>available)qty.value=String(Math.min(1,available));};
    item?.addEventListener('change',()=>update(true));update();
    document.querySelectorAll('[data-ec-submit-once]').forEach(form=>form.addEventListener('submit',event=>{
        if(form.dataset.submitting==='1'){event.preventDefault();return;}
        if(!form.checkValidity()||event.defaultPrevented)return;
        form.dataset.submitting='1';form.setAttribute('aria-busy','true');
        setTimeout(()=>form.querySelectorAll('button[type="submit"]').forEach(button=>button.disabled=true),0);
    }));
});
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('public.business.public.ecommerce.account.shell', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\public\ecommerce\account\order.blade.php ENDPATH**/ ?>