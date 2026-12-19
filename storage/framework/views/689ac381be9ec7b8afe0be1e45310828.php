<?php $__env->startSection('content'); ?>
<style>#return-receipt-label[hidden]{display:none!important}</style>
<div class="ret-page">
<?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><h1><?php echo e(t('Receive a sales return','বিক্রয় রিটার্ন গ্রহণ')); ?></h1><p><?php echo e(t('Receive items, issue credit, then refund any eligible paid amount.','পণ্য গ্রহণ করুন, টাকা সমন্বয় করুন এবং প্রযোজ্য পরিশোধিত টাকা ফেরত দিন।')); ?></p></div><a class="ret-btn alt" href="<?php echo e(route('business.admin.sales.returns.index')); ?>"><?php echo e(t('Returns and refunds','রিটার্ন ও রিফান্ড')); ?></a></div>
<?php if($errors->any()): ?><div class="ret-error" role="alert"><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><div><?php echo e($error); ?></div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></div><?php endif; ?>
<?php if($orders->isEmpty()): ?><div class="ret-card"><h2><?php echo e(t('No eligible orders','রিটার্নযোগ্য অর্ডার নেই')); ?></h2><p><?php echo e(t('A delivery order becomes eligible after delivery or when an undelivered parcel has returned to the store. Open an older eligible order from All Orders to start its return.','ডেলিভারি সম্পন্ন হলে বা পার্সেল স্টোরে ফেরত এলে ডেলিভারি অর্ডারের রিটার্ন করা যায়। পুরোনো রিটার্নযোগ্য অর্ডার All Orders থেকে খুলে রিটার্ন শুরু করুন।')); ?></p><a class="ret-btn alt" href="<?php echo e(route('business.admin.sales.orders.index')); ?>"><?php echo e(t('All orders','সব অর্ডার')); ?></a></div><?php else: ?>
<form method="POST" class="ret-card" id="sales-return-form" action="<?php echo e(route('business.admin.sales.returns.store')); ?>">
<?php echo csrf_field(); ?><input type="hidden" name="branch_context_id" value="<?php echo e(request()->attributes->get('current_branch')?->id); ?>"><input type="hidden" name="request_key" value="<?php echo e(old('request_key',(string) \Illuminate\Support\Str::uuid())); ?>">
<div class="ret-grid">
    <div class="ret-field"><label for="ret-return-order"><?php echo e(t('Sales order','বিক্রয় অর্ডার')); ?> *</label><select name="order_id" id="ret-return-order" required class="ret-input"><option value=""><?php echo e(t('Select order','অর্ডার নির্বাচন করুন')); ?></option><?php $__currentLoopData = $orders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $order): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($order->id); ?>" <?php if((int)$selectedOrder===(int)$order->id): echo 'selected'; endif; ?>><?php echo e($order->order_no); ?> · <?php echo e($order->customer_name ?: t('Walk-in customer','সাধারণ ক্রেতা')); ?> · <?php echo e(number_format($order->total,2)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
    <div class="ret-field"><label for="return-reason"><?php echo e(t('Reason','কারণ')); ?></label><input id="return-reason" class="ret-input" name="reason" value="<?php echo e(old('reason')); ?>" maxlength="255" placeholder="<?php echo e(t('Why are these items being returned?','পণ্য ফেরতের কারণ লিখুন')); ?>"></div>
</div>
<p style="margin-top:12px"><?php echo e(t('Only enter quantities being received now. Pending requests are excluded from the available quantity.','এখন যে পরিমাণ গ্রহণ করছেন শুধু সেটি লিখুন। অপেক্ষমাণ আবেদনের পরিমাণ অবশিষ্ট থেকে বাদ দেওয়া আছে।')); ?></p>
<div class="ret-field"><label for="ret-return-scan"><?php echo e(t('Scan barcode / SKU','বারকোড / SKU স্ক্যান করুন')); ?></label><input id="ret-return-scan" class="ret-input" type="search" autocomplete="off"><small id="ret-return-status" role="status" aria-live="polite"></small></div>
<div style="overflow-x:auto;margin:16px 0"><table class="ret-table" style="min-width:580px;width:100%"><thead><tr><th><?php echo e(t('Product','পণ্য')); ?></th><th><?php echo e(t('Available','অবশিষ্ট')); ?></th><th><?php echo e(t('Receive quantity','গ্রহণের পরিমাণ')); ?></th><th><?php echo e(t('Return to sellable stock','বিক্রয়যোগ্য স্টকে যোগ')); ?></th></tr></thead><tbody id="ret-return-items"></tbody></table></div>
<p><small><?php echo e(t('Uncheck sellable stock for damaged or unusable goods. Customer credit is unchanged; those goods are not added to available stock. Delivery charges are not refunded by this return.','ক্ষতিগ্রস্ত বা ব্যবহার অযোগ্য পণ্যে স্টকে যোগ দেওয়ার টিক তুলে দিন। গ্রাহকের সমন্বয়ের টাকা একই থাকবে; পণ্য বিক্রয়যোগ্য স্টকে যোগ হবে না। এই রিটার্নে ডেলিভারি চার্জ ফেরত হয় না।')); ?></small></p>
<label id="return-receipt-label" style="display:flex;align-items:center;gap:9px;margin:18px 0" hidden><input type="checkbox" name="received" id="return-received" value="1" <?php if(old('received')): echo 'checked'; endif; ?>> <?php echo e(t('I have physically received the selected returned goods.','নির্বাচিত ফেরত পণ্য আমি হাতে পেয়েছি।')); ?></label>
<button class="ret-btn" type="submit" id="return-submit"><?php echo e(t('Receive and submit return','গ্রহণ ও রিটার্ন জমা দিন')); ?></button>
</form>
<?php
$orderData=$orders->mapWithKeys(fn($o)=>[$o->id=>[
    'delivery'=>$o->channel==='online'||$o->service_type==='delivery',
    'items'=>$o->items->map(fn($i)=>['id'=>$i->id,'name'=>$i->name,'barcode'=>$i->variant?->barcode,'productBarcode'=>$i->variant?->product?->barcode,'sku'=>$i->variant?->sku,'productSku'=>$i->variant?->product?->sku,'left'=>max(0,round($i->quantity-$i->returned_quantity-($reserved[$i->id]??0),3))])->values()->all(),
]])->all();
?>
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const orderData=<?php echo json_encode($orderData, 15, 512) ?>,oldItems=<?php echo json_encode(old('items', []), 512) ?>,form=document.getElementById('sales-return-form');
    const select=document.getElementById('ret-return-order'),holder=document.getElementById('ret-return-items'),status=document.getElementById('ret-return-status');
    const receipt=document.getElementById('return-received'),receiptLabel=document.getElementById('return-receipt-label'),submit=document.getElementById('return-submit');
    let restore=true;
    const render=()=>{
        holder.replaceChildren();const order=orderData[select.value];let n=0;
        receiptLabel.hidden=!order?.delivery;receipt.required=!!order?.delivery;receipt.disabled=!order?.delivery;
        for(const item of order?.items||[]){
            if(item.left<=0)continue;
            const old=restore?Object.values(oldItems).find(row=>Number(row.order_item_id)===Number(item.id)):null;
            const row=document.createElement('tr');row.dataset.itemId=String(item.id);
            const label=document.createElement('td');label.textContent=item.name+(item.barcode?' · '+item.barcode:'');
            const left=document.createElement('td');left.textContent=String(item.left);
            const amount=document.createElement('td'),id=document.createElement('input'),qty=document.createElement('input');
            id.type='hidden';id.name=`items[${n}][order_item_id]`;id.value=item.id;
            qty.className='ret-input';qty.type='number';qty.min='0';qty.max=String(item.left);qty.step='0.001';qty.value=old?.quantity??0;qty.name=`items[${n}][quantity]`;qty.setAttribute('aria-label',<?php echo json_encode(t('Return quantity', 'ফেরতের পরিমাণ'), 512) ?>+' '+item.name);qty.style.maxWidth='150px';amount.append(id,qty);
            const stock=document.createElement('td'),off=document.createElement('input'),on=document.createElement('input'),stockLabel=document.createElement('label');
            off.type='hidden';off.name=`items[${n}][restock]`;off.value='0';on.type='checkbox';on.name=off.name;on.value='1';on.checked=old?String(old.restock??1)!=='0':true;
            stockLabel.append(off,on,document.createTextNode(' '+<?php echo json_encode(t('Sellable', 'বিক্রয়যোগ্য'), 512) ?>));stock.append(stockLabel);
            row.append(label,left,amount,stock);holder.append(row);n++;
        }
        if(!n){const row=document.createElement('tr'),cell=document.createElement('td');cell.colSpan=4;cell.textContent=select.value?<?php echo json_encode(t('No quantity available. Review pending returns first.', 'অবশিষ্ট পরিমাণ নেই। অপেক্ষমাণ রিটার্ন আগে পর্যালোচনা করুন।'), 512) ?>:<?php echo json_encode(t('Select an order to see its items.', 'পণ্য দেখতে একটি অর্ডার নির্বাচন করুন।'), 512) ?>;row.append(cell);holder.append(row);}
        submit.disabled=!n;restore=false;status.textContent='';
    };
    select.addEventListener('change',render);render();
    const scan=document.getElementById('ret-return-scan');
    scan.addEventListener('keydown',event=>{
        if(event.key!=='Enter')return;event.preventDefault();const term=scan.value.trim().toLowerCase();if(!term)return;
        const matches=(orderData[select.value]?.items||[]).filter(item=>item.left>0&&[item.barcode,item.productBarcode,item.sku,item.productSku].some(value=>String(value??'').toLowerCase()===term));
        if(matches.length!==1){status.textContent=<?php echo json_encode(t('Choose the order and item manually if no unique barcode matches.', 'একটি নির্দিষ্ট বারকোড না মিললে অর্ডার ও পণ্য নিজে নির্বাচন করুন।'), 512) ?>;return;}
        const row=Array.from(holder.children).find(row=>row.dataset.itemId===String(matches[0].id)),qty=row?.querySelector('input[type="number"]');if(!qty)return;
        qty.value=String(Math.min(Number(qty.max),Number(qty.value||0)+1));scan.value='';status.textContent='';qty.focus();
    });
    form.addEventListener('submit',event=>{
        if(form.dataset.submitting==='1'){event.preventDefault();return;}
        if(!Array.from(holder.querySelectorAll('input[type="number"]')).some(input=>Number(input.value)>0)){
            event.preventDefault();status.textContent=<?php echo json_encode(t('Enter a quantity for at least one item.', 'অন্তত একটি পণ্যের পরিমাণ লিখুন।'), 512) ?>;return;
        }
        if(!form.checkValidity())return;
        form.dataset.submitting='1';form.setAttribute('aria-busy','true');setTimeout(()=>submit.disabled=true,0);
    });
});
</script>
<?php endif; ?>
</main></div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\returns\form.blade.php ENDPATH**/ ?>