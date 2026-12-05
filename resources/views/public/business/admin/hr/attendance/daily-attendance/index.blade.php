@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.shared.list-ui.styles')
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow">{{ t('Human Resources','মানবসম্পদ') }}</div><h1>{{ t('Daily Attendance','দৈনিক উপস্থিতি') }}</h1><p>{{ t('Current branch operational date','বর্তমান শাখার কার্যদিবস') }}: {{ $currentDate }}</p></div></div>
@if(session('success'))<div class="ret-card" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ret-card" role="alert">@foreach($errors->all() as $message)<div>{{ $message }}</div>@endforeach</div>@endif
<div class="ret-card"><form method="GET" action="{{ route('business.admin.hr.attendance.daily-attendance.index',['business'=>$businessKey]) }}" style="display:flex;gap:12px;align-items:end"><div class="ret-field"><label>{{ t('Attendance date','উপস্থিতির তারিখ') }}</label><input type="date" class="ret-input" name="date" value="{{ $date }}" required></div><button class="ret-btn alt">{{ t('Filter','ফিল্টার') }}</button></form></div>
@if(($permissions['create']??false)&&$employees->isNotEmpty())
<div class="listui-add"><button type="button" class="ret-btn" data-listui-open="attendance-create">+ {{ t('Record Attendance','উপস্থিতি দিন') }}</button></div>
<div class="listui-overlay" id="attendance-create" data-listui-modal hidden><div class="listui-dialog" role="dialog" aria-modal="true" tabindex="-1"><div class="listui-dialog-head"><h2>{{ t('Record Attendance','উপস্থিতি দিন') }}</h2><button type="button" class="listui-dialog-close" data-listui-close>×</button></div><div class="listui-dialog-body">
<form class="ret-card" method="POST" action="{{ route('business.admin.hr.attendance.daily-attendance.store',['business'=>$businessKey]) }}">@csrf
<input type="hidden" name="branch_context_id" value="{{ $branchId }}"><input type="hidden" name="branch_id" value="{{ $branchId }}"><input type="hidden" name="attendance_date" value="{{ $currentDate }}">
<p>{{ t('Recording attendance for','উপস্থিতি নেওয়া হচ্ছে') }} {{ $currentDate }}. {{ t('One record per employee per operational date across branches.','প্রতি কর্মীর প্রতি কার্যদিবসে সব শাখা মিলিয়ে একটি রেকর্ড।') }}</p>
<div class="ret-grid"><div class="ret-field"><label>{{ t('Employee','কর্মী') }} *</label><select class="ret-input" name="employee_id" required>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->code }} · {{ $employee->name }}</option>@endforeach</select></div>
<div class="ret-field"><label>{{ t('Attendance status','উপস্থিতির অবস্থা') }} *</label><select class="ret-input" name="attendance_status" required><option value="Present">{{ t('Present','উপস্থিত') }}</option><option value="Absent">{{ t('Absent','অনুপস্থিত') }}</option><option value="Leave">{{ t('Leave','ছুটি') }}</option><option value="Off">{{ t('Off','বন্ধ') }}</option></select></div><div class="ret-field"><label>{{ t('Notes','মন্তব্য') }}</label><input class="ret-input" name="notes" maxlength="500"></div></div>
<button class="ret-btn" style="margin-top:12px">{{ t('Submit Attendance','উপস্থিতি জমা দিন') }}</button></form></div></div></div>
@endif
<div class="ret-card"><div class="ret-table-wrap"><table class="ret-table"><thead><tr><th>{{ t('Code','কোড') }}</th><th>{{ t('Employee','কর্মী') }}</th><th>{{ t('Date','তারিখ') }}</th><th>{{ t('Attendance','উপস্থিতি') }}</th><th>{{ t('Approval','অনুমোদন') }}</th><th>{{ t('Notes','মন্তব্য') }}</th></tr></thead><tbody>
@forelse($records as $record)<tr><td>{{ $record->employee_code }}</td><td>{{ $record->employee_name }}</td><td>{{ $record->attendance_date }}</td><td>{{ $record->attendance_status }}</td><td>{{ $record->approval_status }}</td><td>{{ $record->notes??'—' }}</td></tr>@empty<tr><td colspan="6">{{ t('No attendance records.','কোনো উপস্থিতি রেকর্ড নেই।') }}</td></tr>@endforelse
</tbody></table></div>{{ $records->links() }}</div>
<p>{{ t('Manual attendance only. It does not create leave entitlements, calculate payroll, or change login permissions.','এটি ম্যানুয়াল উপস্থিতি রেকর্ড। ছুটির বরাদ্দ, বেতন হিসাব বা লগইন অনুমতি পরিবর্তন করে না।') }}</p>
</main></div>
@include('public.business.admin.shared.list-ui.scripts')
@endsection
