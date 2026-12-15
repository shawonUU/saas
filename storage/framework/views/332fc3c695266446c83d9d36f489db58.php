<?php $__env->startSection('content'); ?>
<div class="ret-page listui-page">
<?php echo $__env->make('public.business.admin.retail._styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.shared.list-ui.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php echo $__env->make('public.business.admin.sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
 <div class="ret-title cfg-heading">
  <div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button>
  <div class="cfg-eyebrow"><?php echo e(t('Sales','বিক্রয়')); ?> / <?php echo e(t('Orders','অর্ডার')); ?></div>
  <h1><?php echo e(t('Unified Order List','সব অর্ডারের তালিকা')); ?></h1>
  <p><?php echo e(t('Online, Admin, POS and Restaurant in one branch-aware workspace.','অনলাইন, অ্যাডমিন, পস ও রেস্টুরেন্টের সব অর্ডার একটি তালিকায়।')); ?></p></div>
  <?php if($salesPermissions['create'] ?? false): ?><a class="ret-btn" href="<?php echo e(route('business.admin.sales.orders.create')); ?>">+ <?php echo e(t('New order','নতুন অর্ডার')); ?></a><?php endif; ?>
 </div>
 <?php if(session('success')): ?><div class="ret-toast"><?php echo e(session('success')); ?></div><?php endif; ?>
 <?php if($errors->any()): ?><div class="ret-error" role="alert"><?php echo e($errors->first()); ?></div><?php endif; ?>
 <?php
 $originLabels=['admin'=>['Admin','অ্যাডমিন'],'online'=>['Online','অনলাইন'],'pos'=>['Retail POS','রিটেইল পস'],'restaurant'=>['Restaurant POS','রেস্টুরেন্ট পস']];
 $serviceLabels=['dine_in'=>['Dine-in','ডাইন-ইন'],'takeaway'=>['Takeaway','টেকঅ্যাওয়ে'],'delivery'=>['Delivery','ডেলিভারি'],'counter'=>['Counter','কাউন্টার']];
 $kitchenLabels=['not_sent'=>['Not sent','পাঠানো হয়নি'],'draft'=>['Not sent','পাঠানো হয়নি'],'queued'=>['Queued','অপেক্ষমাণ'],'preparing'=>['Preparing','প্রস্তুত হচ্ছে'],'ready'=>['Ready','প্রস্তুত'],'served'=>['Served','পরিবেশিত'],'mixed'=>['In progress','চলমান']];
 $value=fn($key)=>is_scalar(request($key))?(string)request($key):'';
 $selectLabels=[
 'source'=>[['admin','Admin','অ্যাডমিন'],['online','Online','অনলাইন'],['pos','Retail POS','রিটেইল পস'],['restaurant','Restaurant POS','রেস্টুরেন্ট পস']],
 'confirmation'=>[['pending','Unconfirmed','কনফার্ম হয়নি'],['confirmed','Confirmed','কনফার্মড']],
 'payment'=>[['unpaid','Unpaid','অপরিশোধিত'],['partial','Part paid','আংশিক'],['paid','Paid','পরিশোধিত']],
 'service'=>[['dine_in','Dine-in','ডাইন-ইন'],['takeaway','Takeaway','টেকঅ্যাওয়ে'],['delivery','Delivery','ডেলিভারি'],['counter','Counter','কাউন্টার']],
 'kitchen'=>[['not_sent','Not sent','পাঠানো হয়নি'],['queued','Queued','অপেক্ষমাণ'],['preparing','Preparing','প্রস্তুত হচ্ছে'],['ready','Ready','প্রস্তুত'],['served','Served','পরিবেশিত']],
 'delivery'=>[['pending','Pending','অপেক্ষমাণ'],['packed','Packed','প্যাক করা'],['shipped','Shipped','পাঠানো'],['delivered','Delivered','পৌঁছেছে']],
 'approval'=>[['Pending','Pending','অপেক্ষমাণ'],['Approved','Approved','অনুমোদিত'],['Rejected','Rejected','প্রত্যাখ্যাত'],['Cancelled','Cancelled','বাতিল']],
 'posting'=>[['not_posted','Not posted','পোস্ট হয়নি'],['posting','Posting','পোস্ট হচ্ছে'],['posted','Posted','পোস্ট হয়েছে']]
 ];
 ?>
 <style>
 .uo-filters{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0 16px;padding:12px;background:var(--white,#fff);border:1px solid var(--border,#e2e8f0);border-radius:14px}
 .uo-filters select,.uo-filters input{min-width:122px;max-width:170px;flex:1;padding:10px 11px;border:1px solid var(--border,#cbd5e1);border-radius:9px;background:var(--white,#fff);color:var(--text,#132238)}
 .uo-filters input[type=date]{min-width:150px}.uo-chip{display:inline-flex;align-items:center;gap:4px;font-size:11px;padding:4px 8px;border-radius:99px;border:1px solid var(--border,#d2d8e0);color:var(--text,#334155);font-weight:650;white-space:nowrap}
 .uo-chip.good{background:rgba(16,185,129,.11);border-color:rgba(16,185,129,.3)}.uo-chip.wait{background:rgba(245,158,11,.11);border-color:rgba(245,158,11,.3)}.uo-chip.bad{background:rgba(239,68,68,.09);border-color:rgba(239,68,68,.24)}
 .uo-grid{white-space:nowrap}.uo-grid td{vertical-align:middle}.uo-grid .uo-customer{min-width:135px;max-width:230px;white-space:normal}.uo-muted{font-size:11px;opacity:.72;display:block;margin-top:4px}.uo-actions{display:flex;flex-wrap:wrap;gap:5px;align-items:center;min-width:180px}.uo-actions .ret-btn{font-size:11px;padding:6px 8px}.uo-action-status{font-size:11px;opacity:.75}
 .uo-inline{display:inline-flex;align-items:center;gap:4px}.uo-inline select{max-width:118px;padding:6px;border-radius:7px;background:var(--white,#fff);color:var(--text,#111);border:1px solid var(--border,#cbd5e1)}
 .uo-grid thead th{font-size:12px}.uo-grid td{font-size:12px}
 @media(max-width:680px){.uo-filters{padding:10px}.uo-filters select,.uo-filters input{min-width:calc(50% - 8px);max-width:none}.uo-actions{min-width:220px}}
 </style>
 <form class="uo-filters" method="GET" id="uo-filters">
  <?php $__currentLoopData = $selectLabels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field=>$options): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
   <select name="<?php echo e($field); ?>" aria-label="<?php echo e(ucfirst($field)); ?>">
    <option value=""><?php echo e(t(ucfirst($field).' · All',ucfirst($field).' · সব')); ?></option>
    <?php $__currentLoopData = $options; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as [$id,$en,$bn]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($id); ?>" <?php if($value($field)===$id): echo 'selected'; endif; ?>><?php echo e(t($en,$bn)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
   </select>
  <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
  <input aria-label="<?php echo e(t('From date','শুরু তারিখ')); ?>" type="date" name="from" value="<?php echo e($value('from')); ?>">
  <input aria-label="<?php echo e(t('To date','শেষ তারিখ')); ?>" type="date" name="to" value="<?php echo e($value('to')); ?>">
  <button class="ret-btn" type="submit"><?php echo e(t('Apply filters','ফিল্টার')); ?></button>
  <a href="<?php echo e(url()->current()); ?>" class="ret-btn alt"><?php echo e(t('Reset','রিসেট')); ?></a>
 </form>
 <?php
 $columns=['order_no'=>'Order','channel'=>'Source','service_type'=>'Service','customer_name'=>'Customer','total'=>'Total','paid'=>'Paid','status'=>'Status','approval_status'=>'Approval','posting_status'=>'Posting','delivery_status'=>'Delivery','created_at'=>'Date'];
 $uoRestaurantUrl=route('business.admin.sales.restaurant-pos.send',['order'=>'__ORDER__']);
 $uoRestaurantServeUrl=route('business.admin.sales.restaurant-pos.serve',['order'=>'__ORDER__']);
 $uoKitchenError=t('Action failed. Refresh the order.','কাজ হয়নি। অর্ডার রিফ্রেশ করুন।');
 $filterId='uo-cols';$perPage=(int)request('per_page',15);if(!in_array($perPage,[10,15,25,50,100],true))$perPage=15;
 ?>
 <section class="cfg-panel" data-listui-root>
  <form method="GET" id="<?php echo e($filterId); ?>" class="cfg-toolbar cfg-customers-toolbar listui-toolbar" data-listui-form>
   <?php $__currentLoopData = request()->except(['per_page','page','export','f']); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p=>$v): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php if(is_scalar($v)): ?><input type="hidden" name="<?php echo e($p); ?>" value="<?php echo e($v); ?>"><?php endif; ?> <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
   <div class="cfg-toolbar-actions listui-controls">
    <select class="cfg-input cfg-small listui-perpage" name="per_page" aria-label="<?php echo e(t('Rows per page','প্রতি পৃষ্ঠায়')); ?>" onchange="this.form.requestSubmit()"><?php $__currentLoopData = [10,15,25,50,100]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $n): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($n); ?>" <?php if($perPage===$n): echo 'selected'; endif; ?>><?php echo e($n); ?> <?php echo e(t('per page','প্রতি পৃষ্ঠা')); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select>
    <button class="cfg-btn cfg-action-icon cfg-filter-toggle" type="button" data-listui-toggle aria-expanded="true"><span data-listui-toggle-label><?php echo e(t('Hide column filters','কলাম ফিল্টার লুকান')); ?></span></button>
    <a href="<?php echo e(url()->current()); ?>" class="cfg-btn cfg-action-icon" title="<?php echo e(t('Reset','রিসেট')); ?>">↺ <?php echo e(t('Reset','রিসেট')); ?></a>
    <a class="cfg-btn cfg-action-icon cfg-export-excel" data-listui-export="excel" href="<?php echo e(request()->fullUrlWithQuery(['export'=>'excel','page'=>null])); ?>">Excel</a>
    <a class="cfg-btn cfg-action-icon cfg-export-pdf" data-listui-export="pdf" href="<?php echo e(request()->fullUrlWithQuery(['export'=>'pdf','page'=>null])); ?>">PDF</a>
   </div>
  </form>
  <div class="cfg-table-scroll listui-table-scroll">
   <table class="cfg-table uo-grid"><thead><tr>
    <?php $__currentLoopData = $columns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field=>$label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><th><a href="<?php echo e(request()->fullUrlWithQuery(['sort'=>$field,'dir'=>request('sort')===$field&&request('dir')==='asc'?'desc':'asc','page'=>1])); ?>"><?php echo e(t($label,['Order'=>'অর্ডার','Source'=>'উৎস','Service'=>'সার্ভিস','Customer'=>'গ্রাহক','Total'=>'মোট','Paid'=>'পরিশোধিত','Status'=>'অবস্থা','Approval'=>'অনুমোদন','Posting'=>'পোস্টিং','Delivery'=>'ডেলিভারি','Date'=>'তারিখ'][$label])); ?></a></th><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <th><?php echo e(t('Payment','পেমেন্ট')); ?></th><th><?php echo e(t('Kitchen','কিচেন')); ?></th><th><?php echo e(t('Courier','কুরিয়ার')); ?></th><th data-admin-actions><?php echo e(t('Actions','অ্যাকশন')); ?></th>
   </tr><tr class="cfg-filter-row listui-filter-row" data-listui-filter-row>
    <?php $__currentLoopData = $columns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $field=>$label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><th><?php if($field==='approval_status'): ?><?php echo $__env->make('public.business.admin.shared.list-ui.approval-filter',['filterForm'=>$filterId], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php else: ?><input class="cfg-input ret-input" form="<?php echo e($filterId); ?>" name="f[<?php echo e($field); ?>]" value="<?php echo e(is_scalar(request('f.'.$field))?request('f.'.$field):''); ?>" placeholder="<?php echo e(t('Filter','ফিল্টার')); ?>" aria-label="<?php echo e($label); ?>"><?php endif; ?></th> <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <th></th><th></th><th></th><th><button class="cfg-btn cfg-primary" form="<?php echo e($filterId); ?>"><?php echo e(t('Go','যান')); ?></button></th>
   </tr></thead><tbody>
   <?php $__empty_1 = true; $__currentLoopData = $records; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $order): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
    <?php
     $origin=$originLabels[$order->channel]??[$order->channel,$order->channel];
     $service=$order->service_type ?: ($order->channel==='online'?'delivery':($order->channel==='pos'?'counter':null));
     $serviceName=$serviceLabels[$service]??[$service?:'—',$service?:'—'];
     $due=max(0,round((float)$order->total-(float)$order->paid-(float)$order->credited,2));
     $payment=$due<=0&&$order->total>0?'paid':($order->paid>0?'partial':'unpaid');
     $confirm=($order->channel!=='online')?null:($order->status==='confirmed'&&($order->posting_status===null||$order->posting_status==='posted')&&$order->approval_status==='Approved'?'confirmed':'pending');
     $kitchen=$order->channel==='restaurant'?\App\Services\Public\Business\Admin\Sales\Orders\OrderWorkspace::kitchenLabel($kitchenByOrder[$order->id]??[]):null;
     $shipment=$shipments[$order->id]??null;
     $posted=$order->posting_status===null||($order->posting_status==='posted'&&$order->approval_status==='Approved');
    ?>
    <tr data-audit-table="orders" data-audit-id="<?php echo e($order->id); ?>">
     <td><strong><?php echo e($order->order_no); ?></strong><span class="uo-muted">#<?php echo e($order->id); ?></span></td>
     <td><span class="uo-chip"><?php echo e(t(...$origin)); ?></span><?php if($confirm): ?><span class="uo-muted"><?php echo e($confirm==='confirmed'?t('Confirmed','নিশ্চিত'):t('Awaiting confirmation','নিশ্চিত নয়')); ?></span><?php endif; ?></td>
     <td><?php echo e(t(...$serviceName)); ?> <?php if($order->dining_table_id): ?><span class="uo-muted"><?php echo e(t('Table','টেবিল')); ?> #<?php echo e($order->dining_table_id); ?></span><?php endif; ?></td>
     <td class="uo-customer"><?php echo e($order->customer_name?:t('Walk-in','ওয়াক-ইন')); ?><span class="uo-muted"><?php echo e($order->customer_phone); ?></span></td>
     <td>৳<?php echo e(number_format((float)$order->total,2)); ?></td><td>৳<?php echo e(number_format((float)$order->paid,2)); ?></td>
     <td><span class="uo-chip <?php echo e(in_array($order->status,['cancelled','returned'],true)?'bad':($order->status==='confirmed'?'good':'wait')); ?>"><?php echo e($order->status); ?></span></td>
     <td><?php echo $__env->make('portals.partials.approval-status',['approvalRecord'=>$order], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?></td>
     <td><span class="uo-chip <?php echo e($posted?'good':'wait'); ?>"><?php echo e($order->posting_status?:t('Legacy','পুরোনো')); ?></span></td>
     <td><span class="uo-chip <?php echo e($order->delivery_status==='delivered'?'good':'wait'); ?>"><?php echo e($order->delivery_status); ?></span></td>
     <td><?php echo e($order->created_at?->format('d M Y')); ?><span class="uo-muted"><?php echo e($order->created_at?->format('H:i')); ?></span></td>
     <td><span class="uo-chip <?php echo e($payment==='paid'?'good':'wait'); ?>"><?php echo e(t(['paid'=>'Paid','partial'=>'Part paid','unpaid'=>'Unpaid'][$payment],['paid'=>'পরিশোধিত','partial'=>'আংশিক','unpaid'=>'বাকি'][$payment])); ?></span><?php if($due>0): ?><span class="uo-muted">৳<?php echo e(number_format($due,2)); ?> <?php echo e(t('due','বাকি')); ?></span><?php endif; ?></td>
     <td><?php if($kitchen): ?><span class="uo-chip <?php echo e($kitchen==='served'?'good':'wait'); ?>"><?php echo e(t(...($kitchenLabels[$kitchen]??[$kitchen,$kitchen]))); ?></span><?php else: ?><span class="uo-muted">—</span><?php endif; ?></td>
     <td><?php if($shipment): ?><span class="uo-chip"><?php echo e(ucfirst($shipment->provider)); ?></span><span class="uo-muted"><?php echo e($shipment->consignment_id?:$shipment->status); ?></span><?php else: ?><span class="uo-muted">—</span><?php endif; ?></td>
     <td>
      <div class="uo-actions">
       <a class="ret-btn alt" href="<?php echo e(route('business.admin.sales.orders.show',['order'=>$order->id])); ?>"><?php echo e(t('Details','বিস্তারিত')); ?></a>
       <?php if($order->channel==='restaurant' && $canRestaurant): ?><a class="ret-btn alt" href="<?php echo e(route('business.admin.sales.restaurant-pos.index',['order'=>$order->id])); ?>"><?php echo e(t('Open POS','পস খুলুন')); ?></a><?php endif; ?>
       <?php if($order->channel==='restaurant' && $canRestaurant && ($restaurantPermissions['update']??false) && in_array($order->status,['draft','confirmed'],true) && $order->approval_status==='Approved'): ?>
        <?php if($kitchen==='not_sent'): ?><button type="button" class="ret-btn alt" data-kitchen-action="send" data-order="<?php echo e($order->id); ?>" data-version="<?php echo e($order->restaurant_version); ?>"><?php echo e(t('Send KOT','কিচেনে পাঠান')); ?></button><?php endif; ?>
        <?php if($kitchen==='ready'): ?><button type="button" class="ret-btn alt" data-kitchen-action="serve" data-order="<?php echo e($order->id); ?>" data-version="<?php echo e($order->restaurant_version); ?>"><?php echo e(t('Mark served','পরিবেশিত')); ?></button><?php endif; ?>
       <?php endif; ?>
       <?php if($order->channel==='online' && $canOnline && ($onlinePermissions['update']??false) && $confirm==='pending' && in_array($order->status,['draft','confirmed'],true)): ?>
        <form method="POST" action="<?php echo e(route('business.admin.ecommerce.online-orders.online-order-list.submit',['order'=>$order->id])); ?>"><?php echo csrf_field(); ?><button class="ret-btn" type="submit"><?php echo e(t('Submit approval','অনুমোদনে পাঠান')); ?></button></form>
       <?php endif; ?>
       <?php if($order->channel==='online' && $canLogistics && $posted && ($deliveryPermissions['update']??false) && $order->status==='confirmed' && $order->delivery_status!=='delivered'): ?>
        <form method="POST" class="uo-inline" action="<?php echo e(route('business.admin.logistics.delivery.delivery-list.update',['record'=>$order->id])); ?>"><?php echo csrf_field(); ?> <?php echo method_field('PUT'); ?>
         <input type="hidden" name="request_key" value="<?php echo e(\Illuminate\Support\Str::uuid()); ?>">
         <select name="delivery_status" aria-label="<?php echo e(t('Delivery status','ডেলিভারি স্ট্যাটাস')); ?>">
          <?php $__currentLoopData = ['pending','packed','shipped','delivered']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $state): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($state); ?>" <?php if($order->delivery_status===$state): echo 'selected'; endif; ?>><?php echo e(ucfirst($state)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
         </select><button type="submit" class="ret-btn alt"><?php echo e(t('Update','আপডেট')); ?></button>
        </form>
       <?php endif; ?>
       <?php if($order->channel==='restaurant'&&$canRestaurant&&$posted&&$order->status==='confirmed'): ?><a class="ret-btn alt" href="<?php echo e(route('business.admin.sales.restaurant-pos.receipt',['order'=>$order->id])); ?>" target="_self"><?php echo e(t('Bill','বিল')); ?></a><?php endif; ?>
       <?php if($order->channel==='online' && $canLogistics && $posted && !$shipment): ?><a class="ret-btn alt" href="<?php echo e(route('business.admin.logistics.courier.courier-booking.index',['order_id'=>$order->id])); ?>"><?php echo e(t('Courier','কুরিয়ার')); ?></a><?php endif; ?>
      </div>
     </td>
    </tr>
   <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td class="cfg-empty" colspan="15"><?php echo e(t('No orders match your filters.','এই ফিল্টারে কোনো অর্ডার পাওয়া যায়নি।')); ?></td></tr><?php endif; ?>
   </tbody></table>
  </div>
  <?php echo $__env->make('public.business.admin.shared.list-ui.pagination',['paginator'=>$records], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
 </section>
</main></div>
<?php echo $__env->make('public.business.admin.shared.list-ui.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<script>
(function(){
 const sendUrl=<?php echo \Illuminate\Support\Js::from($uoRestaurantUrl)->toHtml() ?>;
 const serveUrl=<?php echo \Illuminate\Support\Js::from($uoRestaurantServeUrl)->toHtml() ?>;
 const csrf=<?php echo \Illuminate\Support\Js::from(csrf_token())->toHtml() ?>;
 document.querySelectorAll('[data-kitchen-action]').forEach(function(button){
  button.addEventListener('click', async function(){
   if(button.disabled)return;button.disabled=true;
   const href=(button.dataset.kitchenAction==='send'?sendUrl:serveUrl).replace('__ORDER__',encodeURIComponent(button.dataset.order));
   try{
    const r=await fetch(href,{method:'POST',credentials:'same-origin',headers:{'X-CSRF-TOKEN':csrf,'Accept':'application/json','Content-Type':'application/json'},body:JSON.stringify({version:Number(button.dataset.version)})});
    const data=await r.json();
    if(!r.ok||!data.success){throw new Error(data.message||data.error||'Unable to update kitchen status.');}
    window.location.reload();
   }catch(error){alert(error.message||<?php echo \Illuminate\Support\Js::from($uoKitchenError)->toHtml() ?>);button.disabled=false;}
  });
 });
})();
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('public.business.admin.layout', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/sales/orders/index.blade.php ENDPATH**/ ?>