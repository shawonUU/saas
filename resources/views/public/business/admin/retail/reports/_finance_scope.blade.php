@if(isset($financeScope))
<form class="ret-card" method="GET" action="{{ url()->current() }}" style="margin-bottom:12px">
 <div class="ret-grid">
  <div class="ret-field"><label>{{ t('Report scope','রিপোর্টের শাখা') }}</label><select class="ret-input" name="branch_filter">@foreach($financeScope['options'] as $id=>$label)<option value="{{ $id }}" @selected((string)$id===(string)$financeScope['filter'])>{{ $label }}</option>@endforeach</select></div>
  @if($financeDates??false)
   @if(($mode??'')!=='sheet')<div class="ret-field"><label>{{ t('Posted from','পোস্টের শুরুর তারিখ') }}</label><input class="ret-input" type="date" name="from" value="{{ request('from') }}"></div>@endif
   <div class="ret-field"><label>{{ t('Posted through','পোস্টের শেষ তারিখ') }}</label><input class="ret-input" type="date" name="to" value="{{ request('to') }}"></div>
  @endif
  <div class="ret-actions"><button class="ret-btn">{{ t('Apply','প্রয়োগ করুন') }}</button><a class="ret-btn alt" href="{{ url()->current() }}">{{ t('Reset','রিসেট') }}</a></div>
 </div>
 <p class="ret-help">{{ t('Current report scope','বর্তমান রিপোর্টের শাখা') }}: <strong>{{ $financeScope['label'] }}</strong>. @if(!$financeScope['consolidated']){{ t('Only attributed records are included. Shared and historical unallocated balances are not apportioned to branches.','শুধু নির্ধারিত রেকর্ড অন্তর্ভুক্ত। কেন্দ্রীয় ও পুরোনো অনির্ধারিত ব্যালেন্স শাখায় ভাগ করা হয়নি।') }}@else{{ t('Includes historical and shared unallocated records.','পুরোনো ও কেন্দ্রীয় অনির্ধারিত রেকর্ড অন্তর্ভুক্ত।') }}@endif</p>
</form>
@endif
