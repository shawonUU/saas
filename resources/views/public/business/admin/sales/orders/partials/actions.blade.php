@php
 $counts=$kitchenByOrder[$order->id]??[];
 $kitchenState=\App\Services\Public\Business\Admin\Sales\Orders\OrderWorkspace::kitchenLabel($counts);
 $isRestaurant=$order->order_type==='restaurant';
 $isDelivery=$order->service_type==='delivery'||($order->channel==='online'&&!$order->service_type);
 $isPosted=$order->status==='confirmed'&&$order->approval_status==='Approved'&&($order->posting_status==='posted'||($order->posting_status===null&&$order->approval_input===null));
 $activeRestaurantDraft=$isRestaurant&&$order->status==='draft'&&$order->approval_input===null&&$order->posting_status===null;
 $canPrepare=($canKitchen??false)&&($salesPermissions['update']??false)&&($isPosted||$activeRestaurantDraft)&&$order->delivery_status==='pending';
 $hasUnsent=($counts['not_sent']??0)>0||($counts['draft']??0)>0;
 $kitchenReady=in_array($kitchenState,['not_sent','ready','served'],true)&&!($isRestaurant&&app(\App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantWorkflow::class)->forOrder($order)['kitchen_mode']==='required'&&$kitchenState==='not_sent');
@endphp
<div class="order-actions">
 @unless($detailPage??false)
  @if($canOrders??false)<a class="ret-btn alt" href="{{ route('business.admin.sales.orders.show',['order'=>$order->id]) }}">{{ t('Details','বিস্তারিত') }}</a>@endif
 @endunless
 @if($canOrders??false)
  <a class="ret-btn alt" data-admin-icon="print" data-order-print
     data-print-order="{{ $order->order_no }}"
     data-print-invoice="{{ route('business.admin.sales.orders.print',['order'=>$order->id,'document'=>'invoice']) }}"
     data-print-challan="{{ route('business.admin.sales.orders.print',['order'=>$order->id,'document'=>'challan']) }}"
     data-print-bill="{{ route('business.admin.sales.orders.print',['order'=>$order->id,'document'=>'bill']) }}"
     href="{{ route('business.admin.sales.orders.print',['order'=>$order->id,'document'=>'invoice']) }}"
     target="_blank" rel="noopener" aria-haspopup="dialog" aria-controls="order-print-dialog">{{ t('Print','প্রিন্ট') }}</a>
 @endif
 @if($order->channel==='online'&&($canOnline??false)&&($onlinePermissions['update']??false)&&$order->status==='draft'&&$order->approval_status==='Pending'&&$order->posting_status==='not_posted')
  <form method="POST" data-order-submit action="{{ route('business.admin.ecommerce.online-orders.online-order-list.submit',['order'=>$order->id]) }}">@csrf<input type="hidden" name="branch_context_id" value="{{ request()->attributes->get('current_branch')?->id }}"><button class="ret-btn" type="submit">{{ t('Submit approval','অনুমোদনে পাঠান') }}</button></form>
 @endif
 @if($canPrepare&&$hasUnsent)
  <form method="POST" data-order-submit action="{{ route('business.admin.sales.orders.send-kot',['order'=>$order->id]) }}">@csrf<input type="hidden" name="branch_context_id" value="{{ request()->attributes->get('current_branch')?->id }}"><input type="hidden" name="version" value="{{ $order->restaurant_version }}"><button class="ret-btn alt" type="submit">{{ t('Send KOT','KOT পাঠান') }}</button></form>
 @endif
 @if(($salesPermissions['update']??false)&&$isPosted&&$isDelivery&&$order->delivery_status==='pending'&&$kitchenReady)
  <form method="POST" data-order-submit action="{{ route('business.admin.sales.orders.ready-delivery',['order'=>$order->id]) }}">@csrf<input type="hidden" name="branch_context_id" value="{{ request()->attributes->get('current_branch')?->id }}"><button class="ret-btn" type="submit">{{ t('Ready for Delivery','ডেলিভারির জন্য প্রস্তুত') }}</button></form>
 @endif
 @if(($canLogistics??false)&&$isDelivery&&$order->delivery_status!=='pending')
  <a class="ret-btn alt" href="{{ route('business.admin.logistics.delivery.delivery-list.index',['q'=>$order->order_no]) }}">{{ t('Delivery','ডেলিভারি') }}</a>
 @endif
 @if(($detailPage??false)&&$canOrders&&$kitchenState!=='not_sent')<a class="ret-btn alt" target="_blank" rel="noopener" href="{{ route('business.admin.sales.orders.kot',['order'=>$order->id]) }}">{{ t('Print KOT','KOT প্রিন্ট') }}</a>@endif
 @if(($detailPage??false)&&$isRestaurant&&($canRestaurant??false))<a class="ret-btn alt" href="{{ route('business.admin.sales.restaurant-pos.index',['order'=>$order->id]) }}">{{ t('Open POS','পস খুলুন') }}</a>@endif
 @if(($detailPage??false)&&$order->channel==='online'&&($canOnline??false))<a class="ret-btn alt" href="{{ route('business.admin.ecommerce.online-orders.online-order-list.show',['order'=>$order->id]) }}">{{ t('Customer requests','গ্রাহকের আবেদন') }}</a>@endif
 @if(($detailPage??false)&&($returnPermissions['create']??false)&&$isPosted)<a class="ret-btn alt" href="{{ route('business.admin.sales.returns.create',['order_id'=>$order->id]) }}">{{ t('Create Return','রিটার্ন তৈরি') }}</a>@endif
</div>
