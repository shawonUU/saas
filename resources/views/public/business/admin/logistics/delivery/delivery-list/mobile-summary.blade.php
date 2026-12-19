<div class="dlv-mobile-summary">
 @if($showCustomer??true)<span class="dlv-person">{{ $record->customer_name ?: t('No name','নাম নেই') }}</span>@endif
 @if($record->customer_phone)<span class="dlv-meta">{{ $record->customer_phone }}</span>@endif
 <span><span class="dlv-badge" data-state="{{ $record->delivery_status }}">{{ \App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::label($record->delivery_status) }}</span></span>
 <dl class="dlv-mobile-totals">
  <div><dt>{{ t('Order total','অর্ডারের মোট') }}</dt><dd>{{ number_format((float)$record->total,2) }}</dd></div>
  <div><dt>{{ t('Outstanding','বকেয়া') }}</dt><dd>{{ number_format(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::due($record),2) }}</dd></div>
  @if($showReceipts??false)
   <div><dt>{{ t('Received','আদায়') }}</dt><dd>{{ number_format((float)$record->paid,2) }}</dd></div>
   <div><dt>{{ t('Return credit','রিটার্ন ক্রেডিট') }}</dt><dd>{{ number_format((float)$record->credited,2) }}</dd></div>
  @endif
 </dl>
</div>
