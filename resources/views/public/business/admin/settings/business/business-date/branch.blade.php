@extends('public.business.admin.layout')
@push('styles')
@include('public.business.admin.configurations._workspace_styles')
@include('public.business.admin.settings.partials.form-styles')
<style>
.branch-day-panel{padding:20px;background:var(--white);color:var(--text);border:1px solid var(--border);border-radius:14px;margin:16px 0}.branch-day-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px}.branch-day-stat{padding:14px;border:1px solid var(--border);border-radius:10px}.branch-day-stat small{display:block;color:var(--muted);margin-bottom:5px}.branch-day-stat strong{font-size:20px}.branch-day-panel label{display:flex;flex-direction:column;gap:6px;font-size:13px}.branch-day-panel input,.branch-day-panel select,.branch-day-panel textarea{width:100%;padding:10px;border:1px solid var(--border);background:var(--bg);color:var(--text);border-radius:8px}.branch-day-action{margin-top:14px;padding:10px 15px;background:var(--primary,#6251dc);color:white;border:0;border-radius:8px;cursor:pointer}.branch-day-action:disabled{opacity:.5;cursor:not-allowed}.branch-day-note{font-size:13px;color:var(--muted);line-height:1.65}.branch-day-table{width:100%;border-collapse:collapse}.branch-day-table th,.branch-day-table td{padding:11px;border-bottom:1px solid var(--border);text-align:left}.branch-day-alert{padding:12px;background:rgba(241,163,58,.12);border:1px solid #d6923b;border-radius:9px}
</style>
@endpush
@section('content')
<div class="workspace-layout">
 @include('public.business.admin.sidebar')
 <div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
 <main class="workspace-content">
  <h1>{{ t('Branch Operational Day','শাখার কার্যদিবস') }} — {{ $branch->name }}</h1>
  <p class="branch-day-note">{{ t('Independent closing is optional. The business-wide financial and audit date is unchanged. Pending approvals post using the source branch’s open operational date after final approval.','আলাদা ডে ক্লোজ ঐচ্ছিক। ব্যবসা-ব্যাপী আর্থিক ও অডিট তারিখ অপরিবর্তিত থাকবে। চূড়ান্ত অনুমোদনের পর মূল শাখার খোলা কার্যদিবসে পোস্টিং হবে।') }}</p>
  @if($errors->any())<div class="branch-day-alert" role="alert">{{ $errors->first() }}</div>@endif
  <div class="branch-day-panel branch-day-grid">
   <div class="branch-day-stat"><small>{{ t('Branch operational date','শাখার কার্যদিবস') }}</small><strong>{{ $branchStatus['business_date'] ?? $globalStatus['business_date'] }}</strong></div>
   <div class="branch-day-stat"><small>{{ t('Financial business date','আর্থিক বিজনেস তারিখ') }}</small><strong>{{ $globalStatus['business_date'] }}</strong></div>
   <div class="branch-day-stat"><small>{{ t('Mode','মোড') }}</small><strong>{{ $branchStatus ? t('Independent','স্বাধীন') : t('Inherited','ব্যবসার ডিফল্ট') }}</strong></div>
  </div>
  @if($branchStatus && $branchStatus['alert'])<div class="branch-day-alert">{{ $branchStatus['overdue'] ? t('Branch posting is blocked until this overdue day is closed.','মেয়াদোত্তীর্ণ দিন বন্ধ না করা পর্যন্ত শাখার পোস্টিং বন্ধ থাকবে।') : t('Close this branch day before the deadline.','সময়সীমার আগে শাখার দিন বন্ধ করুন।') }} {{ $branchStatus['deadline_at'] }}</div>@endif
  <div class="branch-day-panel"><h2>{{ t('Branch Day Policy','শাখার দিন নীতি') }}</h2>
   <form method="POST" action="{{ route('business.admin.settings.business.business-date.branch.update',['business'=>$business->domain]) }}">@csrf @method('PUT')
    <input type="hidden" name="branch_context_id" value="{{ $branch->id }}"><input type="hidden" name="version" value="{{ $version }}">
    <div class="branch-day-grid">
     <label>{{ t('Mode','মোড') }}<select name="manual_mode" @disabled(!$canConfigure)><option value="0" @selected(!(bool)old('manual_mode',$state?->manual_mode))>{{ t('Inherit business day','ব্যবসার কার্যদিবস অনুসরণ') }}</option><option value="1" @selected((bool)old('manual_mode',$state?->manual_mode))>{{ t('Independent manual day close','স্বাধীন ম্যানুয়াল ডে ক্লোজ') }}</option></select></label>
     <label>{{ t('Reminder (next day)','সতর্কতা (পরদিন)') }}<input type="time" name="alert_start_time" value="{{ old('alert_start_time',substr((string)($state?->alert_start_time ?? $globalState->alert_start_time),0,5)) }}" @disabled(!$canConfigure) required></label>
     <label>{{ t('Deadline (next day)','শেষ সময় (পরদিন)') }}<input type="time" name="closing_deadline" value="{{ old('closing_deadline',substr((string)($state?->closing_deadline ?? $globalState->closing_deadline),0,5)) }}" @disabled(!$canConfigure) required></label>
    </div>
    <p class="branch-day-note">{{ t('Timezone:','টাইমজোন:') }} {{ $state?->timezone ?? $globalState->timezone }}. {{ t('The primary branch cannot enable independent closing while SSLCommerz is active or gateway payments are unresolved.','SSLCommerz চালু বা গেটওয়ে পেমেন্ট অমীমাংসিত থাকলে প্রধান শাখায় স্বাধীন ডে ক্লোজ চালু করা যাবে না।') }}</p>
    @if($canConfigure)<button class="branch-day-action" type="submit">{{ t('Save Branch Policy','শাখার নীতি সংরক্ষণ') }}</button>@endif
   </form>
  </div>
  @if($branchStatus)<div class="branch-day-panel"><h2>{{ t('Close Current Branch Day','বর্তমান শাখার দিন বন্ধ করুন') }}</h2>
   <p class="branch-day-note">{{ t('Closing is allowed after the local date ends. The new operational day opens on the actual local close date. Financial business date and other branches do not advance.','স্থানীয় তারিখ শেষ হলে দিন বন্ধ করা যাবে। বন্ধের প্রকৃত স্থানীয় তারিখে নতুন দিন খোলা হবে। আর্থিক তারিখ ও অন্য শাখার তারিখ এগোবে না।') }}</p>
   <form method="POST" action="{{ route('business.admin.settings.business.business-date.branch.close',['business'=>$business->domain]) }}" onsubmit="return window.confirm(this.dataset.confirm)" data-confirm="{{ t('Close this branch day? This cannot be undone.','এই শাখার দিন বন্ধ করবেন? এটি ফেরানো যাবে না।') }}">@csrf
    <input type="hidden" name="branch_context_id" value="{{ $branch->id }}"><input type="hidden" name="version" value="{{ $version }}"><input type="hidden" name="confirm_business_date" value="{{ $branchStatus['business_date'] }}">
    <label>{{ t('Closing note','বন্ধের নোট') }}<textarea name="notes" maxlength="1000" rows="2"></textarea></label>
    <button class="branch-day-action" type="submit" @disabled(!$branchStatus['can_close']||!$permissions['update'])>{{ t('Close Day & Open Next','দিন বন্ধ করে নতুন দিন খুলুন') }}</button>
   </form>
  </div>@endif
  <div class="branch-day-panel"><h2>{{ t('Branch Day Close History','শাখার ডে ক্লোজ ইতিহাস') }}</h2><div style="overflow-x:auto"><table class="branch-day-table cfg-table"><thead><tr><th>{{ t('Closed date','বন্ধ তারিখ') }}</th><th>{{ t('Next date','পরবর্তী তারিখ') }}</th><th>{{ t('Closed by','বন্ধ করেছেন') }}</th><th>{{ t('Closed at','বন্ধের সময়') }}</th><th>{{ t('Note','নোট') }}</th><th>{{ t('Approval Status','অনুমোদনের অবস্থা') }}</th></tr></thead><tbody>@forelse($closures as $closure)<tr data-audit-table="branch_day_closures" data-audit-id="{{ $closure->id }}"><td>{{ $closure->closed_business_date->toDateString() }}</td><td>{{ $closure->next_business_date->toDateString() }}</td><td>{{ $closure->closed_by_name }}</td><td>{{ $closure->closed_at?->format('d/m/Y H:i') }}</td><td>{{ $closure->notes ?: '—' }}</td><td>@include('portals.partials.approval-status',['approvalRecord'=>$closure])</td></tr>@empty<tr><td colspan="6">{{ t('No closure history.','কোনো ডে ক্লোজ ইতিহাস নেই।') }}</td></tr>@endforelse</tbody></table></div>{{ $closures->links() }}</div>
 </main>
</div>
@endsection
