@php $dayAlert = request()->attributes->get('business_day_status'); @endphp
@if(is_array($dayAlert) && ($dayAlert['alert'] ?? false))
<div role="alert" style="padding:10px 20px;background:rgba(241,163,58,.12);color:var(--text);border-bottom:1px solid rgba(225,155,72,.45);font-size:13px;display:flex;gap:12px;align-items:center;justify-content:center;flex-wrap:wrap">
 <strong>{{ $dayAlert['overdue'] ? t('Business Day Close Overdue','বিজনেস ডে ক্লোজের সময় পেরিয়েছে') : t('Business Day Close Reminder','বিজনেস ডে ক্লোজের সতর্কতা') }}</strong>
 <span>{{ t('Open date:','খোলা তারিখ:') }} {{ $dayAlert['business_date'] }} · {{ t('Closing deadline:','বন্ধের শেষ সময়:') }} {{ $dayAlert['deadline_at'] }}</span>
 <a href="{{ route('business.admin.settings.business.business-date.index',['business'=>request()->route('business')]) }}" style="color:var(--primary);font-weight:700">{{ t('Manage / Close Day','সেটিংস / দিন বন্ধ') }}</a>
</div>
@endif

@php $branchDay = request()->attributes->get('branch_day_status'); @endphp
@if(is_array($branchDay) && ($branchDay['alert'] ?? false))
<div role="alert" style="padding:10px 20px;background:rgba(241,163,58,.12);color:var(--text);border-bottom:1px solid rgba(225,155,72,.45);font-size:13px;display:flex;gap:12px;align-items:center;justify-content:center;flex-wrap:wrap">
 <strong>{{ request()->attributes->get('current_branch')?->name }} — {{ $branchDay['overdue'] ? t('Branch day overdue','শাখার ডে ক্লোজের সময় পেরিয়েছে') : t('Branch day reminder','শাখার ডে ক্লোজ সতর্কতা') }}</strong>
 <span>{{ $branchDay['business_date'] }} · {{ t('Deadline:','শেষ সময়:') }} {{ $branchDay['deadline_at'] }}</span>
 <a href="{{ route('business.admin.settings.business.business-date.branch.index',['business'=>request()->route('business')]) }}" style="color:var(--primary);font-weight:700">{{ t('Manage branch day','শাখার দিন নিয়ন্ত্রণ') }}</a>
</div>
@endif
